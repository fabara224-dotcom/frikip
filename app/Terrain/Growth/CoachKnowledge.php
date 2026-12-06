<?php

namespace App\Terrain\Growth;

use Illuminate\Support\Str;

/**
 * Base de connaissances du Coach IA : la méthode de formation FootProWorld, en modules
 * (resources/coach/*.md : méthode, tests, technique, physique, postes, tactique, mental,
 * nutrition, jeunes, programmes, recrutement).
 *
 * À chaque message, on ne donne à l'IA que les modules utiles (la méthode est toujours incluse) :
 * réponses plus précises et coût maîtrisé.
 *
 * En-tête d'un module :
 *   ---
 *   titre: …
 *   mots: mot, autre mot, …      (mots qui déclenchent le module)
 *   toujours: oui                (module toujours inclus)
 *   poste: gardien               (inclus si c'est le poste du joueur)
 *   age_max: 17                  (inclus si le joueur a cet âge ou moins)
 *   ---
 */
class CoachKnowledge
{
    /** Nombre maximum de modules choisis en plus de ceux toujours inclus. */
    public const MAX_EXTRA = 3;

    /** @var array<string, array{titre: string, mots: array<int, string>, toujours: bool, poste: ?string, age_max: ?int, texte: string}>|null */
    private static ?array $modules = null;

    /** @return array<string, array{titre: string, mots: array<int, string>, toujours: bool, poste: ?string, age_max: ?int, texte: string}> */
    public static function modules(): array
    {
        if (self::$modules !== null) {
            return self::$modules;
        }
        $out = [];
        foreach (glob(resource_path('coach/*.md')) ?: [] as $file) {
            $raw = (string) file_get_contents($file);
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
            $out[basename($file, '.md')] = [
                'titre' => $meta['titre'] ?? basename($file, '.md'),
                'mots' => array_values(array_filter(array_map(fn ($w) => self::norm(trim($w)), explode(',', $meta['mots'] ?? '')))),
                'toujours' => ($meta['toujours'] ?? '') === 'oui',
                'poste' => isset($meta['poste']) ? self::norm($meta['poste']) : null,
                'age_max' => isset($meta['age_max']) ? (int) $meta['age_max'] : null,
                'texte' => trim($raw),
            ];
        }
        ksort($out);

        return self::$modules = $out;
    }

    /** Modules toujours inclus (méthode) : partie stable des consignes, mise en cache chez le fournisseur. */
    public static function core(): string
    {
        return collect(self::modules())->where('toujours', true)->pluck('texte')->implode("\n\n");
    }

    /**
     * Modules utiles pour ce message.
     *
     * @param  string  $text  le message du joueur et les derniers échanges
     * @param  array{poste?: ?string, age?: ?int}  $player
     * @return array<int, string> noms des modules choisis
     */
    public static function pick(string $text, array $player = []): array
    {
        $hay = ' '.self::norm($text).' ';
        $poste = self::norm((string) ($player['poste'] ?? ''));
        $age = isset($player['age']) && is_numeric($player['age']) ? (int) $player['age'] : null;
        $scores = [];
        foreach (self::modules() as $name => $mod) {
            if ($mod['toujours']) {
                continue;
            }
            $score = 0;
            foreach ($mod['mots'] as $w) {
                if ($w !== '' && preg_match('/(?<![a-z0-9])'.preg_quote($w, '/').'(?![a-z0-9])/u', $hay)) {
                    $score += str_contains($w, ' ') ? 3 : 2;   // une expression précise compte plus qu'un mot seul
                }
            }
            if ($mod['poste'] && $poste !== '' && str_contains($poste, $mod['poste'])) {
                $score += 4;
            }
            if ($mod['age_max'] !== null && $age !== null && $age <= $mod['age_max']) {
                $score += 5;   // sécurité : un mineur reçoit toujours les règles « jeunes »
            }
            if ($score > 0) {
                $scores[$name] = $score;
            }
        }
        arsort($scores);
        $picked = array_slice(array_keys($scores), 0, self::MAX_EXTRA);
        // Poste du joueur (gardien) : toujours utile pour un gardien
        foreach (self::modules() as $name => $mod) {
            if ($mod['poste'] && $poste !== '' && str_contains($poste, $mod['poste']) && ! in_array($name, $picked, true)) {
                $picked[] = $name;
            }
            if ($mod['age_max'] !== null && $age !== null && $age <= $mod['age_max'] && ! in_array($name, $picked, true)) {
                $picked[] = $name;
            }
        }
        // Rien de précis : les programmes types aident à démarrer
        if (! $picked && isset(self::modules()['10-programmes'])) {
            $picked[] = '10-programmes';
        }
        sort($picked);

        return $picked;
    }

    /** Texte des modules choisis, prêt à joindre aux consignes. */
    public static function render(array $names): string
    {
        $mods = self::modules();

        return collect($names)->filter(fn ($n) => isset($mods[$n]))->map(fn ($n) => $mods[$n]['texte'])->implode("\n\n");
    }

    /** Sommaire de toute la base (pour que le coach sache ce qu'il peut approfondir). */
    public static function summary(): string
    {
        return collect(self::modules())->map(fn ($m) => '- '.$m['titre'])->implode("\n");
    }

    private static function norm(string $s): string
    {
        return Str::lower(Str::ascii($s));
    }
}
