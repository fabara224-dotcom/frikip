<?php

namespace App\Terrain\Growth;

/**
 * Grilles d'évaluation FootProWorld (joueur, club, académie) et règles de calcul.
 *
 * Principe anti-triche : la note d'un critère est PLAFONNÉE par son niveau de preuve, calculé par le code :
 *   déclaré (seulement affirmé) ≤ 50 · justifié (photo / document / vidéo fournis) ≤ 80 · vérifié (données du site) ≤ 100.
 * Les valeurs impossibles ou incohérentes sont signalées et retirent des points. L'IA peut seulement BAISSER une note.
 */
class EvaluationGrid
{
    public const CAPS = ['declare' => 50, 'justifie' => 80, 'verifie' => 100, 'sur_place' => 100];

    public const PROOF_LABELS = ['declare' => 'Déclaré', 'justifie' => 'Justifié', 'verifie' => 'Vérifié', 'sur_place' => 'Évalué sur place'];

    /** Poids de chaque niveau de preuve dans l'indice de confiance. */
    public const CONFIDENCE = ['declare' => 30, 'justifie' => 65, 'verifie' => 85, 'sur_place' => 100];

    /** Critères mesurés par un évaluateur agréé lors d'une évaluation sur place. */
    public const ON_SITE = ['joueur' => ['physique', 'technique', 'jeu'], 'club' => ['encadrement', 'programme', 'infrastructures', 'securite', 'scolarite', 'gouvernance'], 'academie' => ['encadrement', 'programme', 'infrastructures', 'securite', 'scolarite', 'gouvernance']];

    public const TYPES = ['joueur' => 'Joueur', 'club' => 'Club', 'academie' => 'Académie'];

    /** Validité d'une évaluation, en jours. */
    public const VALIDITY = ['joueur' => 183, 'club' => 365, 'academie' => 365];

    /** Délai minimum entre deux évaluations d'un même profil (empêche de recommencer jusqu'à la bonne note). */
    public const COOLDOWN_DAYS = 30;

    public const FLAG_PENALTY = 12;

    /**
     * Critères : clé => [libellé, poids, description, questions].
     * Question : clé => [libellé, type (number|select|bool|text), options/min-max, aide].
     *
     * @return array<string, array{label: string, weight: int, about: string, questions: array<string, array>}>
     */
    public static function criteria(string $type): array
    {
        return $type === 'joueur' ? self::player() : self::structure($type);
    }

