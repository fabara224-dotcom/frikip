<?php

namespace App\Http\Controllers;

use App\Terrain\DataSource;
use App\Terrain\Growth\Courses;
use App\Terrain\Growth\Members;
use App\Terrain\Growth\Notifier;
use App\Terrain\Growth\Payments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/** Formations certifiantes : catalogue, leçons, quiz final, certificats vérifiables. */
class FormationController extends Controller
{
    public function __construct(private DataSource $data)
    {
    }

    public function index(Request $request): View
    {
        $me = $this->data->user();
        $aud = (string) $request->query('public', '');
        $courses = collect(Courses::all())->when(isset(Courses::AUDIENCES[$aud]), fn ($c) => $c->where('audience', $aud));

        return view('web.formations', [
            'courses' => $courses, 'aud' => $aud, 'me' => $me,
            'mine' => $me ? $this->mineMap($me['id']) : [],
        ]);
    }

    public function show(string $slug): View
    {
        $c = $this->course($slug);
        $me = $this->data->user();
        $e = $me ? Courses::enrollment($me['id'], $slug) : null;

        return view('web.formation', [
            'c' => $c, 'me' => $me, 'e' => $e,
            'access' => $me && Courses::hasAccess($me['id'], $c),
            'progress' => Courses::progress($c, $e),
            'done' => Courses::done($e),
            'cert' => $me ? Courses::certificateFor($me['id'], $slug) : null,
        ]);
    }

