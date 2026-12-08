<?php

namespace App\Terrain\Growth;

use App\Terrain\RealScores;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Internationaux à l'étranger : pour chaque sélection suivie (API_FOOTBALL_NATIONS), on relève ce que font
 * ses joueurs dans les championnats suivis par le site (titulaire, entré en jeu, buts, passes, cartons).
 *
 * Évaluation de forme (30 derniers jours), volontairement simple et publique :
 *   titulaire 3 pts · entré en jeu 1 pt · but 5 pts · passe décisive 3 pts · carton jaune -1 · carton rouge -4
 * Limite affichée : seuls les matchs des championnats suivis par FootProWorld sont comptés.
 */
class Abroad
{
    public const POINTS = ['started' => 3, 'came_on' => 1, 'goals' => 5, 'assists' => 3, 'yellow' => -1, 'red' => -4];

    /** @return list<string> codes pays suivis */
    public static function nations(): array
    {
        return array_values(array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', (string) config('terrain.api_football.nations', 'GN')))));
    }

    /**
     * Relève les statistiques des internationaux dans les matchs terminés dont on a le détail.
     *
     * @param  array<string, array>  $raw  identifiant « api-123 » => réponse brute d'API-Football
     * @param  list<array>  $finished  matchs terminés au format du site
     * @return int lignes enregistrées
     */
    public static function record(RealScores $scores, array $raw, array $finished): int
    {
        if (! $raw) {
            return 0;
        }
        // Effectifs des sélections : 1 appel par pays et par semaine (+ 1 par mois pour trouver l'équipe).
        $squads = [];
        foreach (self::nations() as $code) {
            $team = $scores->nationalTeam(RealScores::SEARCH[$code] ?? $code);
            if ($team) {
                foreach ($scores->squad($team['id']) as $id => $name) {
                    $squads[$id] = [$code, $name, $team['name']];
                }
            }
        }
        if (! $squads) {
            return 0;
        }
        $comps = $scores->competitions();
        $byId = collect($finished)->keyBy('id');
        $n = 0;
        foreach ($raw as $mid => $f) {
            $m = $byId[$mid] ?? null;
            if (! $m) {
                continue;
            }
            $comp = $comps[(int) ($f['league']['id'] ?? 0)] ?? null;
            $rows = [];
            $touch = function (int $pid, ?string $team) use (&$rows, $squads, $m, $comp) {
                if (! isset($squads[$pid])) {
                    return null;
                }
                [$code, $name, $national] = $squads[$pid];
                // Pas « à l'étranger » : un match de la sélection, ou le championnat national du pays du joueur.
                if (($team !== null && strcasecmp($team, $national) === 0) || (! empty($comp['national']) && ($comp['country_code'] ?? '') === $code)) {
                    return null;
                }
                $rows[$pid] ??= ['nation' => $code, 'player_id' => $pid, 'player_name' => $name, 'team' => $team,
                    'competition' => $m['competition_name'], 'started' => false, 'came_on' => false,
                    'goals' => 0, 'assists' => 0, 'yellow' => 0, 'red' => 0];
                if ($team && ! $rows[$pid]['team']) {
                    $rows[$pid]['team'] = $team;
                }

                return $pid;
            };
            foreach ($f['lineups'] ?? [] as $l) {
                foreach ($l['startXI'] ?? [] as $p) {
                    if (($pid = $touch((int) ($p['player']['id'] ?? 0), (string) ($l['team']['name'] ?? ''))) !== null) {
                        $rows[$pid]['started'] = true;
                    }
                }
            }
            foreach ($f['events'] ?? [] as $e) {
                $team = (string) ($e['team']['name'] ?? '');
                $type = (string) ($e['type'] ?? '');
                $detail = (string) ($e['detail'] ?? '');
                $player = (int) ($e['player']['id'] ?? 0);
                $assist = (int) ($e['assist']['id'] ?? 0);
                if ($type === 'Goal' && $detail !== 'Missed Penalty' && $detail !== 'Own Goal') {
                    if (($pid = $touch($player, $team)) !== null) {
                        $rows[$pid]['goals']++;
                    }
                    if ($assist && ($pid = $touch($assist, $team)) !== null) {
                        $rows[$pid]['assists']++;
                    }
                } elseif ($type === 'Card') {
                    if (($pid = $touch($player, $team)) !== null) {
                        $rows[$pid][str_contains($detail, 'Yellow') ? 'yellow' : 'red']++;
                    }
                } elseif ($type === 'subst') {
                    // API-Football : « player » sort, « assist » entre (on accepte les deux sens pour les titulaires connus).
                    foreach ([$assist, $player] as $cand) {
                        if ($cand && ($pid = $touch($cand, $team)) !== null && ! $rows[$pid]['started']) {
                            $rows[$pid]['came_on'] = true;
                        }
                    }
                }
            }
            $date = Carbon::createFromTimestamp($m['ts'], (string) config('terrain.timezone', 'Africa/Conakry'))->toDateString();
            foreach ($rows as $r) {
                if (! $r['started'] && ! $r['came_on'] && ! $r['goals'] && ! $r['assists'] && ! $r['yellow'] && ! $r['red']) {
                    continue;
                }
                $n += DB::table('fpw_abroad_stats')->insertOrIgnore($r + ['fixture_id' => substr($mid, 4), 'played_on' => $date,
                    'started' => $r['started'] ? 1 : 0, 'came_on' => $r['came_on'] ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return $n;
    }

    /** Classement de forme d'une sélection sur une période. */
    public static function ranking(string $code, int $days = 30): \Illuminate\Support\Collection
    {
        $p = self::POINTS;
        $since = now()->subDays($days)->toDateString();

        return DB::table('fpw_abroad_stats')->where('nation', $code)->where('played_on', '>=', $since)
            ->selectRaw('player_id, max(player_name) as name, max(team) as team, count(*) as matches,
                sum(case when started then 1 else 0 end) as starts, sum(case when came_on then 1 else 0 end) as subs,
                sum(goals) as goals, sum(assists) as assists, sum(yellow) as yellow, sum(red) as red, max(played_on) as last')
            ->groupBy('player_id')->get()
            ->map(function ($r) use ($p) {
                $r->points = $r->starts * $p['started'] + $r->subs * $p['came_on'] + $r->goals * $p['goals']
                    + $r->assists * $p['assists'] + $r->yellow * $p['yellow'] + $r->red * $p['red'];

                return $r;
            })->sortByDesc('points')->values();
    }

    /** Texte du lundi : la semaine des internationaux d'un pays (null s'il n'y a rien à dire). */
    public static function weeklyText(string $code, Carbon $now): ?string
    {
        $rows = self::ranking($code, 7)->filter(fn ($r) => $r->goals || $r->assists || $r->starts || $r->subs)->take(8);
        if ($rows->isEmpty()) {
            return null;
        }
        $fr = RealScores::frenchCountry($code, RealScores::SEARCH[$code] ?? $code);
        $lines = $rows->map(function ($r) {
            $bits = [];
            if ($r->goals) {
                $bits[] = $r->goals.' but'.($r->goals > 1 ? 's' : '');
            }
            if ($r->assists) {
                $bits[] = $r->assists.' passe'.($r->assists > 1 ? 's' : '').' déc.';
            }
            if ($r->starts) {
                $bits[] = $r->starts.' titularisation'.($r->starts > 1 ? 's' : '');
            }
            if ($r->subs) {
                $bits[] = 'entré en jeu'.($r->subs > 1 ? ' '.$r->subs.' fois' : '');
            }

            return '• '.$r->name.($r->team ? " ({$r->team})" : '').' : '.implode(', ', $bits);
        })->implode("\n");

        return "🌍 Les internationaux ({$fr}) à l’étranger cette semaine\n{$lines}\n\nClassement complet : footproworld.com/internationaux?pays={$code}\nQui a été le meilleur ? 👇";
    }
}