    private static function player(): array
    {
        return [
            'physique' => ['label' => 'Physique', 'weight' => 25, 'about' => 'Vitesse, agilité, endurance et détente, mesurées par les tests FootProWorld.',
                'questions' => [
                    'sprint30' => ['Sprint 30 m (secondes, départ arrêté)', 'number', [3, 9, 0.01], 'Meilleur de 2 essais, chronométré par une autre personne.'],
                    'navette' => ['Navette 5-10-5 (secondes)', 'number', [3, 10, 0.01], ''],
                    'cooper' => ['Course de 12 minutes (mètres)', 'number', [800, 4500, 10], ''],
                    'detente' => ['Détente verticale (cm)', 'number', [5, 100, 1], 'Différence entre la marque bras tendu et la marque en sautant.'],
                ]],
            'technique' => ['label' => 'Technique', 'weight' => 25, 'about' => 'Toucher de balle des deux pieds, passe et frappe.',
                'questions' => [
                    'jongles_fort' => ['Jonglages pied fort (meilleur essai)', 'number', [0, 10000, 1], ''],
                    'jongles_faible' => ['Jonglages pied faible (meilleur essai)', 'number', [0, 10000, 1], ''],
                    'passes30' => ['Passes contre un mur en 30 s, à 5 m', 'number', [0, 60, 1], 'Deux touches : contrôle + passe.'],
                    'frappes' => ['Frappes cadrées sur 10, à 16 m', 'number', [0, 10, 1], ''],
                ]],
            'jeu' => ['label' => 'Niveau de jeu', 'weight' => 20, 'about' => 'Niveau de compétition, temps de jeu et efficacité sur la saison.',
                'questions' => [
                    'niveau' => ['Niveau de compétition actuel', 'select', ['quartier' => 'Quartier / tournois', 'scolaire' => 'Championnat scolaire', 'amateur' => 'Club amateur', 'regional' => 'Ligue régionale', 'd2' => 'Deuxième division', 'd1' => 'Première division', 'selection_jeunes' => 'Sélection nationale jeunes', 'selection_a' => 'Sélection nationale A'], ''],
                    'matchs' => ['Matchs officiels joués cette saison', 'number', [0, 80, 1], ''],
                    'titulaire' => ['Pourcentage de matchs commencés titulaire', 'number', [0, 100, 1], ''],
                    'buts' => ['Buts cette saison', 'number', [0, 150, 1], ''],
                    'passes_d' => ['Passes décisives cette saison', 'number', [0, 150, 1], ''],
                ]],
            'formation' => ['label' => 'Formation et attitude', 'weight' => 10, 'about' => 'Formations certifiantes réussies et engagement dans sa progression.',
                'questions' => [
                    'formations_ext' => ['Autres formations ou stages suivis (centre, académie, détection)', 'text', [0, 300], 'Facultatif.'],
                ]],
            'videos' => ['label' => 'Vidéos de jeu', 'weight' => 20, 'about' => 'Vidéos publiées sur FootProWorld qui permettent aux recruteurs de vérifier le niveau.',
                'questions' => []],
        ];
    }

    private static function structure(string $type): array
    {
        $academy = $type === 'academie';

        return [
            'encadrement' => ['label' => 'Encadrement', 'weight' => 25, 'about' => 'Nombre et qualification des éducateurs, taux d’encadrement.',
                'questions' => [
                    'joueurs' => ['Nombre total de joueurs licenciés ou inscrits', 'number', [1, 2000, 1], ''],
                    'educateurs' => ['Nombre d’éducateurs / entraîneurs', 'number', [0, 200, 1], ''],
                    'diplomes' => ['Dont éducateurs diplômés (fédération / CAF)', 'number', [0, 200, 1], ''],
                    'certificats' => ['Codes de certificats FootProWorld de vos éducateurs (un par ligne)', 'text', [0, 600], 'Les codes FPW-… sont vérifiés automatiquement.'],
                ]],
            'programme' => ['label' => 'Programme de formation', 'weight' => 20, 'about' => 'Organisation des catégories, volume et contenu des entraînements, suivi des joueurs.',
                'questions' => [
                    'categories' => ['Nombre de catégories d’âge encadrées', 'number', [1, 15, 1], ''],
                    'seances' => ['Séances d’entraînement par semaine et par catégorie', 'number', [0, 14, 1], ''],
                    'plan_ecrit' => ['Avez-vous un plan de formation écrit ?', 'bool', [], 'Ajoutez-en une photo dans les preuves.'],
                    'tests' => ['Évaluez-vous les joueurs régulièrement (tests, bilans) ?', 'bool', [], ''],
                ]],
            'infrastructures' => ['label' => 'Infrastructures et matériel', 'weight' => 15, 'about' => 'Terrain, matériel d’entraînement, vestiaires.',
                'questions' => [
                    'terrain' => ['Terrain principal', 'select', ['aucun' => 'Pas de terrain fixe', 'terre' => 'Terre / latérite', 'herbe' => 'Herbe naturelle', 'synthetique' => 'Synthétique'], ''],
                    'ballons' => ['Nombre de ballons en bon état', 'number', [0, 1000, 1], ''],
                    'buts_reglementaires' => ['Buts fixés ou lestés en sécurité ?', 'bool', [], ''],
                    'vestiaires' => ['Vestiaires ou espace pour se changer ?', 'bool', [], ''],
                ]],
            'securite' => ['label' => 'Santé, sécurité et protection', 'weight' => 15, 'about' => 'Premiers secours, eau, protection de l’enfance, autorisations.',
                'questions' => [
                    'trousse' => ['Trousse de premiers secours à chaque séance ?', 'bool', [], ''],
                    'eau' => ['Eau disponible pour tous les joueurs ?', 'bool', [], ''],
                    'referent' => ['Une personne référente pour la protection des enfants ?', 'bool', [], ''],
                    'autorisations' => ['Autorisations parentales signées pour les mineurs ?', 'bool', [], ''],
                    'assurance' => ['Assurance des joueurs ?', 'bool', [], ''],
                ]],
            'scolarite' => ['label' => 'Scolarité et suivi', 'weight' => $academy ? 15 : 5, 'about' => 'Suivi scolaire et accompagnement des jeunes hors du terrain.',
                'questions' => [
                    'suivi_scolaire' => ['Suivez-vous les résultats scolaires des joueurs ?', 'bool', [], ''],
                    'partenariat_ecole' => ['Partenariat avec une école ou soutien scolaire ?', 'bool', [], ''],
                ]],
            'gouvernance' => ['label' => 'Gouvernance et transparence', 'weight' => $academy ? 10 : 15, 'about' => 'Existence légale, affiliation, frais clairs.',
                'questions' => [
                    'agrement' => ['Numéro d’agrément, de licence ou d’affiliation', 'text', [0, 80], ''],
                    'affilie' => ['Affilié à la fédération ou à une ligue ?', 'bool', [], ''],
                    'frais_clairs' => ['Les frais demandés aux familles sont-ils écrits et connus ?', 'bool', [], ''],
                ]],
            'resultats' => ['label' => 'Joueurs formés', 'weight' => 10, 'about' => 'Joueurs présents sur FootProWorld et parcours des anciens.',
                'questions' => [
                    'anciens_pro' => ['Anciens joueurs devenus professionnels ou sélectionnés (nombre)', 'number', [0, 500, 1], 'Citez-les dans les preuves si possible.'],
                ]],
        ];
    }

