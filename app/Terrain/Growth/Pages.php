<?php

namespace App\Terrain\Growth;

use App\Terrain\RealScores;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pages officielles FootProWorld : des comptes thématiques tenus par l'équipe (actu, compétitions,
 * sélections, fan clubs non officiels) qui animent l'Actu.
 *
 * Règles d'honnêteté :
 *  - chaque page porte le badge « Page FootProWorld » ; un fan club est marqué « non officiel » ;
 *  - une page ne se fait jamais passer pour un joueur, un club ou un média réel ;
 *  - contenu automatique = scores, programmes et classements réels (API-Football), écrits avec nos mots.
 *
 * Robot : php artisan frikip:pages (toutes les heures). Chaque publication automatique a une référence
 * unique par page (fpw_page_autoposts), donc rien n'est publié deux fois.
 */
class Pages
{
    public const KINDS = [
        'actu' => 'Actu', 'competition' => 'Compétition', 'selection' => 'Sélection nationale',
        'club' => 'Fan club (club)', 'joueur' => 'Fan club (joueur)',
    ];

    public const AUTO = [
        '' => 'Manuel (l’équipe publie)', 'resume' => 'Résumé de toutes les compétitions',
        'competition' => 'Une compétition', 'equipe' => 'Une équipe',
        'pronos' => 'Pronostics du jour (jeu gratuit, sans argent)',
    ];

    /** Résultats plus anciens que ça : on ne les publie plus (premier lancement, panne du robot). */
    private const MAX_AGE_HOURS = 36;

    /** Le programme du jour part à partir de cette heure (heure de Conakry). */
    private const PROGRAMME_HOUR = 7;

