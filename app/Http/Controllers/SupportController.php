<?php

namespace App\Http\Controllers;

use App\Terrain\DataSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/** Accompagnement des clubs formateurs et académies : formules et demande (sur devis possible). */
class SupportController extends Controller
{
    /** Formules (prix de départ en GNF, modifiables ici). */
    public const FORMULAS = [
        'diagnostic' => ['Diagnostic', 500000, 'Ponctuel',
            ['Évaluation FootProWorld complète de la structure', 'Entretien avec la direction (visio ou sur place à Conakry)', 'Rapport écrit : forces, risques, priorités', 'Plan d’action sur 6 mois']],
        'accompagnement' => ['Accompagnement 6 mois', 2500000, '6 mois',
            ['Tout le Diagnostic', 'Coaching mensuel de la direction et des éducateurs', 'Plans de séances par catégorie d’âge', 'Accès Coach IA illimité pour les éducateurs', 'Formation « Éducateur jeunes – Niveau 1 » pour 3 éducateurs', 'Réévaluation à la fin du parcours']],
        'partenaire' => ['Partenaire 12 mois', 4500000, '12 mois',
            ['Tout l’Accompagnement 6 mois', 'Coaching toutes les deux semaines', 'Formations pour tous les éducateurs', 'Tests physiques et techniques des joueurs deux fois par an', 'Mise en avant des meilleurs joueurs auprès des recruteurs', 'Badge « Structure accompagnée FootProWorld »']],
    ];

    public function __construct(private DataSource $data)
    {
    }

    public function show(): View
    {
        $me = $this->data->user();
        $org = $me ? DB::table('organizations')->where('owner_key', $me['id'])->first() : null;

        return view('web.accompagnement', ['formulas' => self::FORMULAS, 'me' => $me, 'org' => $org]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'formula' => ['required', 'in:'.implode(',', array_keys(self::FORMULAS)).',devis'],
            'structure_name' => ['required', 'string', 'max:160'],
            'structure_type' => ['required', 'in:club,academie'],
            'city' => ['nullable', 'string', 'max:80'],
            'contact_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', function ($a, $v, $fail) {
                if (strlen(preg_replace('/\D/', '', (string) $v)) < 8) {
                    $fail(__('Entrez un numéro valide (8 chiffres minimum).'));
                }
            }],
            'email' => ['nullable', 'email', 'max:160'],
            'players' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'needs' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['needs.required' => __('Décrivez vos besoins en quelques lignes.'), 'needs.min' => __('Décrivez vos besoins en quelques lignes.')]);
        app(\App\Terrain\Growth\ContentGuard::class)->enforce(['needs' => $data['needs']], 'support');
        $ref = 'AC'.now()->format('ymd').Str::upper(Str::random(4));
        $me = $this->data->user();
        DB::table('support_requests')->insert($data + ['reference' => $ref, 'user_key' => $me['id'] ?? null, 'status' => 'nouvelle', 'created_at' => now(), 'updated_at' => now()]);
        try {
            $label = $data['formula'] === 'devis' ? 'Sur devis' : self::FORMULAS[$data['formula']][0];
            Mail::raw("Nouvelle demande d'accompagnement {$ref}\n\nFormule : {$label}\nStructure : {$data['structure_name']} ({$data['structure_type']}) – ".($data['city'] ?? '')
                ."\nContact : {$data['contact_name']} – {$data['phone']} – ".($data['email'] ?? '')."\nJoueurs : ".($data['players'] ?? '?')."\n\nBesoins :\n{$data['needs']}",
                fn ($m) => $m->to((string) config('terrain.email'))->subject("Accompagnement {$ref} – {$data['structure_name']}"));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('support')->with('status', __('Merci ! Votre demande :r est enregistrée. L’équipe FootProWorld vous contacte sous 72 h.', ['r' => $ref]));
    }
}