    // ---------- calcul des notes brutes (avant plafond de preuve) ----------

    /** Interpolation linéaire sur des points [valeur, note]. */
    public static function curve(?float $v, array $points): ?int
    {
        if ($v === null) {
            return null;
        }
        usort($points, fn ($a, $b) => $a[0] <=> $b[0]);
        if ($v <= $points[0][0]) {
            return (int) $points[0][1];
        }
        foreach ($points as $i => $p) {
            if ($i > 0 && $v <= $p[0]) {
                [$x0, $y0] = $points[$i - 1];
                [$x1, $y1] = $p;

                return (int) round($y0 + ($y1 - $y0) * ($v - $x0) / max(1e-9, $x1 - $x0));
            }
        }

        return (int) end($points)[1];
    }

    private static function avg(array $vals): int
    {
        $vals = array_values(array_filter($vals, fn ($v) => $v !== null));

        return $vals ? (int) round(array_sum($vals) / count($vals)) : 0;
    }

    private static function num(array $a, string $k): ?float
    {
        return isset($a[$k]) && $a[$k] !== '' && is_numeric($a[$k]) ? (float) $a[$k] : null;
    }

    /**
     * Note brute d'un critère à partir des réponses et des données du site.
     *
     * @param  array  $ctx  données du site (age, videos, certificates, linked_players…)
     */
    public static function rawScore(string $type, string $criterion, array $a, array $ctx): int
    {
        if ($type === 'joueur') {
            $age = (int) ($ctx['age'] ?? 18);
            $slack = max(0, 16 - $age) * 0.12;   // les plus jeunes courent moins vite : repères adaptés
            switch ($criterion) {
                case 'physique':
                    return self::avg([
                        self::curve(self::num($a, 'sprint30'), [[4.1 + $slack, 100], [4.4 + $slack, 75], [4.7 + $slack, 50], [5.2 + $slack, 20], [6.0 + $slack, 5]]),
                        self::curve(self::num($a, 'navette'), [[4.5 + $slack / 2, 100], [4.8 + $slack / 2, 75], [5.2 + $slack / 2, 50], [5.8 + $slack / 2, 20]]),
                        self::curve(self::num($a, 'cooper'), [[1800, 10], [2400, 50], [2800, 75], [3200, 100]]),
                        self::curve(self::num($a, 'detente'), [[20, 15], [35, 50], [45, 75], [60, 100]]),
                    ]);
                case 'technique':
                    return self::avg([
                        self::curve(self::num($a, 'jongles_fort'), [[0, 0], [5, 10], [20, 35], [50, 60], [100, 80], [200, 100]]),
                        self::curve(self::num($a, 'jongles_faible'), [[0, 0], [5, 25], [20, 55], [50, 80], [100, 100]]),
                        self::curve(self::num($a, 'passes30'), [[0, 0], [6, 25], [12, 50], [18, 75], [24, 100]]),
                        self::num($a, 'frappes') !== null ? (int) round(self::num($a, 'frappes') * 10) : null,
                    ]);
                case 'jeu':
                    $lvl = ['quartier' => 30, 'scolaire' => 40, 'amateur' => 55, 'regional' => 65, 'd2' => 75, 'd1' => 85, 'selection_jeunes' => 90, 'selection_a' => 100][$a['niveau'] ?? ''] ?? 30;
                    $m = min(25, (float) (self::num($a, 'matchs') ?? 0)) / 25 * 15;
                    $t = (float) (self::num($a, 'titulaire') ?? 0) * 0.15;

                    return (int) min(100, round($lvl * 0.7 + $m + $t));
                case 'formation':
                    $n = (int) ($ctx['certificates'] ?? 0);

                    return [0 => (trim((string) ($a['formations_ext'] ?? '')) !== '' ? 40 : 25), 1 => 60, 2 => 80][$n] ?? 100;
                case 'videos':
                    return self::curve((float) ($ctx['videos'] ?? 0), [[0, 0], [1, 40], [3, 70], [5, 90], [8, 100]]);
            }

            return 0;
        }
        $b = fn ($k) => ! empty($a[$k]) && $a[$k] !== '0';
        switch ($criterion) {
            case 'encadrement':
                $players = max(1, (float) (self::num($a, 'joueurs') ?? 1));
                $coaches = (float) (self::num($a, 'educateurs') ?? 0);
                $ratio = $coaches > 0 ? $players / $coaches : 999;
                $diplomaShare = $coaches > 0 ? min(1, (float) (self::num($a, 'diplomes') ?? 0) / $coaches) : 0;
                $certs = (int) ($ctx['valid_certificates'] ?? 0);

                return (int) min(100, round(self::curve($ratio, [[8, 100], [15, 80], [25, 50], [40, 20], [999, 0]]) * 0.5 + $diplomaShare * 35 + min(3, $certs) * 5));
            case 'programme':
                return (int) min(100, round(self::curve(self::num($a, 'categories'), [[1, 30], [3, 60], [6, 100]]) * 0.3
                    + self::curve(self::num($a, 'seances'), [[0, 0], [1, 30], [2, 60], [3, 85], [4, 100], [7, 90]]) * 0.4 + ($b('plan_ecrit') ? 18 : 0) + ($b('tests') ? 12 : 0)));
            case 'infrastructures':
                $field = ['aucun' => 10, 'terre' => 45, 'herbe' => 80, 'synthetique' => 90][$a['terrain'] ?? ''] ?? 10;
                $balls = self::curve(self::num($a, 'ballons'), [[0, 0], [5, 30], [15, 70], [30, 100]]);

                return (int) round($field * 0.5 + $balls * 0.3 + ($b('buts_reglementaires') ? 12 : 0) + ($b('vestiaires') ? 8 : 0));
            case 'securite':
                return (int) round(($b('trousse') ? 25 : 0) + ($b('eau') ? 20 : 0) + ($b('referent') ? 20 : 0) + ($b('autorisations') ? 20 : 0) + ($b('assurance') ? 15 : 0));
            case 'scolarite':
                return (int) round(($b('suivi_scolaire') ? 60 : 0) + ($b('partenariat_ecole') ? 40 : 0));
            case 'gouvernance':
                return (int) round((trim((string) ($a['agrement'] ?? '')) !== '' ? 40 : 0) + ($b('affilie') ? 35 : 0) + ($b('frais_clairs') ? 25 : 0));
            case 'resultats':
                return (int) min(100, round(self::curve((float) ($ctx['linked_players'] ?? 0), [[0, 0], [3, 30], [10, 60], [25, 80]]) * 0.6
                    + self::curve(self::num($a, 'anciens_pro'), [[0, 0], [1, 40], [3, 70], [10, 100]]) * 0.4));
        }

        return 0;
    }

