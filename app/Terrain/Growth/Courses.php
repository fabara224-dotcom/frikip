<?php

namespace App\Terrain\Growth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Formations certifiantes FootProWorld.
 *
 * Chaque formation est un dossier resources/formations/{slug}/ :
 *  - cours.md   : en-tête (titre, public, niveau, prix en GNF, durée, résumé, reconnaissance) + présentation
 *  - 01-….md, 02-….md… : les leçons (titre en première ligne « # … »)
 *  - quiz.md    : le quiz final. Une question par bloc :
 *        ? La question
 *        - mauvaise réponse
 *        * bonne réponse
 *        > explication (facultatif)
 *
 * Certificat : quiz réussi à PASS % ou plus, toutes les leçons lues. Code vérifiable sur /certificats/{code}.
 * « reconnaissance » : à remplir UNIQUEMENT quand un partenariat officiel est signé (fédération, CAF…).
 */
class Courses
{
    public const PASS = 80;

    public const AUDIENCES = ['joueurs' => 'Joueurs', 'entraineurs' => 'Entraîneurs et éducateurs', 'metiers' => 'Métiers du foot', 'parents' => 'Parents'];

    /** @var array<string, array>|null */
    private static ?array $all = null;

    /** @return array<string, array> toutes les formations, par slug */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $out = [];
        foreach (glob(resource_path('formations/*/cours.md')) ?: [] as $file) {
            $dir = dirname($file);
            $slug = basename($dir);
            [$meta, $intro] = self::parse((string) file_get_contents($file));
            $lessons = [];
            foreach (glob($dir.'/[0-9][0-9]-*.md') ?: [] as $i => $lf) {
                $raw = trim((string) file_get_contents($lf));
                $title = preg_match('/^#\s+(.+)$/m', $raw, $m) ? trim($m[1]) : 'Leçon '.($i + 1);
                $body = trim(preg_replace('/^#\s+.+$/m', '', $raw, 1));
                $lessons[] = ['n' => $i + 1, 'title' => $title, 'body' => $body, 'minutes' => max(3, (int) ceil(str_word_count($body) / 180))];
            }
            $out[$slug] = [
                'slug' => $slug,
                'title' => $meta['titre'] ?? $slug,
                'audience' => $meta['public'] ?? 'joueurs',
                'level' => $meta['niveau'] ?? 'Débutant',
                'price' => (int) ($meta['prix'] ?? 0),
                'duration' => $meta['duree'] ?? (count($lessons) * 15).' min',
                'summary' => $meta['resume'] ?? '',
                'recognition' => trim($meta['reconnaissance'] ?? ''),
                'skills' => array_values(array_filter(array_map('trim', explode('|', $meta['competences'] ?? '')))),
                'intro' => trim($intro),
                'lessons' => $lessons,
                'quiz' => is_file($dir.'/quiz.md') ? self::quiz((string) file_get_contents($dir.'/quiz.md')) : [],
                'order' => (int) ($meta['ordre'] ?? 50),
            ];
        }
        uasort($out, fn ($a, $b) => [$a['order'], $a['title']] <=> [$b['order'], $b['title']]);

        return self::$all = $out;
    }

    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    public static function free(array $c): bool
    {
        return $c['price'] <= 0;
    }

    /** Leçon en HTML (Markdown sûr : le HTML brut est neutralisé). */
    public static function html(string $md): string
    {
        return Str::markdown($md, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    // ---------- inscriptions ----------

    public static function enrollment(string $userKey, string $slug): ?object
    {
        try {
            return DB::table('course_enrollments')->where('user_key', $userKey)->where('course', $slug)->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** Accès aux leçons : formation gratuite, ou inscription payée. */
    public static function hasAccess(?string $userKey, array $c): bool
    {
        if (! $userKey) {
            return false;
        }
        $e = self::enrollment($userKey, $c['slug']);

        return $e && $e->status === 'actif';
    }

    public static function enroll(string $userKey, string $slug, string $status = 'actif', ?string $paymentRef = null): object
    {
        $now = now();
        $e = self::enrollment($userKey, $slug);
        if ($e) {
            if ($e->status !== 'actif') {
                DB::table('course_enrollments')->where('id', $e->id)->update(['status' => $status, 'payment_ref' => $paymentRef ?? $e->payment_ref, 'updated_at' => $now]);
            }
        } else {
            DB::table('course_enrollments')->insert(['user_key' => $userKey, 'course' => $slug, 'status' => $status, 'payment_ref' => $paymentRef, 'done' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        }

        return self::enrollment($userKey, $slug);
    }

    /** Paiement confirmé (appelé par Payments::markPaid). */
    public static function paid(string $paymentRef): ?object
    {
        $e = DB::table('course_enrollments')->where('payment_ref', $paymentRef)->first();
        if ($e) {
            DB::table('course_enrollments')->where('id', $e->id)->update(['status' => 'actif', 'updated_at' => now()]);
        }

        return $e;
    }

    /** @return array<int, int> numéros des leçons terminées */
    public static function done(?object $e): array
    {
        return $e ? array_values(array_map('intval', json_decode((string) $e->done, true) ?: [])) : [];
    }

    public static function markDone(object $e, int $n): void
    {
        $done = self::done($e);
        if (! in_array($n, $done, true)) {
            $done[] = $n;
            sort($done);
            DB::table('course_enrollments')->where('id', $e->id)->update(['done' => json_encode($done), 'updated_at' => now()]);
        }
    }

    public static function progress(array $c, ?object $e): int
    {
        $total = count($c['lessons']);

        return $total ? (int) round(count(array_intersect(self::done($e), range(1, $total))) / $total * 100) : 0;
    }

    // ---------- quiz et certificat ----------

    /**
     * Corrige le quiz. @param array<int, int|string|null> $answers index de la réponse choisie par question
     *
     * @return array{score: int, correct: int, total: int, passed: bool, details: array}
     */
    public static function grade(array $c, array $answers): array
    {
        $details = [];
        $correct = 0;
        foreach ($c['quiz'] as $i => $q) {
            $given = isset($answers[$i]) && $answers[$i] !== '' ? (int) $answers[$i] : null;
            $ok = $given === $q['answer'];
            $correct += $ok ? 1 : 0;
            $details[$i] = ['ok' => $ok, 'given' => $given];
        }
        $total = count($c['quiz']);
        $score = $total ? (int) round($correct / $total * 100) : 0;

        return ['score' => $score, 'correct' => $correct, 'total' => $total, 'passed' => $score >= self::PASS, 'details' => $details];
    }

    public static function certificateFor(string $userKey, string $slug): ?object
    {
        try {
            return DB::table('course_certificates')->where('user_key', $userKey)->where('course', $slug)->first();
        } catch (Throwable) {
            return null;
        }
    }

    public static function issue(string $userKey, array $c, string $holder, int $score): object
    {
        if ($cert = self::certificateFor($userKey, $c['slug'])) {
            if ($score > $cert->score) {
                DB::table('course_certificates')->where('id', $cert->id)->update(['score' => $score, 'updated_at' => now()]);
            }

            return self::certificateFor($userKey, $c['slug']);
        }
        do {
            $code = 'FPW-'.Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        } while (DB::table('course_certificates')->where('code', $code)->exists());
        DB::table('course_certificates')->insert([
            'code' => $code, 'user_key' => $userKey, 'course' => $c['slug'], 'course_title' => $c['title'],
            'holder_name' => Str::limit(trim($holder) ?: 'Membre', 110, ''), 'score' => $score,
            'issued_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return self::certificateFor($userKey, $c['slug']);
    }

    // ---------- lecture des fichiers ----------

    /** @return array{0: array<string, string>, 1: string} */
    private static function parse(string $raw): array
    {
        $meta = [];
        if (preg_match('/^---\s*\n(.*?)\n---\s*\n/s', $raw, $m)) {
            foreach (preg_split('/\n/', $m[1]) as $line) {
                if (str_contains($line, ':')) {
                    [$k, $v] = array_map('trim', explode(':', $line, 2));
                    $meta[$k] = $v;
                }
            }
            $raw = substr($raw, strlen($m[0]));
        }

        return [$meta, $raw];
    }

    /** @return array<int, array{q: string, options: array<int, string>, answer: int, why: string}> */
    private static function quiz(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\n\s*\n/', trim($raw)) as $block) {
            $q = null;
            $opts = [];
            $answer = null;
            $why = '';
            foreach (preg_split('/\n/', trim($block)) as $line) {
                $line = trim($line);
                if (str_starts_with($line, '?')) {
                    $q = trim(substr($line, 1));
                } elseif (str_starts_with($line, '*')) {
                    $answer = count($opts);
                    $opts[] = trim(substr($line, 1));
                } elseif (str_starts_with($line, '-')) {
                    $opts[] = trim(substr($line, 1));
                } elseif (str_starts_with($line, '>')) {
                    $why = trim(substr($line, 1));
                }
            }
            if ($q && count($opts) >= 2 && $answer !== null) {
                $out[] = ['q' => $q, 'options' => $opts, 'answer' => $answer, 'why' => $why];
            }
        }

        return $out;
    }
}
