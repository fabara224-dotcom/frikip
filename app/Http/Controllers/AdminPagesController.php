<?php

namespace App\Http\Controllers;

use App\Support\Media;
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
        ], ['competition.required_if' => 'Choisis la compétition.', 'team.required_if' => 'Écris le nom de l’équipe (comme sur API-Football, en anglais).']);

        $row = [
            'name' => $d['name'], 'kind' => $d['kind'], 'description' => $d['description'] ?? null,
            'color' => $d['color'] ?? '#1F7A4A', 'country' => ($d['country'] ?? '') ?: null,
            'auto' => ($d['auto'] ?? '') ?: null,
            'competition' => ($d['auto'] ?? '') === 'competition' ? $d['competition'] : null,
            'team' => ($d['auto'] ?? '') === 'equipe' ? $d['team'] : null,
            'active' => $request->boolean('active', ! $page || $page->active), 'updated_at' => now(),
        ];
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
}