    // ---------- niveau de preuve ----------

    /**
     * Niveau de preuve d'un critère, d'après les preuves fournies (photos, liens) et les données du site.
     */
    public static function proof(string $type, string $criterion, array $evidenceCount, array $ctx): string
    {
        // Mesuré devant un évaluateur agréé FootProWorld : le niveau de preuve le plus élevé
        if (! empty($ctx['on_site']) && in_array($criterion, self::ON_SITE[$type] ?? [], true)) {
            return 'sur_place';
        }
        $files = (int) ($evidenceCount[$criterion] ?? 0);
        $verifiedPlatform = match (true) {
            $type === 'joueur' && $criterion === 'videos' => ($ctx['videos'] ?? 0) > 0,
            $type === 'joueur' && $criterion === 'formation' => ($ctx['certificates'] ?? 0) > 0,
            $type !== 'joueur' && $criterion === 'resultats' => ($ctx['linked_players'] ?? 0) >= 3,
            $type !== 'joueur' && $criterion === 'encadrement' => ($ctx['valid_certificates'] ?? 0) > 0 && $files > 0,
            $type !== 'joueur' && $criterion === 'gouvernance' => ! empty($ctx['org_verified']),
            default => false,
        };
        if ($verifiedPlatform) {
            return 'verifie';
        }
        // Un joueur dont l'identité est vérifiée et qui fournit une vidéo de ses tests : preuve forte
        if ($files > 0 && $type === 'joueur' && ! empty($ctx['identity_verified']) && in_array($criterion, ['physique', 'technique'], true)) {
            return 'verifie';
        }

        return $files > 0 ? 'justifie' : 'declare';
    }

