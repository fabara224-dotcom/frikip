<?php

namespace App\Http\Controllers;

use App\Terrain\DataSource;
use App\Terrain\Growth\EvaluationGrid;
use App\Terrain\Growth\Evaluator;
use App\Terrain\Growth\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Évaluations sur place : les clubs et académies demandent une mission (ils prennent en charge le voyage de l'équipe),
 * les évaluateurs agréés par FootProWorld saisissent les tests mesurés devant eux.
 * Niveau de preuve « Évalué sur place » : le plus élevé. L'évalué décide toujours de la publication.
 */
class OnSiteEvaluationController extends Controller
{
    public function __construct(private DataSource $data)
    {
    }

    // ---------- demande de mission (clubs, académies, fédérations) ----------

    public function missionForm(): View
    {
        $me = $this->data->user();
        $org = $me ? DB::table('organizations')->where('owner_key', $me['id'])->first() : null;

        return view('web.evaluation-mission', ['me' => $me, 'org' => $org]);
    }

    public function missionStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'structure_name' => ['required', 'string', 'max:160'], 'structure_type' => ['required', 'in:club,academie,federation,autre'],
            'country' => ['required', 'string', 'max:60'], 'city' => ['required', 'string', 'max:80'],
            'players' => ['required', 'integer', 'min:5', 'max:2000'], 'dates' => ['nullable', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['required', 'string', 'max:30', function ($a, $v, $fail) {
                if (strlen(preg_replace('/\D/', '', (string) $v)) < 8) {
                    $fail(__('Entrez un numéro valide (8 chiffres minimum).'));
                }
            }],
            'needs' => ['nullable', 'string', 'max:2000'],
        ]);
        if (! empty($data['needs'])) {
            app(\App\Terrain\Growth\ContentGuard::class)->enforce(['needs' => $data['needs']], 'mission');
        }
        $ref = 'MI'.now()->format('ymd').Str::upper(Str::random(4));
        $me = $this->data->user();
        DB::table('evaluation_missions')->insert($data + ['reference' => $ref, 'requester_key' => $me['id'] ?? null, 'status' => 'demande', 'created_at' => now(), 'updated_at' => now()]);
        try {
            Mail::raw("Demande de mission d'évaluation {$ref}\n\n{$data['structure_name']} ({$data['structure_type']}) – {$data['city']}, {$data['country']}\nJoueurs : {$data['players']} · Période : ".($data['dates'] ?? '?')
                ."\nContact : {$data['contact_name']} – {$data['phone']} – ".($data['email'] ?? '')."\n\n".($data['needs'] ?? ''),
                fn ($m) => $m->to((string) config('terrain.email'))->subject("Mission d'évaluation {$ref} – {$data['structure_name']}"));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('missions.form')->with('status', __('Merci ! Demande :r enregistrée. L’équipe FootProWorld vous envoie un devis sous 72 h.', ['r' => $ref]));
    }

    // ---------- espace évaluateur ----------

    public static function evaluatorFor(?string $userKey): ?object
    {
        if (! $userKey) {
            return null;
        }
        try {
            return DB::table('evaluators')->where('user_key', $userKey)->where('active', true)->first();
        } catch (Throwable) {
            return null;
        }
    }

    public function dashboard(Request $request): View
    {
        $ev = $this->evaluatorOrAbort();
        $missions = DB::table('evaluation_missions')->whereIn('status', ['confirmee', 'realisee'])->orderByDesc('id')->limit(100)->get()
            ->filter(fn ($m) => in_array((string) $ev->id, explode(',', (string) $m->evaluator_ids), true))->values();
        $type = in_array($request->query('type'), ['joueur', 'club', 'academie'], true) ? $request->query('type') : 'joueur';
        $q = trim((string) $request->query('q', ''));
        $results = collect();
        if (mb_strlen($q) >= 2) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::lower($q)).'%';
            $results = $type === 'joueur'
                ? DB::table('local_athletes')->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(club) LIKE ?', [$like])->orderBy('name')->limit(40)->get()
                    ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'meta' => trim($a->age.' ans · '.($a->club ?? '').' · '.($a->city ?? ''), ' ·')])
                : DB::table('organizations')->where('type', $type)->whereRaw('LOWER(name) LIKE ?', [$like])->orderBy('name')->limit(40)->get()
                    ->map(fn ($o) => ['id' => $o->slug, 'name' => $o->name, 'meta' => trim(($o->city ?? '').' · '.($o->country ?? ''), ' ·')]);
        }
        $mine = DB::table('evaluations')->where('evaluator_id', $ev->id)->orderByDesc('id')->limit(50)->get();

        return view('web.evaluateur', ['ev' => $ev, 'missions' => $missions, 'type' => $type, 'q' => $q, 'results' => $results, 'mine' => $mine]);
    }

    public function form(Request $request, string $type, string $subject): View
    {
        $ev = $this->evaluatorOrAbort();
        [$id, $name, $owner] = $this->subject($type, $subject);
        $missions = DB::table('evaluation_missions')->where('status', 'confirmee')->get()
            ->filter(fn ($m) => in_array((string) $ev->id, explode(',', (string) $m->evaluator_ids), true))->values();

        return view('web.evaluateur-saisie', ['ev' => $ev, 'type' => $type, 'subjectId' => $id, 'subjectName' => $name, 'grid' => EvaluationGrid::criteria($type), 'missions' => $missions]);
    }

    public function store(Request $request, string $type, string $subject): RedirectResponse
    {
        $ev = $this->evaluatorOrAbort();
        [$id, $name, $owner] = $this->subject($type, $subject);
        $grid = EvaluationGrid::criteria($type);
        $rules = ['mission_id' => ['nullable', 'integer'], 'observations' => ['nullable', 'string', 'max:1500'], 'confirm' => ['accepted']];
        foreach ($grid as $c) {
            foreach ($c['questions'] as $qk => $q) {
                $rules["a.{$qk}"] = match ($q[1]) {
                    'number' => ['nullable', 'numeric', 'min:'.$q[2][0], 'max:'.$q[2][1]],
                    'select' => ['nullable', 'in:'.implode(',', array_keys($q[2]))],
                    'bool' => ['nullable', 'in:0,1'],
                    default => ['nullable', 'string', 'max:'.($q[2][1] ?? 300)],
                };
            }
        }
        $request->validate($rules, ['confirm.accepted' => __('Confirmez que les mesures ont été faites devant vous.')]);
        $keys = collect($grid)->flatMap(fn ($c) => array_keys($c['questions']))->all();
        $answers = array_intersect_key((array) $request->input('a', []), array_flip($keys));

        $engine = app(Evaluator::class);
        $ctx = $engine->context($type, $id, (string) $owner, $answers) + [
            'on_site' => true, 'evaluator' => $ev->name, 'evaluator_title' => $ev->title,
        ];
        $res = $engine->evaluate($type, $answers, [], $ctx);
        if ($obs = trim((string) $request->input('observations', ''))) {
            $res['observations'] = Str::limit($obs, 1500);
        }
        do {
            $code = 'EV-'.Str::upper(Str::random(6));
        } while (DB::table('evaluations')->where('code', $code)->exists());
        $mission = (int) $request->input('mission_id') ?: null;
        DB::table('evaluations')->insert([
            'code' => $code, 'type' => $type, 'subject_id' => $id, 'subject_name' => Str::limit($name, 155, ''), 'owner_key' => (string) $owner,
            'answers' => json_encode($answers), 'evidence' => '[]', 'context' => json_encode($ctx), 'result' => json_encode($res),
            'score' => $res['score'], 'confidence' => $res['confidence'], 'proof' => $res['proof'], 'flags' => $res['flags'],
            'public' => false,   // l'évalué (ou son parent) décide de la publication
            'model' => Evaluator::MODEL_VERSION.'+sur_place'.($res['ai'] ? '+ia' : ''), 'evaluator_id' => $ev->id, 'mission_id' => $mission,
            'expires_at' => now()->addDays(EvaluationGrid::VALIDITY[$type] * 2), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($owner) {
            app(Notifier::class)->send((string) $owner, 'system', __('Ton évaluation sur place est disponible'),
                $name.' · '.$res['score'].'/100 · '.__('tu peux la rendre publique'), route('evaluations.show', $code));
        }

        return redirect()->route('evaluator.dashboard')->with('status', __('Évaluation :c enregistrée (:s/100). La personne évaluée a été prévenue.', ['c' => $code, 's' => $res['score']]));
    }

    private function evaluatorOrAbort(): object
    {
        $ev = self::evaluatorFor($this->data->user()['id'] ?? null);
        abort_unless($ev, 403, __('Espace réservé aux évaluateurs agréés FootProWorld.'));

        return $ev;
    }

    /** @return array{0: string, 1: string, 2: ?string} id, nom, compte propriétaire */
    private function subject(string $type, string $subject): array
    {
        abort_unless(in_array($type, ['joueur', 'club', 'academie'], true), 404);
        if ($type === 'joueur') {
            $a = DB::table('local_athletes')->where('id', $subject)->first();
            abort_unless($a, 404);

            return [$a->id, $a->name, $a->account_id];
        }
        $o = DB::table('organizations')->where('slug', $subject)->where('type', $type)->first();
        abort_unless($o, 404);

        return [$o->slug, $o->name, $o->owner_key];
    }
}
