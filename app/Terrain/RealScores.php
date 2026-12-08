<?php

namespace App\Terrain;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * VRAIS RÉSULTATS EN DIRECT – API-Football (https://www.api-football.com).
 *
 * Compétitions suivies (.env) :
 *   API_FOOTBALL_LEAGUES=2,39,140,135,78,61,12   (identifiants API-Football, voir COMPETITIONS)
 *   API_FOOTBALL_COUNTRY=Guinea                    (ajoute le championnat national de ce pays)
 *
 * Pour économiser le quota, chaque réponse est mise en cache :
 *   - matchs du jour : un seul appel pour toutes les compétitions (API_FOOTBALL_IDLE_TTL) ;
 *   - direct : un seul appel pour toutes les compétitions (API_FOOTBALL_LIVE_TTL), seulement s'il y a un match en cours ;
 *   - résultats, calendrier et classement d'une compétition : quelques heures.
 * Si le fournisseur ne répond pas, la dernière réponse valide est réutilisée.
 */
class RealScores
{
    /** Noms français des compétitions les plus suivies (identifiants API-Football). */
    public const COMPETITIONS = [
        2 => 'Ligue des champions', 3 => 'Ligue Europa', 39 => 'Premier League', 140 => 'Liga',
        135 => 'Serie A', 78 => 'Bundesliga', 61 => 'Ligue 1 (France)', 12 => 'Ligue des champions CAF',
        20 => 'Coupe de la Confédération CAF', 6 => 'Coupe d\'Afrique des nations', 1 => 'Coupe du monde',
    ];

    /**
     * Classement final réel de la Ligue 1 Pro de Guinée, saison 2025-26 (26 journées),
     * affiché tant qu'aucune clé n'est configurée. Source : matchendirect.fr, consulté le 20 octobre 2026.
     */
    public const LAST_SEASON = [
        ['Horoya AC', 26, 17, 5, 4, 42, 19], ['Hafia FC', 26, 15, 7, 4, 34, 16], ['CI Kamsar', 26, 15, 3, 8, 37, 21],
        ['AS Kaloum', 26, 12, 9, 5, 32, 18], ['Milo FC', 26, 11, 10, 5, 33, 18], ['Wakriya AC', 26, 8, 9, 9, 22, 26],
        ['ASFAG', 26, 9, 5, 12, 31, 35], ['Sangarédi', 26, 7, 8, 11, 22, 28], ['Ashanti Golden Boys', 26, 7, 8, 11, 23, 32],
        ['RCC Kamsar', 26, 7, 7, 12, 25, 31], ['Karfamoriah', 26, 7, 7, 12, 24, 33], ['Guinée Foot', 26, 7, 7, 12, 30, 42],
        ['Renaissance', 26, 6, 8, 12, 20, 35], ['Loubha Télimélé', 26, 4, 7, 15, 14, 35],
    ];

    public const LAST_SEASON_SOURCE = 'https://www.matchendirect.fr/classement-foot/guinee/classement-ligue-1.html';

    private const BASE = 'https://v3.football.api-sports.io';

    private const LIVE = ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE', 'INT', 'SUSP'];

    private const DONE = ['FT', 'AET', 'PEN', 'AWD', 'WO', 'CANC', 'ABD'];

    private const OFF = ['PST' => 'Reporté', 'CANC' => 'Annulé', 'ABD' => 'Arrêté', 'TBD' => 'Horaire à confirmer', 'SUSP' => 'Suspendu', 'INT' => 'Interrompu'];

    public function enabled(): bool
    {
        return (string) config('terrain.api_football.key') !== '';
    }

    private function tz(): string
    {
        return (string) config('terrain.timezone', 'Africa/Conakry');
    }

    // ------------------------------------------------------------------ appels et cache

    private function call(string $path, array $query): array
    {
        $r = Http::withHeaders(['x-apisports-key' => (string) config('terrain.api_football.key')])
            ->acceptJson()->connectTimeout(4)->timeout(8)->get(self::BASE.$path, $query);
        if (! $r->successful()) {
            throw new RuntimeException("HTTP {$r->status()}");
        }
        $errors = $r->json('errors');
        if (! empty($errors)) {
            throw new RuntimeException(is_array($errors) ? implode(' ', array_map('strval', $errors)) : (string) $errors);
        }

        return $r->json('response') ?? [];
    }

    private function cached(string $key, int $ttl, callable $fetch): array
    {
        $fresh = Cache::get("terrain.real.{$key}");
        if ($fresh !== null) {
            return $fresh;
        }
        // Service injoignable il y a moins de 2 minutes (pas d'Internet, coupure DNS) : on n'attend pas encore,
        // la page s'affiche tout de suite avec les derniers scores connus.
        if (Cache::has('terrain.real.down')) {
            return Cache::get("terrain.real.last.{$key}", []);
        }
        try {
            $value = $fetch();
            Cache::put("terrain.real.{$key}", $value, $ttl);
            Cache::forever("terrain.real.last.{$key}", $value);
            Cache::forget('terrain.real.error');

            return $value;
        } catch (Throwable $e) {
            Log::warning('API-Football indisponible', ['key' => $key, 'error' => $e->getMessage()]);
            Cache::put('terrain.real.error', $e->getMessage(), 600);
            if ($e instanceof \Illuminate\Http\Client\ConnectionException || str_contains($e->getMessage(), 'cURL error')) {
                Cache::put('terrain.real.down', 1, 120);
            }
            $last = Cache::get("terrain.real.last.{$key}", []);
            Cache::put("terrain.real.{$key}", $last, 60); // nouvel essai dans une minute

            return $last;
        }
    }

    /** Dernier message d'erreur du fournisseur (quota dépassé, saison non incluse dans l'offre…). */
    public function lastError(): ?string
    {
        return Cache::get('terrain.real.error');
    }

    private function liveTtl(): int
    {
        return max(15, (int) config('terrain.api_football.live_ttl', 60));
    }

    private function idleTtl(): int
    {
        return max(60, (int) config('terrain.api_football.idle_ttl', 900));
    }

    // ------------------------------------------------------------------ compétitions

    /** @return array<int, array{id: int, name: string, season: int, logo: string, country: string, flag: string}> */
    public function competitions(): array
    {
        if (! $this->enabled()) {
            return [];
        }
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) config('terrain.api_football.leagues', '')))));
        $countries = self::nationalCountries();
        $key = 'comps3.'.md5(implode(',', $ids).'|'.implode(',', $countries));

        // Un seul appel pour toutes les compétitions (l'offre gratuite limite aussi le nombre d'appels par minute).
        $list = $this->cached($key, 86400, function () use ($ids, $countries) {
            $all = $this->call('/leagues', ['current' => 'true']);
            $out = [];
            // Pays demandé => son championnat de 1re division (le nom le plus « élite » parmi ses championnats).
            $national = [];
            $best = [];
            foreach ($all as $row) {
                if (($row['league']['type'] ?? '') !== 'League') {
                    continue;
                }
                foreach ($countries as $want) {
                    if (self::sameCountry($want, (string) ($row['country']['name'] ?? ''), (string) ($row['country']['code'] ?? ''))) {
                        $score = self::topDivisionScore((string) ($row['league']['name'] ?? ''));
                        if (! isset($best[$want]) || $score > $best[$want]) {
                            $best[$want] = $score;
                            $national[$want] = (int) $row['league']['id'];
                        }
                        break;
                    }
                }
            }
            $nationalIds = array_flip($national);
            foreach ($all as $row) {
                $id = (int) ($row['league']['id'] ?? 0);
                $isNational = isset($nationalIds[$id]);
                if (! in_array($id, $ids, true) && ! $isNational) {
                    continue;
                }
                $current = collect($row['seasons'] ?? [])->firstWhere('current', true) ?? collect($row['seasons'] ?? [])->last();
                $cov = $current['coverage']['fixtures'] ?? [];
                $out[$id] = [
                    'id' => $id,
                    'name' => self::COMPETITIONS[$id] ?? (string) $row['league']['name'],
                    'season' => (int) ($current['year'] ?? date('Y')),
                    'logo' => (string) ($row['league']['logo'] ?? ''),
                    'country' => (string) ($row['country']['name'] ?? ''),
                    'country_code' => strtoupper((string) ($row['country']['code'] ?? '')),
                    'flag' => (string) ($row['country']['flag'] ?? ''),
                    'national' => $isNational,
                    'coverage' => [
                        'events' => (bool) ($cov['events'] ?? false),
                        'lineups' => (bool) ($cov['lineups'] ?? false),
                        'statistics' => (bool) ($cov['statistics_fixtures'] ?? false),
                    ],
                ];
            }
            // Ordre : championnats nationaux (ordre de API_FOOTBALL_COUNTRY), puis l'ordre de API_FOOTBALL_LEAGUES
            $sorted = [];
            foreach ($national as $id) {
                if (isset($out[$id])) {
                    $sorted[$id] = $out[$id];
                }
            }
            foreach ($ids as $id) {
                if (isset($out[$id])) {
                    $sorted[$id] = $out[$id];
                }
            }

            return $sorted;
        });

        // Nom lisible des championnats nationaux (ex. « Ligue 1 Pro (Guinée) », « Ligue 1 (Sénégal) »)
        foreach ($list as $id => $c) {
            if (! isset(self::COMPETITIONS[$id]) && ! empty($c['national'])) {
                $list[$id]['name'] = self::nationalName($c);
            }
        }
        if ($s = (int) config('terrain.api_football.season')) {
            foreach ($list as $id => $c) {
                $list[$id]['season'] = $s;
            }
        }

        return $list;
    }

    /** Pays dont on suit le championnat national (API_FOOTBALL_COUNTRY : noms anglais ou codes, séparés par des virgules). */
    public static function nationalCountries(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('terrain.api_football.country', '')))));
    }

    /** Nom français d'un pays à partir de son code (GN, SN…) ou de son nom anglais chez API-Football. */
    public static function frenchCountry(string $code, string $english = ''): string
    {
        return Region::byIso($code) ?? (self::ENGLISH[$english] ?? $english);
    }

    /** Quelques noms de pays chez API-Football → français. */
    public const ENGLISH = [
        'Guinea' => 'Guinée', 'Senegal' => 'Sénégal', 'Ivory-Coast' => "Côte d'Ivoire", 'Ivory Coast' => "Côte d'Ivoire", 'Mali' => 'Mali',
        'Burkina-Faso' => 'Burkina Faso', 'Burkina Faso' => 'Burkina Faso', 'Benin' => 'Bénin', 'Togo' => 'Togo', 'Ghana' => 'Ghana',
        'Nigeria' => 'Nigeria', 'Niger' => 'Niger', 'Cameroon' => 'Cameroun', 'Morocco' => 'Maroc', 'Algeria' => 'Algérie',
        'Tunisia' => 'Tunisie', 'Egypt' => 'Égypte', 'South-Africa' => 'Afrique du Sud', 'South Africa' => 'Afrique du Sud',
        'Congo-DR' => 'RDC', 'Congo DR' => 'RDC', 'Gambia' => 'Gambie', 'Sierra-Leone' => 'Sierra Leone', 'Liberia' => 'Libéria',
        'Mauritania' => 'Mauritanie', 'Cape-Verde' => 'Cap-Vert', 'Cape Verde Islands' => 'Cap-Vert', 'Guinea-Bissau' => 'Guinée-Bissau',
        'France' => 'France', 'Belgium' => 'Belgique', 'Portugal' => 'Portugal', 'Spain' => 'Espagne', 'England' => 'Angleterre',
        'Italy' => 'Italie', 'Germany' => 'Allemagne', 'Turkey' => 'Turquie', 'Saudi-Arabia' => 'Arabie saoudite', 'Netherlands' => 'Pays-Bas',
    ];

    private static function nationalName(array $c): string
    {
        if (($c['country_code'] ?? '') === 'GN' || $c['country'] === 'Guinea') {
            return 'Ligue 1 Pro (Guinée)';
        }

        return trim(preg_replace('/\s+/', ' ', (string) ($c['raw_name'] ?? $c['name']))).' ('.self::frenchCountry((string) ($c['country_code'] ?? ''), $c['country']).')';
    }

    /** Plus le nom ressemble à une 1re division, plus le score est haut (Ghana : Premier League plutôt que Division One). */
    private static function topDivisionScore(string $name): int
    {
        $n = strtolower($name);
        $score = 0;
        foreach (['premier' => 3, 'ligue 1' => 3, 'pro league' => 3, 'professional' => 2, 'elite' => 2, 'super' => 2, 'primera' => 2, 'npfl' => 3, 'botola' => 3, 'mtn' => 1] as $k => $v) {
            if (str_contains($n, $k)) {
                $score += $v;
            }
        }
        foreach (['division one', 'division 1', 'ligue 2', 'second', '2', 'reserve', 'women', 'féminine', 'u2', 'u1', 'youth', 'cup'] as $k) {
            if (str_contains($n, $k)) {
                $score -= 3;
            }
        }

        return $score;
    }

    private static function sameCountry(string $want, string $name, string $code): bool
    {
        $norm = fn ($v) => strtolower(preg_replace('/[^a-z]/i', '', $v));

        return strcasecmp($want, $code) === 0 || $norm($want) === $norm($name);
    }

    /** Nom affiché d'une compétition (le même partout : pages, matchs, robot). */
    private function competitionName(int $leagueId, array $f): string
    {
        static $names = null;
        if ($names === null) {
            $names = [];
            foreach ($this->competitions() as $id => $c) {
                $names[$id] = $c['name'];
            }
        }

        return $names[$leagueId] ?? self::COMPETITIONS[$leagueId]
            ?? ((($f['league']['country'] ?? '') === 'Guinea') ? 'Ligue 1 Pro (Guinée)' : (string) ($f['league']['name'] ?? ''));
    }

    /**
     * Détail complet (buts, passeurs, cartons, compositions) de plusieurs matchs terminés, 20 par appel.
     * Un match terminé ne change plus : il est gardé 30 jours.
     *
     * @param  list<string>  $ids  identifiants « api-123 »
     * @return array<string, array> identifiant => réponse brute d'API-Football
     */
    public function details(array $ids, int $maxCalls = 2): array
    {
        $out = [];
        $missing = [];
        foreach (array_unique($ids) as $id) {
            if (! preg_match('/^api-(\d+)$/', $id, $mm)) {
                continue;
            }
            $hit = Cache::get("terrain.real.detail.{$mm[1]}");
            if ($hit !== null) {
                $out[$id] = $hit;
            } else {
                $missing[] = $mm[1];
            }
        }
        // L'offre gratuite refuse « ids » (plusieurs matchs par appel) : on demande alors match par match,
        // quelques-uns par passage seulement pour ménager le quota (100 appels par jour).
        $single = Cache::has('terrain.real.no_ids');
        $chunks = $single ? array_map(fn ($id) => [$id], array_slice($missing, 0, (int) config('terrain.api_football.details_per_run', 4)))
            : array_slice(array_chunk($missing, 20), 0, $maxCalls);
        foreach ($chunks as $chunk) {
            try {
                $query = count($chunk) === 1 && $single ? ['id' => $chunk[0]] : ['ids' => implode('-', $chunk)];
                foreach ($this->call('/fixtures', $query + ['timezone' => $this->tz()]) as $f) {
                    $fid = (string) ($f['fixture']['id'] ?? '');
                    if ($fid === '') {
                        continue;
                    }
                    if (in_array($f['fixture']['status']['short'] ?? '', self::DONE, true)) {
                        Cache::put("terrain.real.detail.{$fid}", $f, 30 * 86400);
                    }
                    $out['api-'.$fid] = $f;
                }
            } catch (Throwable $e) {
                if (! $single && stripos($e->getMessage(), 'ids') !== false) {
                    Cache::put('terrain.real.no_ids', 1, 86400);

                    return $out + $this->details(array_map(fn ($i) => 'api-'.$i, $missing), $maxCalls);
                }
                Log::warning('API-Football (détail des matchs)', ['error' => $e->getMessage()]);
                Cache::put('terrain.real.error', $e->getMessage(), 600);
                break;
            }
        }

        return $out;
    }

    /** Convertit une réponse brute (détail) au format du site. */
    public function mapRaw(array $f): array
    {
        return $this->map($f);
    }

    /** Équipe nationale d'un pays (nom anglais ou code) : identifiant API-Football, gardé 30 jours. */
    public function nationalTeam(string $country): ?array
    {
        $rows = $this->cached('natteam.'.md5($country), 30 * 86400, fn () => $this->call('/teams', ['search' => self::SEARCH[$country] ?? $country]));
        foreach ($rows as $r) {
            if (! empty($r['team']['national']) && (strcasecmp((string) $r['team']['name'], self::SEARCH[$country] ?? $country) === 0
                || strcasecmp((string) ($r['team']['country'] ?? ''), self::SEARCH[$country] ?? $country) === 0)) {
                return ['id' => (int) $r['team']['id'], 'name' => (string) $r['team']['name'], 'logo' => (string) ($r['team']['logo'] ?? '')];
            }
        }

        return null;
    }

    /** Code pays → nom de l'équipe nationale chez API-Football. */
    public const SEARCH = [
        'GN' => 'Guinea', 'SN' => 'Senegal', 'CI' => 'Ivory Coast', 'ML' => 'Mali', 'BF' => 'Burkina Faso', 'BJ' => 'Benin',
        'TG' => 'Togo', 'GH' => 'Ghana', 'NG' => 'Nigeria', 'NE' => 'Niger', 'CM' => 'Cameroon', 'MA' => 'Morocco', 'CD' => 'Congo DR',
        'GM' => 'Gambia', 'SL' => 'Sierra Leone', 'LR' => 'Liberia', 'MR' => 'Mauritania', 'CV' => 'Cape Verde Islands', 'GW' => 'Guinea-Bissau',
        'DZ' => 'Algeria', 'TN' => 'Tunisia', 'EG' => 'Egypt', 'ZA' => 'South Africa',
    ];

    /** Joueurs de l'effectif actuel d'une équipe nationale (gardé 7 jours). @return array<int, string> id => nom */
    public function squad(int $teamId): array
    {
        $rows = $this->cached("squad.{$teamId}", 7 * 86400, fn () => $this->call('/players/squads', ['team' => $teamId]));
        $out = [];
        foreach ($rows[0]['players'] ?? [] as $p) {
            if (! empty($p['id'])) {
                $out[(int) $p['id']] = (string) ($p['name'] ?? '');
            }
        }

        return $out;
    }

    public function competition(int $id): ?array
    {
        return $this->competitions()[$id] ?? null;
    }

    private function leagueIds(): array
    {
        return array_keys($this->competitions());
    }

    // ------------------------------------------------------------------ matchs

    /** Matchs en direct de toutes les compétitions suivies, en un seul appel. */
    public function live(): array
    {
        $ids = $this->leagueIds();
        if (! $ids) {
            return [];
        }
        $rows = $this->cached('live.'.md5(implode('-', $ids)), $this->liveTtl(), fn () => $this->call('/fixtures', ['live' => implode('-', $ids), 'timezone' => $this->tz()]));

        return array_map(fn ($f) => $this->map($f), $rows);
    }

    /** Tous les matchs du jour des compétitions suivies (direct à jour), en direct d'abord. */
    public function today(): array
    {
        $ids = $this->leagueIds();
        if (! $ids) {
            return [];
        }
        $date = now($this->tz())->toDateString();
        $rows = $this->cached("day.{$date}", $this->idleTtl(), fn () => $this->call('/fixtures', ['date' => $date, 'timezone' => $this->tz()]));
        $matches = array_values(array_filter(array_map(fn ($f) => $this->map($f), $rows), fn ($m) => in_array($m['league_id'], $ids, true)));

        // On n'interroge le direct que si un match peut être en cours (économie de quota).
        $now = time();
        $maybeLive = collect($matches)->contains(fn ($m) => $m['status'] === 'live' || ($m['status'] === 'upcoming' && $m['ts'] <= $now + 600 && $m['ts'] >= $now - 3 * 3600));
        if ($maybeLive) {
            $byId = collect($this->live())->keyBy('id');
            $matches = array_map(function ($m) use ($byId, $now) {
                if (isset($byId[$m['id']])) {
                    return $byId[$m['id']];
                }
                // Coup d'envoi passé mais plus dans le direct : match terminé, on attend la mise à jour du jour.
                return $m;
            }, $matches);
            foreach ($byId as $id => $m) {
                if (! collect($matches)->contains('id', $id)) {
                    $matches[] = $m; // match commencé la veille (fuseau horaire)
                }
            }
        }

        usort($matches, fn ($a, $b) => [$a['status'] !== 'live', $a['ts']] <=> [$b['status'] !== 'live', $b['ts']]);
        $this->remember($matches);

        return $matches;
    }

    /**
     * Tous les matchs d'un jour (AAAA-MM-JJ) des compétitions suivies : aujourd'hui avec le direct,
     * les jours passés (résultats, gardés 6 h) et à venir (programme, gardé 30 min).
     */
    public function day(string $date): array
    {
        $today = now($this->tz())->toDateString();
        if ($date === $today) {
            return $this->today();
        }
        $ids = $this->leagueIds();
        if (! $ids) {
            return [];
        }
        $ttl = $date < $today ? 6 * 3600 : 1800;
        $rows = $this->cached("day.{$date}", $ttl, fn () => $this->call('/fixtures', ['date' => $date, 'timezone' => $this->tz()]));
        $matches = array_values(array_filter(array_map(fn ($f) => $this->map($f), $rows), fn ($m) => in_array($m['league_id'], $ids, true)));
        usort($matches, fn ($a, $b) => $a['ts'] <=> $b['ts']);
        $this->remember($matches);

        return $matches;
    }

    /** Une compétition : direct, 10 derniers résultats, 10 prochains matchs, classement. */
    public function league(int $id): ?array
    {
        $comp = $this->competition($id);
        if (! $comp) {
            return null;
        }
        $live = array_values(array_filter($this->live(), fn ($m) => $m['league_id'] === $id));
        $hasLive = count($live) > 0;
        $last = $this->cached("last.{$id}", $hasLive ? 600 : 10800, fn () => $this->call('/fixtures', ['league' => $id, 'last' => 10, 'timezone' => $this->tz()]));
        $next = $this->cached("next.{$id}", 10800, fn () => $this->call('/fixtures', ['league' => $id, 'next' => 10, 'timezone' => $this->tz()]));
        $standings = $this->cached("standings.{$id}.{$comp['season']}", $hasLive ? 600 : 21600, fn () => $this->call('/standings', ['league' => $id, 'season' => $comp['season']]));

        $liveTeams = collect($live)->flatMap(fn ($m) => [$m['home'], $m['away']])->all();
        $groups = [];
        foreach ($standings[0]['league']['standings'] ?? [] as $group) {
            $rows = array_map(fn ($r) => [
                'team' => $r['team']['name'], 'logo' => $r['team']['logo'] ?? '', 'p' => (int) ($r['all']['played'] ?? 0),
                'w' => (int) ($r['all']['win'] ?? 0), 'd' => (int) ($r['all']['draw'] ?? 0), 'l' => (int) ($r['all']['lose'] ?? 0),
                'gf' => (int) ($r['all']['goals']['for'] ?? 0), 'ga' => (int) ($r['all']['goals']['against'] ?? 0),
                'pts' => (int) ($r['points'] ?? 0), 'diff' => (int) ($r['goalsDiff'] ?? 0),
                'form' => (string) ($r['form'] ?? ''), 'live' => in_array($r['team']['name'], $liveTeams, true),
            ], $group);
            $groups[] = ['title' => count($standings[0]['league']['standings']) > 1 ? (string) ($group[0]['group'] ?? '') : '', 'rows' => $rows];
        }

        $results = array_map(fn ($f) => $this->map($f), $last);
        usort($results, fn ($a, $b) => $b['ts'] <=> $a['ts']);
        $upcoming = array_map(fn ($f) => $this->map($f), $next);
        usort($upcoming, fn ($a, $b) => $a['ts'] <=> $b['ts']);

        $this->remember(array_merge($live, $results, $upcoming));

        return ['competition' => $comp, 'live' => $live, 'results' => $results, 'next' => $upcoming, 'standings' => $groups];
    }

    /**
     * Fiche complète d'un match (« api-123456 ») : buts, cartons, statistiques, compositions.
     * Pour économiser le quota, on n'interroge pas le fournisseur pour un match qui commence dans plus d'une heure.
     */
    public function match(string $id): ?array
    {
        if (! $this->enabled() || ! preg_match('/^api-(\d+)$/', $id, $mm)) {
            return null;
        }
        $known = $this->known($id);
        $now = time();
        if ($known && $known['status'] === 'upcoming' && $known['ts'] > $now + 3600) {
            return $this->withNotes($known);
        }

        $key = "fixture.{$mm[1]}";
        $ttl = match ($known['status'] ?? 'live') {
            'finished' => 86400,
            'upcoming' => 600,
            default => max(60, $this->liveTtl()),
        };
        $rows = $this->cached($key, $ttl, fn () => $this->call('/fixtures', ['id' => $mm[1], 'timezone' => $this->tz()]));
        if (! isset($rows[0])) {
            return $known ? $this->withNotes($known + ['provider_error' => $this->lastError()]) : null;
        }
        $m = $this->map($rows[0]);
        if ($m['status'] === 'finished') {
            Cache::put("terrain.real.{$key}", $rows, 86400); // un match terminé ne change plus
        }

        return $this->withNotes($m);
    }

    /** Retrouve un match dans les listes déjà chargées (sans appel supplémentaire si elles sont en cache). */
    private function known(string $id): ?array
    {
        foreach (Cache::get('terrain.real.index', []) as $m) {
            if ($m['id'] === $id) {
                return $m;
            }
        }

        return collect($this->today())->firstWhere('id', $id);
    }

    /** Ajoute la couverture de la compétition et un message clair quand le détail n'est pas disponible. */
    private function withNotes(array $m): array
    {
        $cov = $this->competition($m['league_id'])['coverage'] ?? ['events' => true, 'lineups' => true, 'statistics' => true];
        $m['coverage'] = $cov;
        $empty = ! count($m['events']) && ! count($m['stats']) && ! count($m['lineups'] ?? []);
        $note = null;
        if ($empty) {
            $note = match (true) {
                ! empty($m['provider_error']) => 'Le fournisseur de scores ne répond pas pour le moment ('.$m['provider_error'].'). Réessaie dans quelques minutes.',
                ! $cov['events'] && ! $cov['statistics'] => "Pour cette compétition, le fournisseur publie seulement le score, pas le détail du match.",
                $m['status'] === 'upcoming' => "Le match n'a pas encore commencé. Les compositions sont publiées environ 40 minutes avant le coup d'envoi, puis les buts, cartons et statistiques pendant le match.",
                default => "Le détail de ce match n'est pas encore disponible chez le fournisseur.",
            };
        }
        $m['detail_note'] = $note;

        return $m;
    }

    private function remember(array $matches): void
    {
        $index = collect(Cache::get('terrain.real.index', []))->keyBy('id');
        foreach ($matches as $m) {
            $index[$m['id']] = ['id' => $m['id'], 'status' => $m['status'], 'ts' => $m['ts']] + $m;
        }
        Cache::put('terrain.real.index', $index->sortByDesc('ts')->take(400)->values()->all(), 86400);
    }

    public function firstLive(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        return collect($this->today())->firstWhere('status', 'live');
    }

    /** Classement final réel 2025-26 de la Ligue 1 Pro guinéenne, au format du site. */
    public static function lastSeason(): array
    {
        return Standings::compute(self::LAST_SEASON, [], '');
    }

    // ------------------------------------------------------------------ conversion

    /** Convertit un match API-Football au format du site. */
    private function map(array $f): array
    {
        $short = $f['fixture']['status']['short'] ?? 'NS';
        $date = Carbon::parse($f['fixture']['date'] ?? 'now')->setTimezone($this->tz())->locale('fr');
        $status = in_array($short, self::LIVE, true) ? 'live' : (in_array($short, self::DONE, true) ? 'finished' : 'upcoming');
        $leagueId = (int) ($f['league']['id'] ?? 0);
        $homeId = $f['teams']['home']['id'] ?? null;
        $isToday = $date->isSameDay(now($this->tz()));

        if ($status === 'finished') {
            $label = (isset(self::OFF[$short]) ? self::OFF[$short].' · ' : '').($isToday ? "Aujourd'hui" : ucfirst($date->isoFormat('ddd D MMM')));
        } else {
            $label = (isset(self::OFF[$short]) ? self::OFF[$short].' · ' : '').($isToday ? "Aujourd'hui · ".$date->format('H:i') : ucfirst($date->isoFormat('ddd D MMM · HH:mm')));
        }

        $events = [];
        foreach ($f['events'] ?? [] as $e) {
            $type = match (true) {
                ($e['type'] ?? '') === 'Goal' && ($e['detail'] ?? '') !== 'Missed Penalty' => 'but',
                ($e['type'] ?? '') === 'Card' && str_contains((string) ($e['detail'] ?? ''), 'Yellow') => 'jaune',
                ($e['type'] ?? '') === 'Card' => 'rouge',
                default => null,
            };
            if ($type) {
                $extra = ($e['detail'] ?? '') === 'Penalty' ? ' (pen.)' : (($e['detail'] ?? '') === 'Own Goal' ? ' (csc)' : '');
                $min = (int) ($e['time']['elapsed'] ?? 0);
                $add = (int) ($e['time']['extra'] ?? 0);
                $events[] = ['minute' => $min, 'label' => $add ? "{$min}+{$add}" : (string) $min, 'side' => ($e['team']['id'] ?? null) === $homeId ? 'h' : 'a',
                    'type' => $type, 'player' => (string) ($e['player']['name'] ?? '?').$extra, 'athlete_id' => null];
            }
        }

        $stats = [];
        $want = ['Ball Possession' => 'Possession (%)', 'Total Shots' => 'Tirs', 'Shots on Goal' => 'Tirs cadrés', 'Corner Kicks' => 'Corners', 'Fouls' => 'Fautes', 'Offsides' => 'Hors-jeu'];
        if (count($f['statistics'] ?? []) === 2) {
            foreach ($want as $api => $fr) {
                $v = [];
                foreach ($f['statistics'] as $side) {
                    $raw = collect($side['statistics'] ?? [])->firstWhere('type', $api)['value'] ?? 0;
                    $v[] = (int) rtrim((string) $raw, '%');
                }
                if (array_sum($v) > 0) {
                    $stats[$fr] = $v; // on n'affiche pas une statistique que le fournisseur ne donne pas
                }
            }
        }

        $lineups = [];
        foreach ($f['lineups'] ?? [] as $l) {
            $lineups[] = [
                'team' => (string) ($l['team']['name'] ?? ''), 'formation' => (string) ($l['formation'] ?? ''),
                'coach' => (string) ($l['coach']['name'] ?? ''),
                'players' => array_map(fn ($p) => trim(($p['player']['number'] ?? '').' '.($p['player']['name'] ?? '')), $l['startXI'] ?? []),
            ];
        }

        $compName = $this->competitionName($leagueId, $f);
        $round = (string) ($f['league']['round'] ?? '');
        $round = preg_replace(['/^Regular Season - /', '/^League Stage - /', '/^Group Stage - /'], ['J', 'J', 'J'], $round);

        return [
            'id' => 'api-'.$f['fixture']['id'], 'source' => 'api', 'ts' => $date->getTimestamp(),
            'league_id' => $leagueId, 'league_logo' => (string) ($f['league']['logo'] ?? ''),
            'sport' => 'Football',
            'competition' => $compName.($round !== '' ? ' · '.$round : ''),
            'competition_name' => $compName,
            'home' => (string) $f['teams']['home']['name'], 'away' => (string) $f['teams']['away']['name'],
            'home_logo' => (string) ($f['teams']['home']['logo'] ?? ''), 'away_logo' => (string) ($f['teams']['away']['logo'] ?? ''),
            'hs' => (int) ($f['goals']['home'] ?? 0), 'as' => (int) ($f['goals']['away'] ?? 0),
            'status' => $status, 'minute' => (int) ($f['fixture']['status']['elapsed'] ?? 0) + (int) ($f['fixture']['status']['extra'] ?? 0),
            'period' => $short === 'HT' ? 'Mi-temps' : null,
            'date_label' => $label,
            'venue' => trim(($f['fixture']['venue']['name'] ?? '').(! empty($f['fixture']['venue']['city']) ? ', '.$f['fixture']['venue']['city'] : '')),
            'referee' => (string) ($f['fixture']['referee'] ?? ''),
            'result' => null, 'events' => $events, 'stats' => $stats, 'lineups' => $lineups,
            'ratings' => [], 'candidates' => [], 'votes' => [], 'my_vote' => null,
        ];
    }
}
