<?php

namespace App\Http\Controllers;

use App\Terrain\DataSource;
use App\Terrain\Growth\Pages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pages officielles FootProWorld : liste, page et ses publications, suivre. */
class FpwPageController extends Controller
{
    public function __construct(private DataSource $data)
    {
    }

    public function index(): View
    {
        $me = $this->data->user();
        $pages = Pages::forViewer(collect(Pages::all())->filter(fn ($p) => $p->active));

        return view('web.pages', [
            'groups' => $pages->groupBy('kind'),
            'following' => $me ? Pages::follows($me['id']) : [],
        ]);
    }

    public function show(string $slug): View
    {
        $page = collect(Pages::all())->first(fn ($p) => $p->slug === $slug && $p->active);
        abort_unless($page, 404);
        $me = $this->data->user();
        $posts = DB::table('posts')->where('page_id', $page->id)->where('hidden', false)->orderByDesc('id')->paginate(15);
        $ids = array_map(fn ($p) => $p->id, $posts->items());
        $liked = $me && $ids ? DB::table('post_likes')->whereIn('post_id', $ids)->where('user_key', $me['id'])->pluck('post_id')->flip()->all() : [];
        $comments = [];
        foreach ($ids ? DB::table('post_comments')->whereIn('post_id', $ids)->orderByDesc('id')->get() : [] as $c) {
            if (count($comments[$c->post_id] ?? []) < 2) {
                $comments[$c->post_id][] = $c;
            }
        }

        return view('web.page', [
            'page' => $page, 'posts' => $posts, 'liked' => $liked, 'comments' => array_map('array_reverse', $comments),
            'isFollowing' => $me && isset(Pages::follows($me['id'])[$page->id]),
        ]);
    }

    /** Internationaux à l'étranger d'un pays : classement de forme sur 30 jours. */
    public function abroad(Request $request): View
    {
        $nations = \App\Terrain\Growth\Abroad::nations();
        $viewerIso = \App\Terrain\Region::info(\App\Terrain\Region::viewer())['iso'];
        $code = strtoupper((string) $request->query('pays', in_array($viewerIso, $nations, true) ? $viewerIso : ($nations[0] ?? 'GN')));
        abort_unless(in_array($code, $nations, true), 404);
        $names = [];
        foreach ($nations as $n) {
            $names[$n] = \App\Terrain\RealScores::frenchCountry($n, \App\Terrain\RealScores::SEARCH[$n] ?? $n);
        }
        $page = collect(Pages::all())->first(fn ($p) => $p->active && $p->auto === 'equipe' && strcasecmp((string) $p->team, \App\Terrain\RealScores::SEARCH[$code] ?? $code) === 0);

        return view('web.internationaux', [
            'code' => $code, 'names' => $names, 'rows' => \App\Terrain\Growth\Abroad::ranking($code, 30),
            'page' => $page, 'competitions' => collect(app(\App\Terrain\RealScores::class)->competitions())->pluck('name')->all(),
        ]);
    }

    public function follow(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        $page = collect(Pages::all())->first(fn ($p) => $p->slug === $slug && $p->active);
        abort_unless($page, 404);
        $on = Pages::toggleFollow($page, $this->data->user()['id']);
        if ($request->expectsJson()) {
            return response()->json(['following' => $on, 'followers' => (int) DB::table('fpw_pages')->where('id', $page->id)->value('followers')]);
        }

        return back()->with('status', $on ? __('Tu suis :name.', ['name' => $page->name]) : __('Tu ne suis plus :name.', ['name' => $page->name]));
    }
}
