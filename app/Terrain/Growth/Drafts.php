<?php

namespace App\Terrain\Growth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Brouillons IA pour les pages FootProWorld : quiz, sondages, débats, « Le savais-tu ? », conseils, défis.
 *
 *  1. L'admin demande N brouillons (ex. 500) : le robot en prépare 40 par heure (2 appels de 20).
 *  2. L'équipe relit, corrige, valide ou rejette (rien n'est publié sans validation).
 *  3. Le robot publie les brouillons validés au fil de la journée (rythme réglable, de 7 h à 23 h).
 *
 * L'IA n'écrit ni actualité, ni transfert, ni blessure, ni score récent : elle ne connaît pas l'actualité du jour.
 */
class Drafts
{
    public const KINDS = [
        'quiz' => 'Quiz', 'sondage' => 'Sondage', 'debat' => 'Débat', 'savais' => 'Le savais-tu ?',
        'conseil' => 'Conseil d’entraînement', 'defi' => 'Défi',
    ];

    private const PER_CALL = 20;

    private const CALLS_PER_RUN = 2;

    // ------------------------------------------------------------------ réglages (table algo_settings)

    public static function setting(string $key, int $default): int
    {
        try {
            $v = DB::table('algo_settings')->where('key', 'pages_'.$key)->value('value');
        } catch (Throwable) {
            $v = null;
        }

        return $v === null ? $default : (int) json_decode($v);
    }

    public static function set(string $key, int $value): void
    {
        DB::table('algo_settings')->updateOrInsert(['key' => 'pages_'.$key], ['value' => json_encode($value), 'updated_at' => now()]);
    }

    /** Brouillons encore à préparer. */
    public static function goal(): int
    {
        return self::setting('drafts_goal', 0);
    }

    /** Publications par heure (de 7 h à 23 h). */
    public static function perHour(): int
    {
        return max(0, min(20, self::setting('drafts_per_hour', 4)));
    }

    public static function counts(): array
    {
        try {
            return DB::table('fpw_page_drafts')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();
        } catch (Throwable) {
            return [];
        }
    }

    // ------------------------------------------------------------------ robot

