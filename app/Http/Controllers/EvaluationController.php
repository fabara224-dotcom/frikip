<?php

namespace App\Http\Controllers;

use App\Support\Media;
use App\Terrain\DataSource;
use App\Terrain\Growth\EvaluationGrid;
use App\Terrain\Growth\Evaluator;
use App\Terrain\Growth\Members;
use App\Terrain\Growth\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Évaluations FootProWorld : demande (joueur, club, académie), calcul par le vérificateur (code + IA),
 * rapport public, classements, badges.
 */
class EvaluationController extends Controller
{
    public function __construct(private DataSource $data)
    {
    }

    /** Évaluations publiques : classement par type. */
    public function index(Request $request): View
    {
        $type = array_key_exists($request->query('type'), EvaluationGrid::TYPES) ? $request->query('type') : 'joueur';
        $rows = $this->publicQuery()->where('type', $type)->orderByDesc('score')->orderByDesc('confidence')->limit(100)->get()
            ->unique('subject_id')->values();

        return view('web.evaluations', ['rows' => $rows, 'type' => $type, 'me' => $this->data->user()]);
    }

    /** Méthode publique : comment la note est calculée. */
    public function method(): View
    {
        return view('web.evaluation-methode');
    }

    public function create(string $type): View|RedirectResponse
    {
        abort_unless(isset(EvaluationGrid::TYPES[$type]), 404);
        $me = $this->data->user();
        [$subjectId, $subjectName, $age, $problem] = $this->subject($type, $me);
        $last = $subjectId ? DB::table('evaluations')->where('type', $type)->where('subject_id', $subjectId)->orderByDesc('id')->first() : null;
        $wait = $last ? max(0, EvaluationGrid::COOLDOWN_DAYS - (int) \Illuminate\Support\Carbon::parse($last->created_at)->diffInDays(now(), true)) : 0;

        return view('web.evaluation-demande', [
            'type' => $type, 'grid' => EvaluationGrid::criteria($type), 'subjectName' => $subjectName, 'problem' => $problem,
            'age' => $age, 'last' => $last, 'wait' => $wait,
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        abort_unless(isset(EvaluationGrid::TYPES[$type]), 404);
        $me = $this->data->user();
        [$subjectId, $subjectName, $age, $problem] = $this->subject($type, $me);
        if ($problem) {
            return redirect()->route('evaluations.create', $type);
        }
        $last = DB::table('evaluations')->where('type', $type)->where('subject_id', $subjectId)->orderByDesc('id')->first();
        if ($last && \Illuminate\Support\Carbon::parse($last->created_at)->diffInDays(now(), true) < EvaluationGrid::COOLDOWN_DAYS) {
            return redirect()->route('evaluations.show', $last->code)->withErrors(['eval' => __('Une nouvelle évaluation sera possible :d jours après la précédente.', ['d' => EvaluationGrid::COOLDOWN_DAYS])]);
        }

        // Validation des réponses selon la grille
        $grid = EvaluationGrid::criteria($type);
        $rules = [];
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
        $keys = implode(',', array_keys($grid));
        $rules += [
            'photos' => ['nullable', 'array'], 'photos.*' => ['nullable', 'array', 'max:3'],
            'photos.*.*' => ['file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/webp'],
            'links' => ['nullable', 'array'], 'links.*' => ['nullable', 'url', 'max:300'],
            'public' => ['nullable', 'in:1'], 'guardian_name' => ['nullable', 'string', 'max:120'], 'guardian_ok' => ['nullable', 'in:1'],
            'honest' => ['accepted'],
        ];
        $request->validate($rules, [
            'honest.accepted' => __('Confirme que tes réponses sont exactes.'),
            'photos.*.*.max' => __('Chaque photo doit faire moins de 5 Mo.'), 'photos.*.*.mimetypes' => __('Photos au format JPG, PNG ou WebP uniquement.'),
            'links.*.url' => __('Lien invalide (il doit commencer par https://).'),
        ]);
        $public = $request->boolean('public');
        $minor = $type === 'joueur' && $age !== null && $age < 18;
        if ($public && $minor && (! $request->boolean('guardian_ok') || trim((string) $request->input('guardian_name')) === '')) {
            throw ValidationException::withMessages(['guardian_name' => __('Pour publier l’évaluation d’un mineur, un parent doit donner son accord (nom et case à cocher).')]);
        }
        $questionKeys = collect($grid)->flatMap(fn ($c) => array_keys($c['questions']))->all();
        $answers = array_intersect_key((array) $request->input('a', []), array_flip($questionKeys));

        // Preuves : photos privées (jamais publiées) et liens
        $evidence = [];
        foreach ((array) $request->file('photos', []) as $crit => $files) {
            if (! isset($grid[$crit])) {
                continue;
            }
            foreach ((array) $files as $file) {
                $rel = 'evaluations/'.Str::uuid().'.'.($file->guessExtension() ?: 'jpg');
                $file->storeAs('evaluations', basename($rel));
                Media::push($rel, true);
                $evidence[] = ['criterion' => $crit, 'kind' => 'photo', 'path' => $rel];
            }
        }
        foreach ((array) $request->input('links', []) as $crit => $url) {
            if (isset($grid[$crit]) && $url) {
                $evidence[] = ['criterion' => $crit, 'kind' => 'lien', 'url' => (string) $url];
            }
        }

        app(Members::class)->touch();
        $ev = app(Evaluator::class);
        $ctx = $ev->context($type, $subjectId, $me['id'], $answers);
        $res = $ev->evaluate($type, $answers, $evidence, $ctx);
        do {
            $code = 'EV-'.Str::upper(Str::random(6));
        } while (DB::table('evaluations')->where('code', $code)->exists());
        DB::table('evaluations')->insert([
            'code' => $code, 'type' => $type, 'subject_id' => $subjectId, 'subject_name' => Str::limit($subjectName, 155, ''),
            'owner_key' => $me['id'], 'answers' => json_encode($answers), 'evidence' => json_encode($evidence), 'context' => json_encode($ctx),
            'result' => json_encode($res), 'score' => $res['score'], 'confidence' => $res['confidence'], 'proof' => $res['proof'], 'flags' => $res['flags'],
            'public' => $public, 'guardian_name' => $minor && $public ? Str::limit(trim((string) $request->input('guardian_name')), 115, '') : null,
            'model' => Evaluator::MODEL_VERSION.($res['ai'] ? '+ia' : ''), 'expires_at' => now()->addDays(EvaluationGrid::VALIDITY[$type]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(Notifier::class)->send($me['id'], 'system', __('Ton évaluation FootProWorld est prête'), $subjectName.' · '.$res['score'].'/100', route('evaluations.show', $code));

        return redirect()->route('evaluations.show', $code)->with('status', __('Évaluation terminée.'));
    }

    public function show(string $code): View
    {
        $e = DB::table('evaluations')->where('code', strtoupper($code))->first();
        abort_unless($e, 404);
        $me = $this->data->user();
        $owner = $me && $me['id'] === $e->owner_key;
        abort_unless($owner || ($e->public && $e->status === 'active'), 404);

        return view('web.evaluation', [
            'e' => $e, 'r' => json_decode($e->result, true) ?: [], 'owner' => $owner,
            'links' => collect(json_decode((string) $e->evidence, true) ?: [])->where('kind', 'lien')->values(),
            'expired' => $e->expires_at && now()->greaterThan($e->expires_at),
            'subjectUrl' => $e->type === 'joueur' ? $this->safeRoute('athletes.show', $e->subject_id) : $this->safeRoute('clubs.show', $e->subject_id),
        ]);
    }

    /** Publier / retirer de la vue publique (le propriétaire décide). */
    public function visibility(Request $request, string $code): RedirectResponse
    {
        $e = DB::table('evaluations')->where('code', strtoupper($code))->first();
        $me = $this->data->user();
        abort_unless($e && $me['id'] === $e->owner_key, 404);
        $public = $request->boolean('public');
        if ($public && $e->type === 'joueur') {
            $age = (int) (json_decode((string) $e->context, true)['age'] ?? 18);
            if ($age < 18 && ! $e->guardian_name) {
                $request->validate(['guardian_name' => ['required', 'string', 'max:120'], 'guardian_ok' => ['accepted']],
                    ['guardian_name.required' => __('Nom du parent requis.'), 'guardian_ok.accepted' => __('L’accord du parent est obligatoire.')]);
                DB::table('evaluations')->where('id', $e->id)->update(['guardian_name' => Str::limit(trim((string) $request->input('guardian_name')), 115, '')]);
            }
        }
        DB::table('evaluations')->where('id', $e->id)->update(['public' => $public, 'updated_at' => now()]);

        return back()->with('status', $public ? __('Évaluation publiée.') : __('Évaluation retirée de la vue publique.'));
    }

    /** Dernière évaluation publique et valide d'un profil (pour les badges). */
    public static function badgeFor(string $type, string $subjectId): ?object
    {
        try {
            return DB::table('evaluations')->whereIn('type', $type === 'joueur' ? ['joueur'] : ['club', 'academie'])->where('subject_id', $subjectId)
                ->where('public', true)->where('status', 'active')->where('expires_at', '>', now())->orderByDesc('id')->first();
        } catch (Throwable) {
            return null;
        }
    }

    private function publicQuery()
    {
        return DB::table('evaluations')->where('public', true)->where('status', 'active')->where('expires_at', '>', now());
    }

    /** @return array{0: ?string, 1: string, 2: ?int, 3: ?string} id, nom, âge, problème éventuel */
    private function subject(string $type, array $me): array
    {
        if ($type === 'joueur') {
            if (empty($me['athlete_id'])) {
                return [null, '', null, 'no_athlete'];
            }
            $a = DB::table('local_athletes')->where('id', $me['athlete_id'])->first();

            return $a ? [$a->id, $a->name, (int) $a->age, null] : [null, '', null, 'no_athlete'];
        }
        $o = DB::table('organizations')->where('owner_key', $me['id'])->first();
        if (! $o) {
            return [null, '', null, 'no_org'];
        }
        if ($o->type !== $type) {
            return [null, $o->name, null, 'wrong_type:'.$o->type];
        }

        return [$o->slug, $o->name, null, null];
    }

    private function safeRoute(string $name, string $param): ?string
    {
        try {
            return route($name, $param);
        } catch (Throwable) {
            return null;
        }
    }
}
