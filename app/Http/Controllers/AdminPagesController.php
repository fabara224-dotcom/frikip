<?php

namespace App\Http\Controllers;

use App\Support\Media;
use App\Terrain\Growth\Drafts;
use App\Terrain\Growth\Pages;
use App\Terrain\RealScores;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin > Pages FootProWorld : créer les pages, publier en leur nom, lancer le robot des scores.
 */
class AdminPagesController extends Controller
{
    public function index(RealScores $scores): View
    {
        $pages = collect(Pages::all());
        $counts = DB::table('posts')->whereNotNull('page_id')->selectRaw('page_id, count(*) as n, max(created_at) as last')->groupBy('page_id')->get()->keyBy('page_id');

        return view('admin.pages', [
            'pages' => $pages, 'counts' => $counts,
            'competitions' => $scores->enabled() ? collect($scores->competitions())->pluck('name')->all() : array_values(RealScores::COMPETITIONS),
            'apiOn' => $scores->enabled(),
            'recent' => DB::table('posts')->whereNotNull('page_id')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function seed(RealScores $scores): RedirectResponse
    {
        $n = Pages::seed() + Pages::syncCompetitions($scores);

        return back()->with('saved', $n ? "{$n} page(s) de départ créée(s)." : 'Toutes les pages de départ existent déjà.');
    }

    public function run(RealScores $scores): RedirectResponse
    {
        $r = Pages::run($scores);
        $msg = $r['skipped'] ?? "{$r['posted']} publication(s) automatique(s).";
        if (! $r['skipped']) {
            $msg .= ' '.$r['found'].' match(s) trouvé(s) hier et aujourd’hui ('.$r['detail'].').';
            if ($r['competitions']) {
                $msg .= ' Compétitions : '.implode(', ', array_slice($r['competitions'], 0, 8)).'.';
            }
            foreach ($r['errors'] as $e) {
                $msg .= ' Erreur – '.$e;
            }
        }
        if ($err = $scores->lastError()) {
            $msg .= ' Réponse d’API-Football : « '.$err.' »';
        }

        return back()->with('saved', $msg);
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $page = $id ? Pages::find($id) : null;
        abort_if($id && ! $page, 404);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(Pages::KINDS))],
            'description' => ['nullable', 'string', 'max:400'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'country' => ['nullable', 'string', 'max:60'],
            'auto' => ['nullable', Rule::in(array_keys(Pages::AUTO))],
            'competition' => ['nullable', 'required_if:auto,competition', 'string', 'max:120'],
            'team' => ['nullable', 'required_if:auto,equipe', 'string', 'max:120'],
            'active' => ['nullable', 'boolean'],
            'avatar' => ['nullable', 'file', 'max:4096', 'mimetypes:image/jpeg,image/png,image/webp'],
            'cover' => ['nullable', 'file', 'max:6144', 'mimetypes:image/jpeg,image/png,image/webp'],
            'remove_avatar' => ['nullable', 'boolean'], 'remove_cover' => ['nullable', 'boolean'],
        ], ['competition.required_if' => 'Choisis la compétition.', 'team.required_if' => 'Écris le nom de l’équipe (comme sur API-Football, en anglais).']);

        $row = [
            'name' => $d['name'], 'kind' => $d['kind'], 'description' => $d['description'] ?? null,
            'color' => $d['color'] ?? '#1F7A4A', 'country' => ($d['country'] ?? '') ?: null,
            'auto' => ($d['auto'] ?? '') ?: null,
            'competition' => ($d['auto'] ?? '') === 'competition' ? $d['competition'] : null,
            'team' => ($d['auto'] ?? '') === 'equipe' ? $d['team'] : null,
            'active' => $request->boolean('active', ! $page || $page->active), 'updated_at' => now(),
        ];
        foreach (['avatar', 'cover'] as $f) {
            if ($file = $request->file($f)) {
                $dir = public_path('uploads/pages');
                if (! is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $name = Str::uuid().'.'.($file->guessExtension() ?: 'jpg');
                $file->move($dir, $name);
                $row[$f] = 'uploads/pages/'.$name;
                Media::push($row[$f]);
            } elseif ($request->boolean('remove_'.$f)) {
                $row[$f] = null;
            }
            if ($page && array_key_exists($f, $row) && ! empty($page->{$f}) && $page->{$f} !== $row[$f]) {
                Media::delete($page->{$f});
            }
        }
        // Un fan club se présente toujours comme non officiel.
        if (in_array($d['kind'], ['club', 'joueur'], true) && ! Str::contains(mb_strtolower((string) $row['description']), 'non officiel')) {
            $row['description'] = trim('Fan club non officiel. '.$row['description']);
        }
        if ($page) {
            DB::table('fpw_pages')->where('id', $page->id)->update($row);
            // Le nom affiché sur les anciennes publications suit le nouveau nom.
            DB::table('posts')->where('page_id', $page->id)->update(['author_name' => $row['name']]);
        } else {
            DB::table('fpw_pages')->insert($row + ['slug' => Pages::uniqueSlug($d['name']), 'created_at' => now()]);
        }
        Pages::forget();

        return back()->with('saved', $page ? 'Page enregistrée.' : 'Page créée.');
    }

    public function toggle(int $id): RedirectResponse
    {
        $page = Pages::find($id);
        abort_unless($page, 404);
        DB::table('fpw_pages')->where('id', $id)->update(['active' => ! $page->active, 'updated_at' => now()]);
        Pages::forget();

        return back()->with('saved', $page->active ? 'Page désactivée (elle n’apparaît plus).' : 'Page réactivée.');
    }

    /** Publier dans l'Actu au nom d'une page (texte et/ou photo). */
    public function publish(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'page_id' => ['required', 'integer'],
            'body' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'max:8192', 'mimetypes:image/jpeg,image/png,image/webp'],
        ], ['photo.max' => 'Photo trop lourde (8 Mo maximum).']);
        $page = Pages::find((int) $d['page_id']);
        abort_unless($page, 422);
        $body = trim((string) ($d['body'] ?? ''));
        if ($body === '' && ! $request->hasFile('photo')) {
            return back()->withInput()->withErrors(['body' => 'Écris un texte ou ajoute une photo.']);
        }
        $photo = null;
        if ($file = $request->file('photo')) {
            $dir = public_path('uploads/posts');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $name = Str::uuid().'.'.($file->guessExtension() ?: 'jpg');
            $file->move($dir, $name);
            $photo = 'uploads/posts/'.$name;
            Media::push($photo);
        }
        $id = Pages::publish($page, $body !== '' ? $body : null, $photo);

        return back()->with('saved', 'Publié au nom de « '.$page->name.' ». ')->with('published', $id);
    }

    // ------------------------------------------------------------------ brouillons IA

    public function drafts(Request $request): View
    {
        $tab = in_array($request->query('onglet'), ['brouillon', 'valide', 'publie', 'rejete'], true) ? $request->query('onglet') : 'brouillon';
        $pageId = (int) $request->query('page');
        $rows = DB::table('fpw_page_drafts')->where('status', $tab)->when($pageId, fn ($q) => $q->where('page_id', $pageId))
            ->orderBy($tab === 'publie' ? 'published_at' : 'id', $tab === 'publie' ? 'desc' : 'asc')->paginate(30)->withQueryString();

        return view('admin.pages-drafts', [
            'tab' => $tab, 'rows' => $rows, 'counts' => Drafts::counts(), 'goal' => Drafts::goal(), 'perHour' => Drafts::perHour(),
            'pages' => collect(Pages::all()), 'pageId' => $pageId, 'aiOn' => (bool) \App\Terrain\Growth\AiCoach::provider(),
        ]);
    }

    public function draftsSettings(Request $request): RedirectResponse
    {
        $d = $request->validate(['add' => ['nullable', 'integer', 'min:0', 'max:2000'], 'per_hour' => ['required', 'integer', 'min:0', 'max:20']]);
        if (! empty($d['add'])) {
            Drafts::set('drafts_goal', Drafts::goal() + (int) $d['add']);
        }
        Drafts::set('drafts_per_hour', (int) $d['per_hour']);

        return back()->with('saved', ! empty($d['add'])
            ? "{$d['add']} brouillons demandés : le robot en prépare environ 40 par heure. Publication : {$d['per_hour']} par heure, de 7 h à 23 h, une fois validés."
            : 'Rythme enregistré.');
    }

    public function draftsNow(): RedirectResponse
    {
        try {
            $n = Drafts::generate(10);
        } catch (\Throwable $e) {
            return back()->withErrors(['ai' => $e->getMessage()]);
        }

        return back()->with('saved', "{$n} brouillon(s) préparé(s).");
    }

    /** Valider, rejeter ou corriger un brouillon ; ou valider / rejeter une sélection. */
    public function draftsAction(Request $request): RedirectResponse
    {
        // Bouton d'une seule ligne : « valider-12 », « rejeter-12 »…
        if (preg_match('/^(valider|rejeter|remettre)-(\d+)$/', (string) $request->input('act'), $m)) {
            $request->merge(['do' => $m[1], 'ids' => [(int) $m[2]]]);
        }
        $d = $request->validate([
            'do' => ['required', 'in:valider,rejeter,remettre'], 'ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer'],
            'body' => ['nullable', 'array'], 'body.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $n = 0;
        foreach ($d['ids'] as $id) {
            $row = DB::table('fpw_page_drafts')->where('id', $id)->whereIn('status', ['brouillon', 'valide', 'rejete'])->first();
            if (! $row) {
                continue;
            }
            $upd = ['updated_at' => now()];
            $body = trim((string) ($d['body'][$id] ?? ''));
            if ($body !== '') {
                $upd['body'] = $body;
            }
            $upd += match ($d['do']) {
                'valider' => ['status' => 'valide', 'validated_at' => now()],
                'rejeter' => ['status' => 'rejete'],
                'remettre' => ['status' => 'brouillon', 'validated_at' => null],
            };
            DB::table('fpw_page_drafts')->where('id', $id)->update($upd);
            $n++;
        }

        return back()->with('saved', match ($d['do']) {
            'valider' => "{$n} brouillon(s) validé(s) : ils seront publiés au rythme choisi.",
            'rejeter' => "{$n} brouillon(s) rejeté(s).",
            'remettre' => "{$n} brouillon(s) remis à relire.",
        });
    }
}