    /** Un passage : préparer des brouillons si l'objectif n'est pas atteint, publier les brouillons validés. */
    public static function tick(): array
    {
        $made = 0;
        $error = null;
        for ($i = 0; $i < self::CALLS_PER_RUN && self::goal() > 0; $i++) {
            try {
                $n = self::generate(min(self::PER_CALL, self::goal()));
                $made += $n;
                self::set('drafts_goal', max(0, self::goal() - max($n, 1)));
                if ($n === 0) {
                    break;
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
                break;
            }
        }

        return ['made' => $made, 'published' => self::publishDue(), 'error' => $error];
    }

    /** Publie les brouillons validés : quelques-uns par heure, en alternant les pages. */
    public static function publishDue(): int
    {
        $hour = (int) now((string) config('terrain.timezone', 'Africa/Conakry'))->format('G');
        if ($hour < 7 || $hour >= 23) {
            return 0;
        }
        $already = DB::table('fpw_page_drafts')->where('status', 'publie')->where('published_at', '>=', now()->subMinutes(55))->count();
        $room = self::perHour() - $already;
        if ($room <= 0) {
            return 0;
        }
        $queue = DB::table('fpw_page_drafts')->where('status', 'valide')->orderBy('validated_at')->orderBy('id')->limit(200)->get();
        $done = 0;
        $usedPages = [];
        foreach ($queue as $d) {
            if ($done >= $room) {
                break;
            }
            if (isset($usedPages[$d->page_id]) && count($usedPages) < $queue->pluck('page_id')->unique()->count()) {
                continue; // une seule publication par page à chaque passage, tant qu'il y a d'autres pages
            }
            $page = Pages::find((int) $d->page_id);
            if (! $page || ! $page->active) {
                continue;
            }
            $postId = Pages::publish($page, $d->body);
            DB::table('fpw_page_drafts')->where('id', $d->id)->update(['status' => 'publie', 'post_id' => $postId, 'published_at' => now(), 'updated_at' => now()]);
            $usedPages[$d->page_id] = true;
            $done++;
        }

        return $done;
    }

    // ------------------------------------------------------------------ génération

    /** Prépare jusqu'à $count brouillons pour une page choisie (celle qui en a le moins). @return int brouillons créés */
    public static function generate(int $count = 20, ?object $page = null): int
    {
        if (! AiCoach::provider()) {
            throw new \RuntimeException('Aucune clé d’IA (ANTHROPIC_API_KEY ou GEMINI_API_KEY).');
        }
        $page ??= self::nextPage();
        if (! $page) {
            return 0;
        }
        $recent = DB::table('fpw_page_drafts')->where('page_id', $page->id)->orderByDesc('id')->limit(25)->pluck('body')
            ->map(fn ($b) => '- '.Str::limit(str_replace("\n", ' ', $b), 90))->implode("\n");

        $text = self::ask(self::system(), self::prompt($page, $count, $recent));
        $items = self::parse($text);
        $n = 0;
        foreach (array_slice($items, 0, $count) as $it) {
            $body = trim((string) ($it['texte'] ?? ''));
            if ($body === '' || mb_strlen($body) > 900) {
                continue;
            }
            DB::table('fpw_page_drafts')->insert([
                'page_id' => $page->id, 'kind' => isset(self::KINDS[$it['type'] ?? '']) ? $it['type'] : 'debat',
                'body' => $body, 'status' => 'brouillon', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $n++;
        }

        return $n;
    }

    /** Page qui a le moins de brouillons (les pages sans robot de scores d'abord). */
    private static function nextPage(): ?object
    {
        $counts = DB::table('fpw_page_drafts')->selectRaw('page_id, count(*) as n')->groupBy('page_id')->pluck('n', 'page_id')->all();

        return collect(Pages::all())->filter(fn ($p) => $p->active)
            ->sortBy(fn ($p) => [($counts[$p->id] ?? 0) + ($p->auto ? 8 : 0), $p->id])->first();
    }

    private static function system(): string
    {
        return <<<'TXT'
Tu es l'animateur des pages de FootProWorld, le réseau social du football (Guinée, Afrique de l'Ouest, et le foot du monde entier).
Tu écris des publications courtes en français, vivantes, avec quelques émojis, qui donnent envie de commenter.

Règles absolues :
- Tu ne connais pas l'actualité du jour : n'écris JAMAIS d'actualité, de transfert, de rumeur, de blessure, de score récent, de classement actuel ni de « cette saison ».
- N'affirme un fait (record, date, palmarès) que s'il est ancien, très connu et certain. Au moindre doute, transforme-le en question ouverte.
- Ne parle jamais au nom d'un joueur ou d'un club. Un fan club parle comme un groupe de supporters, non officiel.
- Pas d'insulte, pas de moquerie d'un pays, d'une ethnie ou d'une religion, pas de paris d'argent.
- Varie les formats : quiz (3 ou 4 choix A/B/C/D, puis à la fin « Réponse : … » après une ligne vide), sondage (2 à 4 choix avec émojis), débat (une question qui divise),
  « Le savais-tu ? » (un fait certain et ancien), conseil d'entraînement (concret, sûr, adapté aux jeunes), défi (geste technique à filmer et publier sur FootProWorld).
- Chaque publication fait 2 à 8 lignes (600 caractères au plus) et se termine par une invitation à répondre en commentaire.

Réponds uniquement avec un tableau JSON : [{"type":"quiz|sondage|debat|savais|conseil|defi","texte":"..."}]
TXT;
    }

    private static function prompt(object $page, int $count, string $recent): string
    {
        $about = match ($page->kind) {
            'competition' => 'Page de la compétition « '.($page->competition ?: $page->name).' » : histoire, grands matchs, légendes, débats de supporters.',
            'selection' => 'Page de la sélection nationale ('.($page->country ?: $page->team).') : histoire, légendes, fierté nationale, débats.',
            'club' => 'Fan club NON OFFICIEL ('.$page->name.') : souvenirs de supporters, légendes du club, débats, quiz.',
            'joueur' => 'Fan club NON OFFICIEL ('.$page->name.') : carrière passée et records anciens bien connus, débats, quiz. Jamais d’actualité.',
            default => match (true) {
                str_contains($page->slug, 'analyse') => 'Page « '.$page->name.' » pour les analystes : principes tactiques intemporels expliqués simplement (systèmes de jeu, pressing, couverture, rôles), exercices d’observation à faire en regardant un match, débats tactiques. Jamais d’analyse d’un match récent.',
                str_contains($page->slug, 'prono') => 'Page « '.$page->name.' » de pronostics, jeu GRATUIT sans argent : questions de pronostic à long terme (« qui gagnera la prochaine CAN ? », « combien de buts pour… »), sondages, défis entre fans. Jamais de cote, de pari, de site de paris ni d’argent.',
                str_contains($page->slug, 'mercato') => 'Page « '.$page->name.' » : uniquement des débats et sondages (« quel profil devrait recruter… »), jamais de rumeur ni de transfert.',
                default => 'Page « '.$page->name.' » : '.($page->description ?: 'football en général').'.',
            },
        };

        return "Prépare {$count} publications différentes pour cette page.\n{$about}\n"
            .($page->country === 'Guinée' || $page->kind === 'actu' ? "Pense aussi au football guinéen et africain (Syli National, Ligue 1 Pro, académies, jeunes talents).\n" : '')
            ."Mélange les formats (au moins 4 formats différents).\n"
            .($recent !== '' ? "Ne répète pas ces sujets déjà traités :\n{$recent}\n" : '');
    }

    /** @return list<array{type?: string, texte?: string}> */
    private static function parse(string $text): array
    {
        $text = trim($text);
        if (preg_match('/\[.*\]/s', $text, $m)) {
            $text = $m[0];
        }
        $data = json_decode($text, true);

        return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
    }

    private static function ask(string $system, string $user): string
    {
        if (AiCoach::provider() === 'gemini') {
            $model = (string) config('terrain.ai_coach.gemini_model', 'gemini-4-hydrogen');
            $r = Http::timeout(120)->acceptJson()->withHeaders(['x-goog-api-key' => (string) config('terrain.ai_coach.gemini_key')])
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', [
                    'system_instruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                    'generationConfig' => ['maxOutputTokens' => 8000, 'temperature' => 0.9, 'responseMimeType' => 'application/json'],
                ]);
            if (! $r->successful()) {
                Log::warning('Brouillons IA (Gemini) '.$r->status().' : '.Str::limit($r->body(), 400));
                throw new \RuntimeException('L’IA ne répond pas ('.$r->status().').');
            }

            return collect($r->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode('');
        }
        $r = Http::timeout(120)->acceptJson()->withHeaders(['x-api-key' => (string) config('terrain.ai_coach.key'), 'anthropic-version' => '2023-06-01'])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => (string) config('terrain.ai_coach.model', 'claude-sonnet-5-5'),
                'max_tokens' => 8000, 'temperature' => 0.9,
                'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
                'messages' => [['role' => 'user', 'content' => $user]],
            ]);
        if (! $r->successful()) {
            Log::warning('Brouillons IA (Anthropic) '.$r->status().' : '.Str::limit($r->body(), 400));
            throw new \RuntimeException('L’IA ne répond pas ('.$r->status().').');
        }

        return collect($r->json('content', []))->where('type', 'text')->pluck('text')->implode("\n");
    }
}
