<?php

namespace App\Http\Controllers;

use App\Terrain\DataSource;
use App\Terrain\Growth\Funding;
use App\Terrain\Growth\Members;
use App\Terrain\Growth\Notifier;
use App\Terrain\Growth\Payments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/** Collectes de fonds pour les terrains : projets, dons, propositions de projets. */
class FundController extends Controller
{
    public function __construct(private DataSource $data)
    {
    }

    public function index(): View
    {
        $rows = DB::table('fund_projects')->where('status', '!=', 'brouillon')->orderByRaw("CASE status WHEN 'collecte' THEN 0 WHEN 'finance' THEN 1 WHEN 'travaux' THEN 2 ELSE 3 END")
            ->orderByDesc('id')->get()->map(function ($p) {
                $p->raised = Funding::raised($p->id);
                $p->donors = Funding::donors($p->id);

                return $p;
            });
        $total = (int) DB::table('fund_donations')->where('status', 'accepted')->where('currency', 'GNF')->sum('amount');

        return view('web.collectes', ['rows' => $rows, 'total' => $total, 'delivered' => $rows->where('status', 'livre')->count()]);
    }

    public function show(string $slug): View
    {
        $p = DB::table('fund_projects')->where('slug', $slug)->where('status', '!=', 'brouillon')->first();
        abort_unless($p, 404);

        return view('web.collecte', [
            'p' => $p, 'raised' => Funding::raised($p->id), 'donors' => Funding::donors($p->id), 'spent' => Funding::spent($p->id),
            'budget' => Funding::budget($p), 'updates' => DB::table('fund_updates')->where('project_id', $p->id)->orderByDesc('id')->get(),
            'recent' => DB::table('fund_donations')->where('project_id', $p->id)->where('status', 'accepted')->orderByDesc('id')->limit(12)->get(),
            'me' => $this->data->user(),
        ]);
    }

    public function donate(Request $request, string $slug): RedirectResponse
    {
        $p = DB::table('fund_projects')->where('slug', $slug)->where('status', 'collecte')->first();
        abort_unless($p, 404);
        $min = Funding::MINIMUM[$p->currency] ?? 1000;
        $d = $request->validate([
            'amount' => ['required', 'integer', 'min:'.$min, 'max:500000000'],
            'method' => ['required', 'in:om,momo,card'],
            'phone' => ['required', 'string', 'max:30', function ($a, $v, $fail) {
                if (strlen(preg_replace('/\D/', '', (string) $v)) < 8) {
                    $fail(__('Entre un numéro valide (8 chiffres minimum).'));
                }
            }],
            'anonymous' => ['nullable', 'in:1'],
            'message' => ['nullable', 'string', 'max:300'],
        ], ['amount.min' => __('Don minimum : :m.', ['m' => Funding::money($min, $p->currency)])]);
        if (! empty($d['message'])) {
            app(\App\Terrain\Growth\ContentGuard::class)->enforce(['message' => $d['message']], 'don');
        }
        if ($closed = PaymentController::countryClosedMessage()) {
            return back()->withInput()->withErrors(['phone' => $closed]);
        }
        $pc = app(PaymentController::class);
        if (! Payments::live() && ! $pc->simulationAllowed()) {
            return back()->withInput()->withErrors(['phone' => __('Le paiement en ligne n’est pas encore ouvert sur ce site. Réessaie bientôt.')]);
        }
        $me = $this->data->user();
        app(Members::class)->touch();
        $pay = app(Payments::class)->createDonation($me['id'], $p, (int) $d['amount'], $d['method'], Notifier::e164($d['phone']));
        DB::table('fund_donations')->insert([
            'project_id' => $p->id, 'payment_ref' => $pay->reference, 'donor_key' => $me['id'], 'donor_name' => Str::limit((string) ($me['name'] ?? ''), 115, ''),
            'anonymous' => ! empty($d['anonymous']), 'message' => $d['message'] ?? null, 'amount' => $pay->amount, 'currency' => $p->currency,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            return redirect()->away($pc->checkoutUrl($pay));
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['phone' => $e->getMessage()]);
        }
    }

    public function proposeForm(): View
    {
        return view('web.collecte-proposer', ['me' => $this->data->user()]);
    }

    public function proposeStore(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'kind' => ['required', 'in:'.implode(',', array_keys(Funding::KINDS))], 'country' => ['required', 'string', 'max:60'], 'city' => ['required', 'string', 'max:100'],
            'site_name' => ['required', 'string', 'max:160'], 'owner' => ['required', 'string', 'max:160'], 'youths' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'contact_name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['required', 'string', 'max:30', function ($a, $v, $fail) {
                if (strlen(preg_replace('/\D/', '', (string) $v)) < 8) {
                    $fail(__('Entrez un numéro valide (8 chiffres minimum).'));
                }
            }],
            'description' => ['required', 'string', 'min:30', 'max:3000'],
        ], ['description.min' => __('Décrivez le terrain et le projet en quelques phrases (30 caractères minimum).')]);
        app(\App\Terrain\Growth\ContentGuard::class)->enforce(['description' => $d['description']], 'collecte');
        $ref = 'PR'.now()->format('ymd').Str::upper(Str::random(4));
        DB::table('fund_proposals')->insert($d + ['reference' => $ref, 'user_key' => $this->data->user()['id'] ?? null, 'status' => 'nouvelle', 'created_at' => now(), 'updated_at' => now()]);
        try {
            Mail::raw("Proposition de projet de terrain {$ref}\n\n".Funding::KINDS[$d['kind']]." – {$d['site_name']}, {$d['city']} ({$d['country']})\nGestionnaire : {$d['owner']} · Jeunes : ".($d['youths'] ?? '?')
                ."\nContact : {$d['contact_name']} – {$d['phone']} – ".($d['email'] ?? '')."\n\n{$d['description']}",
                fn ($m) => $m->to((string) config('terrain.email'))->subject("Projet de terrain {$ref} – {$d['site_name']}"));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('funding.propose')->with('status', __('Merci ! Proposition :r reçue. L’équipe l’étudie et vous contacte avant toute mise en ligne.', ['r' => $ref]));
    }
}