    /** Pages de départ : [slug, nom, type, couleur, auto, compétition, équipe, pays, description]. */
    public const PRESETS = [
        ['fpw-actu', 'FootProWorld Actu', 'actu', '#1F7A4A', 'resume', null, null, null, 'Les résultats, le programme et l’essentiel du foot chaque jour.'],
        ['fpw-foot-guineen', 'FPW Foot Guinéen', 'competition', '#CE1126', 'competition', 'Ligue 1 Pro (Guinée)', null, 'Guinée', 'Le championnat de Guinée : scores, programme, classement.'],
        ['fpw-mercato', 'FPW Mercato', 'actu', '#7A3E9D', null, null, null, null, 'Transferts, rumeurs vérifiées et signatures.'],
        ['fpw-records', 'FPW Records & Stats', 'actu', '#B8860B', null, null, null, null, 'Records, chiffres fous et statistiques.'],
        ['fpw-foot-africain', 'FPW Foot Africain', 'actu', '#0B6E4F', null, null, null, null, 'Les talents et les compétitions du continent.'],
        ['fpw-analyse-tactique', 'FPW Analyse tactique', 'actu', '#264653', null, null, null, null, 'Systèmes de jeu, pressing, rôles des joueurs : le football expliqué par des analystes.'],
        ['fpw-analyse-video', 'FPW Analyse vidéo', 'actu', '#2A9D8F', null, null, null, null, 'Décortiquer une action, un but, un placement : le coin des analystes vidéo.'],
        ['fpw-pronostics', 'FPW Pronostics', 'actu', '#FF7A00', 'pronos', null, null, null, 'Les grands matchs du jour : donne ton score exact en commentaire et compare avec la communauté. Jeu gratuit, sans argent.'],
        ['fpw-pronos-ligue-1-pro', 'FPW Pronos Ligue 1 Pro', 'actu', '#CE1126', 'pronos', 'Ligue 1 Pro (Guinée)', null, 'Guinée', 'Les pronostics des matchs de la Ligue 1 Pro guinéenne. Jeu gratuit, sans argent.'],
        ['fpw-ldc', 'FPW Ligue des champions', 'competition', '#0B1F4B', 'competition', 'Ligue des champions', null, null, 'Scores, programme et classement de la Ligue des champions.'],
        ['fpw-europa', 'FPW Ligue Europa', 'competition', '#E86A10', 'competition', 'Ligue Europa', null, null, 'Scores et programme de la Ligue Europa.'],
        ['fpw-premier-league', 'FPW Premier League', 'competition', '#3D195B', 'competition', 'Premier League', null, null, 'Le championnat d’Angleterre en direct.'],
        ['fpw-liga', 'FPW Liga', 'competition', '#EE3524', 'competition', 'Liga', null, null, 'Le championnat d’Espagne en direct.'],
        ['fpw-serie-a', 'FPW Serie A', 'competition', '#024494', 'competition', 'Serie A', null, null, 'Le championnat d’Italie en direct.'],
        ['fpw-bundesliga', 'FPW Bundesliga', 'competition', '#D20515', 'competition', 'Bundesliga', null, null, 'Le championnat d’Allemagne en direct.'],
        ['fpw-ligue-1', 'FPW Ligue 1 France', 'competition', '#091C3E', 'competition', 'Ligue 1 (France)', null, null, 'Le championnat de France en direct.'],
        ['fpw-caf-ldc', 'FPW Ligue des champions CAF', 'competition', '#00843D', 'competition', 'Ligue des champions CAF', null, null, 'Les meilleurs clubs d’Afrique.'],
        ['fpw-caf-confederation', 'FPW Coupe de la Confédération', 'competition', '#A0522D', 'competition', 'Coupe de la Confédération CAF', null, null, 'La deuxième coupe d’Afrique des clubs.'],
        ['fpw-can', 'FPW CAN', 'competition', '#F2A900', 'competition', 'Coupe d\'Afrique des nations', null, null, 'La Coupe d’Afrique des nations.'],
        ['fpw-coupe-du-monde', 'FPW Coupe du monde', 'competition', '#8A1538', 'competition', 'Coupe du monde', null, null, 'La Coupe du monde et ses qualifications.'],
        ['fpw-syli-national', 'FPW Syli National', 'selection', '#CE1126', 'equipe', null, 'Guinea', 'Guinée', 'Tout sur l’équipe de Guinée.'],
        ['fan-club-horoya', 'Fan Club Horoya AC', 'club', '#B22222', 'equipe', null, 'Horoya AC', 'Guinée', 'Fan club non officiel des supporters du Horoya.'],
        ['fan-club-hafia', 'Fan Club Hafia FC', 'club', '#228B22', 'equipe', null, 'Hafia FC', 'Guinée', 'Fan club non officiel des supporters du Hafia.'],
        ['fan-club-real-madrid', 'Fan Club Real Madrid', 'club', '#FEBE10', 'equipe', null, 'Real Madrid', null, 'Fan club non officiel des supporters du Real.'],
        ['fan-club-barca', 'Fan Club FC Barcelone', 'club', '#A50044', 'equipe', null, 'Barcelona', null, 'Fan club non officiel des supporters du Barça.'],
        ['fan-club-psg', 'Fan Club PSG', 'club', '#004170', 'equipe', null, 'Paris Saint Germain', null, 'Fan club non officiel des supporters du PSG.'],
        ['fan-club-man-city', 'Fan Club Manchester City', 'club', '#6CABDD', 'equipe', null, 'Manchester City', null, 'Fan club non officiel des supporters de City.'],
        ['fan-club-liverpool', 'Fan Club Liverpool', 'club', '#C8102E', 'equipe', null, 'Liverpool', null, 'Fan club non officiel des supporters des Reds.'],
        ['fan-club-arsenal', 'Fan Club Arsenal', 'club', '#EF0107', 'equipe', null, 'Arsenal', null, 'Fan club non officiel des supporters des Gunners.'],
        ['fan-club-man-united', 'Fan Club Manchester United', 'club', '#DA291C', 'equipe', null, 'Manchester United', null, 'Fan club non officiel des supporters de United.'],
        ['fan-club-chelsea', 'Fan Club Chelsea', 'club', '#034694', 'equipe', null, 'Chelsea', null, 'Fan club non officiel des supporters des Blues.'],
        ['fan-club-bayern', 'Fan Club Bayern Munich', 'club', '#DC052D', 'equipe', null, 'Bayern München', null, 'Fan club non officiel des supporters du Bayern.'],
        ['fan-club-juventus', 'Fan Club Juventus', 'club', '#111111', 'equipe', null, 'Juventus', null, 'Fan club non officiel des supporters de la Juve.'],
        ['fan-club-ronaldo', 'Fan Club Cristiano Ronaldo', 'joueur', '#006C35', null, null, null, null, 'Fan club non officiel. Les exploits et les records de CR7.'],
        ['fan-club-messi', 'Fan Club Lionel Messi', 'joueur', '#75AADB', null, null, null, null, 'Fan club non officiel. Les exploits et les records de Messi.'],
        ['fan-club-mbappe', 'Fan Club Kylian Mbappé', 'joueur', '#002654', null, null, null, null, 'Fan club non officiel. Les buts et les records de Mbappé.'],
        ['fan-club-guirassy', 'Fan Club Serhou Guirassy', 'joueur', '#CE1126', null, null, null, 'Guinée', 'Fan club non officiel. Le buteur du Syli National.'],
        ['fan-club-salah', 'Fan Club Mohamed Salah', 'joueur', '#C8102E', null, null, null, null, 'Fan club non officiel. Les exploits du Pharaon.'],
        ['fan-club-vinicius', 'Fan Club Vinícius Júnior', 'joueur', '#FEBE10', null, null, null, null, 'Fan club non officiel. Les dribbles et les buts de Vini.'],
    ];

