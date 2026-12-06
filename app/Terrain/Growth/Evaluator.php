<?php

namespace App\Terrain\Growth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Évaluateur FootProWorld : calcule la note publique d'un joueur, d'un club ou d'une académie.
 *
 * 1. Le code calcule une note brute par critère (EvaluationGrid::rawScore).
 * 2. Il la plafonne selon le niveau de preuve (déclaré / justifié / vérifié) et retire des points pour chaque incohérence détectée.
 * 3. L'IA (Claude, ou Gemini) relit tout comme un vérificateur : elle regarde les photos fournies, cherche les contradictions
 *    et peut seulement BAISSER les notes (jamais les monter). Sans IA disponible, seules les règles du code s'appliquent.
 */
class Evaluator
{
    public const MODEL_VERSION = 'fpw-eval-1';

    /** Données du site utiles à la vérification. */
    public function context(string $type, string $subjectId, string $ownerKey, array $answers): array
    {
        $ctx = [];
        try {
            if ($type === 'joueur') {
                $a = DB::table('local_athletes')->where('id', $subjectId)->first();
                $ctx['age'] = (int) ($a->age ?? 18);
                $ctx['name'] = $a->name ?? '';
                $ctx['club'] = $a->club ?? '';
                $ctx['poste'] = (string) ((json_decode((string) ($a->fields ?? ''), true) ?: [])['Poste'] ?? ($a->specialty ?? ''));
                $ctx['videos'] = DB::table('local_videos')->where('athlete_id', $subjectId)->count();
                $ctx['certificates'] = DB::table('course_certificates')->where('user_key', $ownerKey)->count();
                $ctx['identity_verified'] = DB::table('verification_badges')->whereIn('subject', array_filter([$ownerKey, $subjectId, $a->account_id ?? null]))
                    ->whereNull('revoked_at')->exists();
            } else {
                $o = DB::table('organizations')->where('slug', $subjectId)->first();
                $ctx['name'] = $o->name ?? '';
                $ctx['city'] = $o->city ?? '';
                $ctx['org_verified'] = (bool) ($o->verified ?? false);
                $ctx['linked_players'] = $o ? DB::table('local_athletes')->whereRaw('LOWER(club) = ?', [Str::lower(trim($o->name))])->count() : 0;
                $codes = array_values(array_unique(array_filter(array_map(fn ($c) => strtoupper(trim($c)), preg_split('/[\s,;]+/', (string) ($answers['certificats'] ?? ''))))));
                $valid = $codes ? DB::table('course_certificates')->whereIn('code', $codes)->count() : 0;
                $ctx['valid_certificates'] = $valid;
                $ctx['invalid_certificates'] = count($codes) - $valid;
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $ctx;
    }

    /**
     * Calcule l'évaluation complète.
     *
     * @param  array<int, array{criterion: string, kind: string, path?: string, url?: string, note?: string}>  $evidence
     * @return array{criteria: array, score: int, confidence: int, proof: string, level: string, flags: array, summary: string, strengths: array, improvements: array, ai: bool}
     */
    public function evaluate(string $type, array $answers, array $evidence, array $ctx): array
    {
        $grid = EvaluationGrid::criteria($type);
        $count = [];
        foreach ($evidence as $ev) {
            $count[$ev['criterion']] = ($count[$ev['criterion']] ?? 0) + 1;
        }
        $flags = EvaluationGrid::plausibility($type, $answers, $ctx);
        $crit = [];
        foreach ($grid as $key => $c) {
            $raw = EvaluationGrid::rawScore($type, $key, $answers, $ctx);
            $proof = EvaluationGrid::proof($type, $key, $count, $ctx);
            $crit[$key] = ['label' => $c['label'], 'weight' => $c['weight'], 'raw' => $raw, 'proof' => $proof, 'adjust' => 0, 'notes' => ''];
        }

        // Relecture par l'IA (vérificateur) : photos, contradictions, ajustements à la baisse
        $ai = $this->review($type, $answers, $evidence, $ctx, $crit, $flags);
        $usedAi = $ai !== null;
        if ($ai) {
            foreach ((array) ($ai['criteres'] ?? []) as $key => $r) {
                if (isset($crit[$key])) {
                    $crit[$key]['adjust'] = max(-30, min(0, (int) ($r['ajustement'] ?? 0)));   // l'IA ne peut que baisser
                    $crit[$key]['notes'] = Str::limit(trim((string) ($r['remarque'] ?? '')), 300);
                }
            }
            foreach ((array) ($ai['images'] ?? []) as $img) {
                $i = (int) ($img['index'] ?? -1);
                $ev = $evidence[$i] ?? null;
                if (! $ev || ! isset($crit[$ev['criterion']])) {
                    continue;
                }
                $verdict = Str::lower((string) ($img['conforme'] ?? ''));
                if ($verdict === 'non') {
                    // Photo qui ne montre pas ce qui est déclaré : la preuve ne compte plus
                    $flags[$ev['criterion']][] = 'Photo non conforme à ce qui est déclaré'.(! empty($img['remarque']) ? ' : '.Str::limit((string) $img['remarque'], 160) : '.');
                    $count[$ev['criterion']] = max(0, ($count[$ev['criterion']] ?? 1) - 1);
                }
            }
            foreach (array_slice((array) ($ai['incoherences'] ?? []), 0, 5) as $inc) {   // 5 au plus : l'IA ne peut pas effondrer une note à elle seule
                $key = (string) ($inc['critere'] ?? '');
                $txt = Str::limit(trim((string) ($inc['texte'] ?? '')), 200);
                if (isset($crit[$key]) && $txt !== '') {
                    $flags[$key][] = $txt;
                }
            }
            // Recalcul de la preuve si des photos ont été écartées
            foreach ($crit as $key => &$c) {
                $c['proof'] = EvaluationGrid::proof($type, $key, $count, $ctx);
            }
            unset($c);
        }

        // Note finale de chaque critère : plafond de preuve, pénalités, ajustement IA
        $total = 0;
        $weights = 0;
        $conf = 0;
        foreach ($crit as $key => &$c) {
            $n = count($flags[$key] ?? []);
            $c['flags'] = array_values(array_unique($flags[$key] ?? []));
            $c['cap'] = EvaluationGrid::CAPS[$c['proof']];
            $c['score'] = max(0, min($c['raw'], $c['cap']) - $n * EvaluationGrid::FLAG_PENALTY + $c['adjust']);
            $total += $c['score'] * $c['weight'];
            $weights += $c['weight'];
            $conf += EvaluationGrid::CONFIDENCE[$c['proof']] * $c['weight'];
        }
        unset($c);
        $score = $weights ? (int) round($total / $weights) : 0;
        $flagCount = array_sum(array_map('count', $flags));
        $confidence = max(5, min(100, (int) round($conf / max(1, $weights)) - $flagCount * 8));
        $proofs = array_column($crit, 'proof');
        $global = match (true) {
            count(array_filter($proofs, fn ($p) => $p === 'sur_place')) * 2 >= count($proofs) => 'sur_place',
            count(array_filter($proofs, fn ($p) => in_array($p, ['verifie', 'sur_place'], true))) * 2 >= count($proofs) => 'verifie',
            count(array_filter($proofs, fn ($p) => $p !== 'declare')) * 2 >= count($proofs) => 'justifie',
            default => 'declare',
        };

        return [
            'criteria' => $crit, 'score' => $score, 'confidence' => $confidence, 'proof' => $global,
            'level' => EvaluationGrid::level($type, $score), 'flags' => $flagCount,
            'summary' => Str::limit(trim((string) ($ai['resume'] ?? $this->fallbackSummary($type, $crit, $flagCount))), 700),
            'strengths' => array_slice(array_values(array_filter(array_map(fn ($s) => Str::limit(trim((string) $s), 160), (array) ($ai['points_forts'] ?? [])))), 0, 4),
            'improvements' => array_slice(array_values(array_filter(array_map(fn ($s) => Str::limit(trim((string) $s), 160), (array) ($ai['axes'] ?? [])))), 0, 4) ?: $this->fallbackImprovements($crit),
            'ai' => $usedAi,
        ];
    }

    private function fallbackSummary(string $type, array $crit, int $flags): string
    {
        if ($flags >= 3) {
            return "Analyse automatique : {$flags} anomalies détectées. Plusieurs réponses sont invraisemblables ou contradictoires et doivent être prouvées (vidéos, documents) avant d'être prises en compte.";
        }
        $best = collect($crit)->sortByDesc('score')->first();
        $low = collect($crit)->sortBy('score')->first();

        return 'Analyse automatique : point le plus solide « '.$best['label'].' », point à renforcer « '.$low['label'].' ».'
            .($flags ? " {$flags} anomalie(s) détectée(s) dans les réponses." : '');
    }

    private function fallbackImprovements(array $crit): array
    {
        $out = [];
        foreach (collect($crit)->sortBy('score')->take(3) as $c) {
            $out[] = $c['proof'] === 'declare'
                ? 'Apporter des preuves pour « '.$c['label'].' » (photos, documents ou vidéo) : la note est plafonnée à 50 sans preuve.'
                : 'Progresser sur « '.$c['label'].' ».';
        }

        return $out;
    }

    // ---------- relecture par l'IA ----------

    private function review(string $type, array $answers, array $evidence, array $ctx, array $crit, array $flags): ?array
    {
        $provider = AiCoach::provider();
        if (! $provider) {
            return null;
        }
        $grid = EvaluationGrid::criteria($type);
        $qa = [];
        foreach ($grid as $key => $c) {
            foreach ($c['questions'] as $qk => $q) {
                $v = $answers[$qk] ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                if ($q[1] === 'select') {
                    $v = $q[2][$v] ?? $v;
                } elseif ($q[1] === 'bool') {
                    $v = $v ? 'oui' : 'non';
                }
                $qa[] = "- [{$key}] {$q[0]} : {$v}";
            }
        }
        $images = [];
        $evLines = [];
        foreach ($evidence as $i => $ev) {
            $desc = "#{$i} [{$ev['criterion']}] ".($ev['kind'] === 'photo' ? 'photo' : 'lien '.($ev['url'] ?? '')).(! empty($ev['note']) ? ' — « '.Str::limit($ev['note'], 120).' »' : '');
            $evLines[] = $desc;
            if ($ev['kind'] === 'photo' && count($images) < 6 && ($path = \App\Support\Media::ensureLocal($ev['path'] ?? null, true)) && is_file($path) && filesize($path) < 4_500_000) {
                $images[] = ['index' => $i, 'mime' => mime_content_type($path) ?: 'image/jpeg', 'data' => base64_encode((string) file_get_contents($path))];
            }
        }
        $critLines = collect($crit)->map(fn ($c, $k) => "- {$k} ({$c['label']}) : note brute {$c['raw']}, preuve « ".EvaluationGrid::PROOF_LABELS[$c['proof']].' »')->implode("\n");
        $flagLines = collect($flags)->flatMap(fn ($l, $k) => array_map(fn ($t) => "- [{$k}] {$t}", $l))->implode("\n") ?: '- aucune';
        $ctxLines = collect($ctx)->map(fn ($v, $k) => "- {$k} : ".(is_bool($v) ? ($v ? 'oui' : 'non') : $v))->implode("\n");
        $subject = EvaluationGrid::TYPES[$type];

        $system = <<<TXT
Tu es l'évaluateur indépendant de FootProWorld. Tu vérifies une demande d'évaluation de type « {$subject} ». Les réponses viennent de la personne évaluée : elle peut exagérer ou mentir. Raisonne comme un vérificateur exigeant et impartial :
- Cherche les contradictions entre les réponses, les données du site et les preuves.
- Regarde chaque photo : montre-t-elle vraiment ce qu'elle est censée prouver (terrain, matériel, document, test) ? Une photo floue, hors sujet, prise sur internet ou retouchée n'est pas une preuve.
- Tu ne peux que BAISSER une note (ajustement entre -30 et 0), jamais la monter. Les plafonds de preuve sont appliqués ensuite par le système.
- Sois juste : ne pénalise pas sans raison concrète. Pas de jugement sur l'origine, la religion ou le physique des personnes.
- Les données d'un mineur restent factuelles et bienveillantes.
Réponds UNIQUEMENT avec un objet JSON valide, sans texte autour, de la forme :
{"criteres": {"<cle>": {"ajustement": 0, "remarque": "..."}}, "images": [{"index": 0, "conforme": "oui|non|incertain", "remarque": "..."}], "incoherences": [{"critere": "<cle>", "texte": "..."}], "resume": "3 phrases maximum, en français", "points_forts": ["..."], "axes": ["..."]}
TXT;
        $user = "Réponses déclarées :\n".implode("\n", $qa ?: ['- aucune'])
            ."\n\nDonnées vérifiées sur le site :\n{$ctxLines}"
            ."\n\nNotes calculées par le système :\n{$critLines}"
            ."\n\nAnomalies déjà détectées par le système :\n{$flagLines}"
            ."\n\nPreuves fournies :\n".(implode("\n", $evLines) ?: '- aucune')
            ."\n\nLes photos jointes suivent, dans l'ordre de leur numéro (#).";

        try {
            $text = $provider === 'gemini' ? $this->askGemini($system, $user, $images) : $this->askClaude($system, $user, $images);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        if ($text === null) {
            return null;
        }
        $json = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($text)));
        if (($s = strpos($json, '{')) !== false && ($e = strrpos($json, '}')) !== false) {
            $json = substr($json, $s, $e - $s + 1);
        }
        $data = json_decode($json, true);
        if (! is_array($data)) {
            Log::warning('Évaluation IA : réponse illisible : '.Str::limit($text, 500));

            return null;
        }

        return $data;
    }

    private function askClaude(string $system, string $user, array $images): ?string
    {
        $content = [['type' => 'text', 'text' => $user]];
        foreach ($images as $img) {
            $content[] = ['type' => 'text', 'text' => 'Photo #'.$img['index'].' :'];
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $img['mime'], 'data' => $img['data']]];
        }
        $r = Http::timeout(90)->acceptJson()->withHeaders(['x-api-key' => (string) config('terrain.ai_coach.key'), 'anthropic-version' => '2023-06-01'])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => (string) config('terrain.ai_coach.model', 'claude-sonnet-5-5'),
                'max_tokens' => 1800, 'temperature' => 0, 'system' => $system,
                'messages' => [['role' => 'user', 'content' => $content]],
            ]);
        if (! $r->successful()) {
            Log::warning('Évaluation IA (Anthropic) '.$r->status().' : '.Str::limit($r->body(), 500));

            return null;
        }

        return collect($r->json('content', []))->where('type', 'text')->pluck('text')->implode("\n");
    }

    private function askGemini(string $system, string $user, array $images): ?string
    {
        $parts = [['text' => $user]];
        foreach ($images as $img) {
            $parts[] = ['text' => 'Photo #'.$img['index'].' :'];
            $parts[] = ['inline_data' => ['mime_type' => $img['mime'], 'data' => $img['data']]];
        }
        $model = (string) config('terrain.ai_coach.gemini_model', 'gemini-4-hydrogen');
        $r = Http::timeout(90)->acceptJson()->withHeaders(['x-goog-api-key' => (string) config('terrain.ai_coach.gemini_key')])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', [
                'system_instruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => $parts]],
                'generationConfig' => ['maxOutputTokens' => 1800, 'temperature' => 0, 'responseMimeType' => 'application/json'],
            ]);
        if (! $r->successful()) {
            Log::warning('Évaluation IA (Gemini) '.$r->status().' : '.Str::limit($r->body(), 500));

            return null;
        }

        return collect($r->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode('');
    }
}
