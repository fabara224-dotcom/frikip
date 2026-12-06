<?php

namespace App\Terrain\Growth;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Collectes de fonds FootProWorld : terrains synthétiques, stades de proximité, éclairage, vestiaires.
 * Seuls les projets vérifiés et publiés par l'équipe sont ouverts aux dons. Tout est affiché :
 * budget détaillé, montant collecté, dépenses justifiées, nouvelles du chantier.
 */
class Funding
{
    public const KINDS = ['terrain_synthetique' => 'Terrain synthétique', 'stade' => 'Stade de proximité', 'eclairage' => 'Éclairage', 'vestiaires' => 'Vestiaires et sanitaires', 'autre' => 'Autre équipement'];

    public const STATUSES = ['brouillon' => 'Brouillon', 'collecte' => 'Collecte en cours', 'finance' => 'Financé', 'travaux' => 'Travaux en cours', 'livre' => 'Terrain livré'];

    /** Montants proposés (par devise) et don minimum. */
    public const PRESETS = ['GNF' => [25000, 50000, 100000, 250000], 'XOF' => [2000, 5000, 10000, 25000]];

    public const MINIMUM = ['GNF' => 5000, 'XOF' => 500];

    /** Ce qui est prélevé sur un don : à afficher honnêtement. */
    public const FEES_NOTE = 'FootProWorld ne prend aucune commission : seuls les frais du service de paiement (Orange Money, MoMo, carte) sont déduits.';

    public static function raised(int $projectId): int
    {
        try {
            return (int) DB::table('fund_donations')->where('project_id', $projectId)->where('status', 'accepted')->sum('amount');
        } catch (Throwable) {
            return 0;
        }
    }

    public static function donors(int $projectId): int
    {
        try {
            return DB::table('fund_donations')->where('project_id', $projectId)->where('status', 'accepted')->count();
        } catch (Throwable) {
            return 0;
        }
    }

    public static function spent(int $projectId): int
    {
        try {
            return (int) DB::table('fund_updates')->where('project_id', $projectId)->sum('spent');
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return array<int, array{0: string, 1: int}> */
    public static function budget(object $p): array
    {
        return array_values(array_filter(array_map(fn ($l) => is_array($l) && count($l) >= 2 ? [(string) $l[0], (int) $l[1]] : null, json_decode((string) $p->budget, true) ?: [])));
    }

    public static function money(int $amount, string $currency): string
    {
        return number_format($amount, 0, ',', ' ').' '.($currency === 'XOF' ? 'FCFA' : $currency);
    }

    /** Paiement confirmé (appelé par Payments::markPaid). */
    public static function paid(string $paymentRef): ?object
    {
        $d = DB::table('fund_donations')->where('payment_ref', $paymentRef)->first();
        if ($d) {
            DB::table('fund_donations')->where('id', $d->id)->update(['status' => 'accepted', 'updated_at' => now()]);
        }

        return $d;
    }
}