    /** @var array<int, object>|null */
    private static ?array $cache = null;

    private static int $tables = 0;

    /** @var array<string, bool> matchs dont on a le détail (buteurs, cartons) pendant ce passage */
    private static array $detailed = [];

    // ------------------------------------------------------------------ lecture

    /** @return array<int, object> toutes les pages, par identifiant */
    public static function all(): array
    {
        if (self::$cache === null) {
            try {
                self::$cache = DB::table('fpw_pages')->orderBy('id')->get()->keyBy('id')->all();
            } catch (Throwable) {
                self::$cache = [];
            }
        }

        return self::$cache;
    }

    public static function find(?int $id): ?object
    {
        return $id ? (self::all()[$id] ?? null) : null;
    }

    public static function forget(): void
    {
        self::$cache = null;
    }

    public static function isFanClub(object $page): bool
    {
        return in_array($page->kind, ['club', 'joueur'], true);
    }

    /** Petit symbole du coin de l'avatar : drapeau du pays, sinon un symbole selon le type de page. */
    public static function badge(object $page): string
    {
        $iso = $page->country ? (\App\Terrain\Region::COUNTRIES[$page->country][0] ?? (self::OTHER_ISO[$page->country] ?? null)) : null;
        if ($iso && in_array($page->kind, ['competition', 'selection'], true)) {
            return self::flag($iso);
        }

        return match ($page->kind) {
            'competition' => '🏆', 'selection' => '🌍', 'club' => '🏟️', 'joueur' => '⭐',
            default => match (true) {
                str_contains($page->slug, 'mercato') => '🔁', str_contains($page->slug, 'record') => '📊',
                str_contains($page->slug, 'prono') => '🔮', str_contains($page->slug, 'analyse') => '📐',
                str_contains($page->slug, 'africain') => '🌍', default => '⚽',
            },
        };
    }

    public const OTHER_ISO = ['France' => 'FR', 'Belgique' => 'BE', 'Portugal' => 'PT', 'Espagne' => 'ES', 'Italie' => 'IT', 'Allemagne' => 'DE',
        'Turquie' => 'TR', 'Arabie saoudite' => 'SA', 'Pays-Bas' => 'NL', 'Algérie' => 'DZ', 'Tunisie' => 'TN', 'Égypte' => 'EG', 'Afrique du Sud' => 'ZA'];

    public static function flag(string $iso): string
    {
        $iso = strtoupper($iso);

        return mb_chr(0x1F1E6 + ord($iso[0]) - 65).mb_chr(0x1F1E6 + ord($iso[1]) - 65);
    }