    // ---------- contrôles de plausibilité (faits par le code, avant l'IA) ----------

    /** @return array<string, array<int, string>> alertes par critère */
    public static function plausibility(string $type, array $a, array $ctx): array
    {
        $f = [];
        $n = fn ($k) => self::num($a, $k);
        if ($type === 'joueur') {
            $age = (int) ($ctx['age'] ?? 18);
            if (($v = $n('sprint30')) !== null && $v < ($age < 15 ? 4.0 : 3.75)) {
                $f['physique'][] = "Sprint 30 m en {$v} s : temps de niveau mondial, invraisemblable sans vidéo de contrôle.";
            }
            if (($v = $n('navette')) !== null && $v < 4.0) {
                $f['physique'][] = "Navette 5-10-5 en {$v} s : plus rapide que les meilleurs athlètes mesurés.";
            }
            if (($v = $n('cooper')) !== null && $v > ($age < 15 ? 3300 : 3900)) {
                $f['physique'][] = "{$v} m en 12 minutes : au-delà du niveau des meilleurs footballeurs professionnels.";
            }
            if (($v = $n('detente')) !== null && $v > ($age < 15 ? 60 : 80)) {
                $f['physique'][] = "Détente de {$v} cm : valeur exceptionnelle à prouver.";
            }
            if (($v = $n('passes30')) !== null && $v > 30) {
                $f['technique'][] = "{$v} passes en 30 s à deux touches : rythme impossible à 5 m.";
            }
            if (($fort = $n('jongles_fort')) !== null && ($faible = $n('jongles_faible')) !== null && $faible > $fort * 1.5 && $faible > 30) {
                $f['technique'][] = 'Plus de jonglages du pied faible que du pied fort : réponses incohérentes.';
            }
            if (($v = $n('jongles_fort')) !== null && $v > 3000) {
                $f['technique'][] = "{$v} jonglages : performance de record, à prouver en vidéo.";
            }
            $m = $n('matchs') ?? 0;
            if (($n('buts') ?? 0) > max(3, $m * 2)) {
                $f['jeu'][] = 'Plus de deux buts par match en moyenne : à prouver par des feuilles de match.';
            }
            if ($m === 0.0 && (($n('buts') ?? 0) > 0 || ($n('titulaire') ?? 0) > 0)) {
                $f['jeu'][] = 'Buts ou titularisations déclarés sans aucun match joué.';
            }
            if (in_array($a['niveau'] ?? '', ['d1', 'selection_jeunes', 'selection_a'], true) && $m < 1) {
                $f['jeu'][] = 'Niveau élevé déclaré mais aucun match officiel cette saison.';
            }
            if (in_array($a['niveau'] ?? '', ['d1', 'd2', 'selection_a'], true) && $age < 15) {
                $f['jeu'][] = "Niveau senior déclaré à {$age} ans : très improbable.";
            }
        } else {
            $players = $n('joueurs') ?? 0;
            $coaches = $n('educateurs') ?? 0;
            if (($n('diplomes') ?? 0) > $coaches) {
                $f['encadrement'][] = 'Plus d’éducateurs diplômés que d’éducateurs au total.';
            }
            if ($coaches > 0 && $players / $coaches < 3) {
                $f['encadrement'][] = 'Moins de 3 joueurs par éducateur : chiffres à vérifier.';
            }
            if ($coaches == 0 && $players > 0) {
                $f['encadrement'][] = 'Aucun éducateur déclaré pour encadrer les joueurs.';
            }
            if (($ctx['invalid_certificates'] ?? 0) > 0) {
                $f['encadrement'][] = ($ctx['invalid_certificates']).' code(s) de certificat FootProWorld introuvable(s) : possible faux certificat.';
            }
            if ($players >= 40 && ($ctx['linked_players'] ?? 0) === 0) {
                $f['resultats'][] = "{$players} joueurs déclarés mais aucun n’est inscrit sur FootProWorld avec ce club.";
            }
            if (($n('anciens_pro') ?? 0) > max(5, $players)) {
                $f['resultats'][] = 'Plus d’anciens joueurs professionnels que de joueurs actuels : à justifier.';
            }
            if (($a['terrain'] ?? '') === 'aucun' && ! empty($a['vestiaires'])) {
                $f['infrastructures'][] = 'Vestiaires déclarés sans terrain fixe.';
            }
        }

        return $f;
    }

    public static function level(string $type, int $score): string
    {
        if ($type === 'joueur') {
            return match (true) { $score >= 85 => 'Élite', $score >= 70 => 'Très bon niveau', $score >= 55 => 'Bon niveau', $score >= 40 => 'En progression', default => 'Débutant' };
        }

        return match (true) { $score >= 85 => '5 étoiles', $score >= 70 => '4 étoiles', $score >= 55 => '3 étoiles', $score >= 40 => '2 étoiles', default => '1 étoile' };
    }

    public static function stars(int $score): int
    {
        return match (true) { $score >= 85 => 5, $score >= 70 => 4, $score >= 55 => 3, $score >= 40 => 2, default => 1 };
    }
}