    public function enroll(Request $request, string $slug): RedirectResponse
    {
        $c = $this->course($slug);
        $me = $this->data->user();
        app(Members::class)->touch();
        if (Courses::hasAccess($me['id'], $c)) {
            return redirect()->route('formations.lesson', [$slug, $this->nextLesson($c, Courses::enrollment($me['id'], $slug))]);
        }
        if (Courses::free($c)) {
            Courses::enroll($me['id'], $slug);

            return redirect()->route('formations.lesson', [$slug, 1])->with('status', __('Bienvenue dans la formation !'));
        }
        // Formation payante : Orange Money, MTN MoMo ou carte, via CinetPay
        $data = $request->validate([
            'method' => ['required', 'in:om,momo,card'],
            'phone' => ['required', 'string', 'max:30', function ($a, $v, $fail) {
                if (strlen(preg_replace('/\D/', '', (string) $v)) < 8) {
                    $fail(__('Entre un numéro valide (8 chiffres minimum).'));
                }
            }],
        ], ['phone.required' => __('Entre ton numéro de téléphone.')]);
        if ($closed = PaymentController::countryClosedMessage()) {
            return back()->withInput()->withErrors(['phone' => $closed]);
        }
        $pc = app(PaymentController::class);
        if (! Payments::live() && ! $pc->simulationAllowed()) {
            return back()->withInput()->withErrors(['phone' => __('Le paiement en ligne n’est pas encore ouvert sur ce site. Réessaie bientôt.')]);
        }
        $p = app(Payments::class)->createCourse($me['id'], $c, $data['method'], Notifier::e164($data['phone']));
        Courses::enroll($me['id'], $slug, 'attente_paiement', $p->reference);
        try {
            return redirect()->away($pc->checkoutUrl($p));
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['phone' => $e->getMessage()]);
        }
    }

    public function lesson(string $slug, int $n): View|RedirectResponse
    {
        $c = $this->course($slug);
        $me = $this->data->user();
        if (! Courses::hasAccess($me['id'], $c)) {
            return redirect()->route('formations.show', $slug);
        }
        $lesson = collect($c['lessons'])->firstWhere('n', $n);
        abort_unless($lesson, 404);
        $e = Courses::enrollment($me['id'], $slug);

        return view('web.formation-lecon', [
            'c' => $c, 'l' => $lesson, 'e' => $e, 'done' => Courses::done($e),
            'progress' => Courses::progress($c, $e), 'total' => count($c['lessons']),
        ]);
    }

    public function markDone(string $slug, int $n): RedirectResponse
    {
        $c = $this->course($slug);
        $me = $this->data->user();
        abort_unless(Courses::hasAccess($me['id'], $c) && collect($c['lessons'])->firstWhere('n', $n), 404);
        Courses::markDone(Courses::enrollment($me['id'], $slug), $n);
        $next = $n + 1;

        return $next <= count($c['lessons'])
            ? redirect()->route('formations.lesson', [$slug, $next])
            : redirect()->route('formations.quiz', $slug)->with('status', __('Toutes les leçons sont terminées : passe le quiz final pour obtenir ton certificat.'));
    }

    public function quiz(string $slug): View|RedirectResponse
    {
        $c = $this->course($slug);
        $me = $this->data->user();
        if (! Courses::hasAccess($me['id'], $c)) {
            return redirect()->route('formations.show', $slug);
        }
        $e = Courses::enrollment($me['id'], $slug);

        return view('web.formation-quiz', [
            'c' => $c, 'e' => $e, 'ready' => Courses::progress($c, $e) >= 100, 'result' => session('quiz.result'),
            'answers' => session('quiz.answers', []), 'cert' => Courses::certificateFor($me['id'], $slug),
        ]);
    }

    public function submitQuiz(Request $request, string $slug): RedirectResponse
    {
        $c = $this->course($slug);
        $me = $this->data->user();
        $e = Courses::enrollment($me['id'], $slug);
        abort_unless(Courses::hasAccess($me['id'], $c) && $e, 404);
        if (Courses::progress($c, $e) < 100) {
            return redirect()->route('formations.quiz', $slug)->withErrors(['quiz' => __('Termine d’abord toutes les leçons.')]);
        }
        // 3 tentatives par jour au plus : le certificat doit récompenser ce qu'on a appris, pas les essais au hasard
        $today = DB::table('course_enrollments')->where('id', $e->id)->value('quiz_day') === now()->toDateString();
        if ($today && (int) $e->attempts >= 3) {
            return redirect()->route('formations.quiz', $slug)->withErrors(['quiz' => __('Tu as utilisé tes 3 essais du jour. Relis les leçons et réessaie demain.')]);
        }
        $answers = array_map(fn ($v) => is_numeric($v) ? (int) $v : null, (array) $request->input('a', []));
        $res = Courses::grade($c, $answers);
        DB::table('course_enrollments')->where('id', $e->id)->update([
            'attempts' => ($today ? (int) $e->attempts : 0) + 1, 'quiz_day' => now()->toDateString(), 'best_score' => max((int) $e->best_score, $res['score']),
            'completed_at' => $res['passed'] ? ($e->completed_at ?? now()) : $e->completed_at, 'updated_at' => now(),
        ]);
        if ($res['passed']) {
            $cert = Courses::issue($me['id'], $c, (string) ($me['name'] ?? ''), $res['score']);
            app(Notifier::class)->send($me['id'], 'system', __('Certificat obtenu !'), $c['title'].' · '.$cert->code, route('certificates.show', $cert->code));

            return redirect()->route('certificates.show', $cert->code)->with('status', __('Bravo ! Tu as réussi le quiz avec :s %.', ['s' => $res['score']]));
        }

        return redirect()->route('formations.quiz', $slug)->with(['quiz.result' => $res, 'quiz.answers' => $answers]);
    }

    public function mine(): View
    {
        $me = $this->data->user();
        $rows = DB::table('course_enrollments')->where('user_key', $me['id'])->orderByDesc('updated_at')->get();
        $certs = DB::table('course_certificates')->where('user_key', $me['id'])->orderByDesc('issued_at')->get()->keyBy('course');

        return view('web.formations-mine', ['rows' => $rows, 'certs' => $certs]);
    }

    /** Page publique d'un certificat : n'importe qui (club, recruteur) peut vérifier le code. */
    public function certificate(string $code): View
    {
        $cert = DB::table('course_certificates')->where('code', strtoupper($code))->first();
        abort_unless($cert, 404);

        return view('web.certificat', ['cert' => $cert, 'c' => Courses::find($cert->course)]);
    }

    public function verify(Request $request): View|RedirectResponse
    {
        $code = strtoupper(trim((string) $request->query('code', '')));
        if ($code !== '') {
            if (DB::table('course_certificates')->where('code', $code)->exists()) {
                return redirect()->route('certificates.show', $code);
            }

            return view('web.certificat-verifier', ['code' => $code, 'notFound' => true]);
        }

        return view('web.certificat-verifier', ['code' => '', 'notFound' => false]);
    }

    private function course(string $slug): array
    {
        $c = Courses::find($slug);
        abort_unless($c, 404);

        return $c;
    }

    private function nextLesson(array $c, ?object $e): int
    {
        $done = Courses::done($e);
        foreach ($c['lessons'] as $l) {
            if (! in_array($l['n'], $done, true)) {
                return $l['n'];
            }
        }

        return 1;
    }

    /** @return array<string, array{status: string, progress: int, cert: bool}> */
    private function mineMap(string $userKey): array
    {
        try {
            $rows = DB::table('course_enrollments')->where('user_key', $userKey)->get();
            $certs = DB::table('course_certificates')->where('user_key', $userKey)->pluck('course')->flip();
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            if ($c = Courses::find($r->course)) {
                $out[$r->course] = ['status' => $r->status, 'progress' => Courses::progress($c, $r), 'cert' => isset($certs[$r->course])];
            }
        }

        return $out;
    }
}