    public static function initials(string $name): string
    {
        $name = preg_replace('/^(FPW|Fan Club)\s+/u', '', $name);

        return collect(preg_split('/\s+/', trim((string) $name)))->filter(fn ($w) => preg_match('/^\p{L}/u', $w))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    }

    // ------------------------------------------------------------------ création

    /** Crée les pages de départ qui n'existent pas encore. @return int nombre de pages créées */
    public static function seed(): int
    {
        $n = 0;
        foreach (self::PRESETS as [$slug, $name, $kind, $color, $auto, $comp, $team, $country, $desc]) {
            $n += DB::table('fpw_pages')->insertOrIgnore([
                'slug' => $slug, 'name' => $name, 'kind' => $kind, 'color' => $color, 'auto' => $auto,
                'competition' => $comp, 'team' => $team, 'country' => $country, 'description' => $desc,
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        self::forget();

        return $n;
    }

    public static function uniqueSlug(string $name, ?int $except = null): string
    {
        $base = Str::slug($name) ?: 'page';
        $slug = $base;
        for ($i = 2; DB::table('fpw_pages')->where('slug', $slug)->when($except, fn ($q) => $q->where('id', '!=', $except))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /**
     * Une page par championnat suivi (API_FOOTBALL_LEAGUES et API_FOOTBALL_COUNTRY) et une page par sélection
     * dont on suit les internationaux (API_FOOTBALL_NATIONS). @return int pages créées
     */
    public static function syncCompetitions(RealScores $scores): int
    {
        if (! $scores->enabled()) {
            return 0;
        }
        $n = 0;
        $have = collect(self::all());
        foreach ($scores->competitions() as $c) {
            if ($have->contains(fn ($p) => self::same((string) $p->competition, $c['name']))) {
                continue;
            }
            $country = ! empty($c['national']) ? RealScores::frenchCountry((string) ($c['country_code'] ?? ''), $c['country']) : null;
            $n += DB::table('fpw_pages')->insertOrIgnore([
                'slug' => self::uniqueSlug('fpw '.$c['name']), 'name' => 'FPW '.$c['name'], 'kind' => 'competition',
                'color' => self::colorFor($c['name']), 'auto' => 'competition', 'competition' => $c['name'],
                'country' => $country, 'description' => 'Scores, buteurs, programme et classement : '.$c['name'].'.',
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach (Abroad::nations() as $code) {
            $team = RealScores::SEARCH[$code] ?? null;
            if (! $team || $have->contains(fn ($p) => self::same((string) $p->team, $team))) {
                continue;
            }
            $fr = RealScores::frenchCountry($code, $team);
            $n += DB::table('fpw_pages')->insertOrIgnore([
                'slug' => self::uniqueSlug('fpw selection '.$fr), 'name' => 'FPW Sélection '.$fr, 'kind' => 'selection',
                'color' => self::colorFor($fr), 'auto' => 'equipe', 'team' => $team, 'country' => $fr,
                'description' => 'L’équipe nationale et ses internationaux à l’étranger : '.$fr.'.',
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if ($n) {
            self::forget();
        }

        return $n;
    }

    private static function colorFor(string $name): string
    {
        $palette = ['#1F7A4A', '#0B1F4B', '#7A3E9D', '#B8860B', '#CE1126', '#00843D', '#E86A10', '#024494', '#A0522D', '#3D195B'];

        return $palette[abs(crc32($name)) % count($palette)];
    }

    /** Pages du pays du visiteur d'abord (ex. le foot guinéen pour un visiteur en Guinée). */
    public static function forViewer(iterable $pages, ?string $country = null): \Illuminate\Support\Collection
    {
        $country ??= \App\Terrain\Region::viewer();

        return collect($pages)->sortBy(fn ($p) => [$p->country === $country ? 0 : 1, -$p->followers, $p->id])->values();
    }

    /** Publie dans l'Actu au nom d'une page. @return int identifiant de la publication */
    public static function publish(object $page, ?string $body, ?string $photo = null): int
    {
        return (int) DB::table('posts')->insertGetId([
            'user_key' => 'page:'.$page->slug, 'author_name' => $page->name, 'author_role' => 'page',
            'athlete_id' => null, 'page_id' => $page->id, 'body' => $body, 'photo' => $photo,
            'country' => $page->country, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ suivre

    public static function follows(string $userKey): array
    {
        try {
            return DB::table('fpw_page_follows')->where('user_key', $userKey)->pluck('page_id')->flip()->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** @return bool vrai si la page est maintenant suivie */
    public static function toggleFollow(object $page, string $userKey): bool
    {
        return DB::transaction(function () use ($page, $userKey) {
            $gone = DB::table('fpw_page_follows')->where('page_id', $page->id)->where('user_key', $userKey)->delete();
            if (! $gone) {
                DB::table('fpw_page_follows')->insert(['page_id' => $page->id, 'user_key' => $userKey, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('fpw_pages')->where('id', $page->id)->update(['followers' => DB::table('fpw_page_follows')->where('page_id', $page->id)->count()]);

            return ! $gone;
        });
    }

    // ------------------------------------------------------------------ robot

    /**
     * Publications automatiques des pages à partir des vrais scores.
     *
     * @return array{posted: int, found: int, skipped: string|null}
     */
    public static function run(RealScores $scores, ?Carbon $now = null): array
    {
        $tz = (string) config('terrain.timezone', 'Africa/Conakry');
        $now = ($now ?? now())->copy()->setTimezone($tz);
        if (! $scores->enabled()) {
            return ['posted' => 0, 'found' => 0, 'skipped' => 'API-Football n’est pas configuré (API_FOOTBALL_KEY).'];
        }
        try {
            self::seed(); // nouvelles pages de départ ajoutées par une mise à jour
            self::syncCompetitions($scores);
        } catch (Throwable $e) {
            Log::warning('Pages : création des pages de championnat', ['error' => $e->getMessage()]);
        }
        $pages = array_filter(self::all(), fn ($p) => $p->active && $p->auto);
        if (! $pages) {
            return ['posted' => 0, 'found' => 0, 'skipped' => 'Aucune page automatique active.'];
        }

        // Références restées sans publication (publication ratée) : on les libère pour réessayer.
        DB::table('fpw_page_autoposts')->whereNull('post_id')->where('created_at', '<', now()->subMinutes(5))->delete();

        // Deux appels au plus (hier, aujourd'hui) : mis en cache par RealScores, partagés par toutes les pages.
        $yesterday = $now->copy()->subDay()->toDateString();
        $matches = array_merge($scores->day($yesterday), $scores->today());
        $finished = array_values(array_filter($matches, fn ($m) => $m['status'] === 'finished'
            && $m['ts'] >= $now->getTimestamp() - self::MAX_AGE_HOURS * 3600 && $m['ts'] <= $now->getTimestamp()));
        $todayDate = $now->toDateString();
        $upcoming = array_values(array_filter($matches, fn ($m) => $m['status'] === 'upcoming'
            && Carbon::createFromTimestamp($m['ts'], $tz)->toDateString() === $todayDate));
        usort($finished, fn ($a, $b) => $a['ts'] <=> $b['ts']);
        usort($upcoming, fn ($a, $b) => $a['ts'] <=> $b['ts']);

        // Détail des matchs terminés (buteurs, cartons, compositions) : 20 matchs par appel, gardé 30 jours.
        // Priorité : championnats nationaux puis l'ordre des réglages, les plus récents d'abord.
        $rank = array_flip(array_keys($scores->competitions()));
        $wanted = collect($finished)->sortBy(fn ($m) => [$rank[$m['league_id'] ?? 0] ?? 99, -$m['ts']])->pluck('id')->all();
        $raw = $scores->details($wanted);
        self::$detailed = array_fill_keys(array_keys($raw), true);
        foreach ($finished as $i => $m) {
            if (isset($raw[$m['id']])) {
                $finished[$i] = array_merge($m, ['events' => $scores->mapRaw($raw[$m['id']])['events']]);
            }
        }
        $abroad = 0;
        try {
            $abroad = Abroad::record($scores, $raw, $finished);
        } catch (Throwable $e) {
            Log::warning('Internationaux', ['error' => $e->getMessage()]);
        }

        $posted = 0;
        $errors = [];
        foreach ($pages as $page) {
            try {
                $posted += self::runPage($page, $scores, $finished, $upcoming, $now, $yesterday);
            } catch (Throwable $e) {
                Log::warning('Robot des pages', ['page' => $page->slug, 'error' => $e->getMessage()]);
                $errors[] = $page->name.' : '.Str::limit($e->getMessage(), 160);
            }
        }
        $byStatus = array_count_values(array_column($matches, 'status'));
        // Lundi : la semaine des internationaux sur la page de chaque sélection suivie.
        if ($now->isMonday() && (int) $now->format('G') >= self::PROGRAMME_HOUR) {
            foreach (Abroad::nations() as $code) {
                $page = collect(self::all())->first(fn ($p) => $p->active && $p->auto === 'equipe' && self::same((string) $p->team, RealScores::SEARCH[$code] ?? $code));
                $text = $page ? Abroad::weeklyText($code, $now) : null;
                if ($page && $text) {
                    $posted += self::once($page, 'abroad:'.$now->format('o-\WW'), $text);
                }
            }
        }

        return ['posted' => $posted, 'found' => count($matches), 'skipped' => null, 'errors' => array_slice($errors, 0, 2),
            'detail' => sprintf('%d terminé(s) dans les dernières 36 h, %d à venir aujourd’hui, %d en cours ; %d ligne(s) de stats d’internationaux', count($finished), count($upcoming), $byStatus['live'] ?? 0, $abroad),
            'competitions' => array_values(array_unique(array_column($matches, 'competition_name')))];
    }

    private static function runPage(object $page, RealScores $scores, array $finished, array $upcoming, Carbon $now, string $yesterday): int
    {
        $n = 0;
        $morning = (int) $now->format('G') >= self::PROGRAMME_HOUR;

        if ($page->auto === 'resume') {
            // Résumé : les résultats d'hier (le matin) et le programme du jour, toutes compétitions.
            $yRes = array_values(array_filter($finished, fn ($m) => Carbon::createFromTimestamp($m['ts'], $now->getTimezone())->toDateString() === $yesterday));
            if ($morning && $yRes) {
                $n += self::once($page, 'digest:'.$yesterday, self::digestText($yRes));
            }
            if ($morning && $upcoming) {
                $n += self::once($page, 'prog:'.$now->toDateString(), self::programmeText($upcoming, null));
            }

            return $n;
        }

        if ($page->auto === 'pronos') {
            return self::runPronos($page, $scores, $finished, $upcoming, $now, $yesterday, $morning);
        }

        $mine = fn (array $m) => $page->auto === 'competition'
            ? self::same($m['competition_name'], (string) $page->competition)
            : (self::same($m['home'], (string) $page->team) || self::same($m['away'], (string) $page->team));

        foreach (array_filter($finished, $mine) as $m) {
            // Offre gratuite : le détail arrive quelques matchs à la fois. On attend jusqu'à 6 h pour publier
            // le score avec les buteurs ; après, on publie le score seul.
            if (! isset(self::$detailed[$m['id']]) && \Illuminate\Support\Facades\Cache::has('terrain.real.no_ids')
                && $m['ts'] > $now->getTimestamp() - 8 * 3600) {
                continue;
            }
            $n += self::once($page, 'res:'.$m['id'], self::resultText($m, $page));
        }
        $today = array_values(array_filter($upcoming, $mine));
        if ($morning && $today) {
            $n += self::once($page, 'prog:'.$now->toDateString(), self::programmeText($today, $page));
        }

        // Classement : une fois par semaine (le lundi), pour les pages de compétition.
        if ($page->auto === 'competition' && $now->isMonday() && $morning && self::$tables < 3) {
            $ref = 'table:'.$now->format('o-\WW');
            $done = DB::table('fpw_page_autoposts')->where('page_id', $page->id)->where('ref', $ref)->exists();
            if (! $done && ($id = self::competitionId($scores, (string) $page->competition))) {
                self::$tables++; // 3 classements par passage au plus (quota d'API-Football)
                $league = $scores->league($id);
                $rows = $league['standings'][0]['rows'] ?? [];
                if (count($rows) >= 3) {
                    $n += self::once($page, $ref, self::tableText($rows, $page));
                }
            }
        }

        return $n;
    }

    /**
     * Pronostics (jeu gratuit, sans argent) : le matin, les grands matchs du jour à pronostiquer en commentaire ;
     * le lendemain matin, les vrais scores de ces matchs.
     */
    private static function runPronos(object $page, RealScores $scores, array $finished, array $upcoming, Carbon $now, string $yesterday, bool $morning): int
    {
        if (! $morning) {
            return 0;
        }
        $n = 0;
        $rank = array_flip(array_keys($scores->competitions()));
        $in = fn (array $m) => ! $page->competition || self::same($m['competition_name'], (string) $page->competition);
        $key = fn (string $date) => 'pages.pronos.'.$page->id.'.'.$date;

        $picked = \Illuminate\Support\Facades\Cache::get($key($yesterday), []);
        $done = array_values(array_filter($finished, fn ($m) => in_array($m['id'], $picked, true)));
        if ($done) {
            $lines = array_map(fn ($m) => "• {$m['home']} {$m['hs']} – {$m['as']} {$m['away']}", $done);
            $n += self::once($page, 'pronos-res:'.$yesterday, "✅ Les vrais scores des pronos d’hier\n".implode("\n", $lines)
                ."\n\nQui avait trouvé le score exact ? Dis-le en commentaire 👏");
        }

        $today = collect($upcoming)->filter($in)->sortBy(fn ($m) => [$rank[$m['league_id'] ?? 0] ?? 99, $m['ts']])->take(6)->values()->all();
        if ($today) {
            $tz = (string) config('terrain.timezone', 'Africa/Conakry');
            $lines = array_map(fn ($m) => '• '.Carbon::createFromTimestamp($m['ts'], $tz)->format('H:i')."  {$m['home']} – {$m['away']} ({$m['competition_name']})", $today);
            $made = self::once($page, 'pronos:'.$now->toDateString(), "🔮 Les pronos du jour".($page->competition ? ' · '.$page->competition : '')."\n".implode("\n", $lines)
                ."\n\nÉcris tes scores exacts en commentaire, par exemple : « Horoya 2-1 Hafia ». Demain matin, on compare avec les vrais résultats !\n(Jeu gratuit, pour le plaisir : aucun pari, aucun argent.)");
            if ($made) {
                \Illuminate\Support\Facades\Cache::put($key($now->toDateString()), array_column($today, 'id'), 3 * 86400);
            }
            $n += $made;
        }

        return $n;
    }

    /** Publie une seule fois par page et par référence. @return int 1 si publié */
    private static function once(object $page, string $ref, string $body): int
    {
        $inserted = DB::table('fpw_page_autoposts')->insertOrIgnore(['page_id' => $page->id, 'ref' => $ref, 'created_at' => now(), 'updated_at' => now()]);
        if (! $inserted) {
            return 0;
        }
        try {
            $postId = self::publish($page, $body);
        } catch (Throwable $e) {
            // Publication ratée : on retire la référence pour réessayer au prochain passage.
            DB::table('fpw_page_autoposts')->where('page_id', $page->id)->where('ref', $ref)->delete();
            throw $e;
        }
        DB::table('fpw_page_autoposts')->where('page_id', $page->id)->where('ref', $ref)->update(['post_id' => $postId]);

        return 1;
    }

    private static function same(string $a, string $b): bool
    {
        return $b !== '' && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    private static function competitionId(RealScores $scores, string $name): ?int
    {
        foreach ($scores->competitions() as $id => $c) {
            if (self::same($c['name'], $name)) {
                return (int) $id;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ textes

    public static function resultText(array $m, object $page): string
    {
        $line = "{$m['home']} {$m['hs']} – {$m['as']} {$m['away']}";
        $head = '✅ Score final · '.$m['competition'];
        if ($page->auto === 'equipe' && $page->team) {
            $team = (string) $page->team;
            $ours = self::same($m['home'], $team) ? [$m['hs'], $m['as']] : [$m['as'], $m['hs']];
            $head = ($ours[0] > $ours[1] ? '🎉 Victoire' : ($ours[0] === $ours[1] ? '🤝 Match nul' : '😞 Défaite')).' · '.$m['competition'];
        }

        return $head."\n".$line.self::eventsText($m)."\n\nTon avis sur ce match ? Dis-le en commentaire 👇";
    }

    /** Buteurs et cartons d'un match (quand le fournisseur les donne). */
    public static function eventsText(array $m): string
    {
        $goals = ['h' => [], 'a' => []];
        $yellow = $red = 0;
        foreach ($m['events'] ?? [] as $e) {
            if ($e['type'] === 'but') {
                $goals[$e['side']][] = $e['player'].' '.$e['label']."'";
            } elseif ($e['type'] === 'jaune') {
                $yellow++;
            } elseif ($e['type'] === 'rouge') {
                $red++;
            }
        }
        $out = '';
        if ($goals['h'] || $goals['a']) {
            $out .= "\n⚽ ".($goals['h'] ? implode(', ', $goals['h']) : '—').'  |  '.($goals['a'] ? implode(', ', $goals['a']) : '—');
        }
        if ($yellow || $red) {
            $out .= "\n".($yellow ? '🟨 '.$yellow.' carton'.($yellow > 1 ? 's' : '').' jaune'.($yellow > 1 ? 's' : '') : '')
                .($yellow && $red ? ' · ' : '').($red ? '🟥 '.$red.' carton'.($red > 1 ? 's' : '').' rouge'.($red > 1 ? 's' : '') : '');
        }

        return $out;
    }

    public static function programmeText(array $matches, ?object $page): string
    {
        $title = match ($page->auto ?? null) {
            'competition' => '📅 Au programme aujourd’hui · '.$page->competition,
            'equipe' => '📅 Jour de match !',
            default => '📅 Les matchs à suivre aujourd’hui',
        };
        $lines = [];
        foreach (array_slice($matches, 0, 12) as $m) {
            $hour = Carbon::createFromTimestamp($m['ts'], (string) config('terrain.timezone', 'Africa/Conakry'))->format('H:i');
            $lines[] = "• {$hour}  {$m['home']} – {$m['away']}".(! $page || $page->auto !== 'competition' ? " ({$m['competition_name']})" : '');
        }
        $more = count($matches) > 12 ? "\n… et ".(count($matches) - 12).' autres matchs.' : '';

        return $title."\n".implode("\n", $lines).$more."\n\nTes pronostics en commentaire 👇 (heure de Conakry)";
    }

    public static function digestText(array $results): string
    {
        $lines = [];
        foreach (array_slice($results, 0, 15) as $m) {
            $lines[] = "• {$m['home']} {$m['hs']} – {$m['as']} {$m['away']} ({$m['competition_name']})";
        }
        $more = count($results) > 15 ? "\n… et ".(count($results) - 15).' autres résultats sur la page Matchs.' : '';

        return "🌍 Les résultats d’hier\n".implode("\n", $lines).$more."\n\nQuel match t’a le plus marqué ?";
    }

    public static function tableText(array $rows, object $page): string
    {
        $lines = [];
        foreach (array_slice($rows, 0, 5) as $i => $r) {
            $lines[] = ($i + 1).". {$r['team']} – {$r['pts']} pts ({$r['p']} matchs)";
        }

        return '📊 Classement · '.$page->competition." (le top 5)\n".implode("\n", $lines)."\n\nQui sera champion ? 👇";
    }
}
