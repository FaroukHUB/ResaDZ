<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Conversion du prix journalier entre euro et dinar.
 *
 * Le reglage 'dzd_to_eur_rate' exprime "1 DZD = X EUR". Pour passer de l'euro
 * au dinar on divise donc par ce taux. Il est modifiable dans Reglages →
 * Tarification : aucune valeur n'est figee dans le code.
 */
class VehiclePricing
{
    public static function rate(): float
    {
        return (float) Setting::get('dzd_to_eur_rate', 0.0068);
    }

    /**
     * Convertit un montant en euros vers le dinar. Retourne null si la
     * conversion n'est pas possible (montant ou taux absent).
     */
    public static function eurToDzd(?float $eur): ?float
    {
        $rate = self::rate();

        if (!$eur || $eur <= 0 || $rate <= 0) {
            return null;
        }

        return round($eur / $rate);
    }

    /**
     * Complete le prix en dinars a partir du prix en euros quand le loueur
     * n'a saisi que l'euro. Ne touche a rien si le dinar est deja renseigne.
     */
    public static function fillDzdFromEur(array $data): array
    {
        $dzd = (float) ($data['price_per_day'] ?? 0);
        $eur = (float) ($data['price_per_day_eur'] ?? 0);

        if ($dzd <= 0 && $eur > 0) {
            $converted = self::eurToDzd($eur);

            if ($converted !== null) {
                $data['price_per_day'] = $converted;
            }
        }

        // Memes regles pour les paliers degressifs : sans prix en dinars, une
        // reservation payee en dinars tomberait sur un palier a zero.
        if (!empty($data['degressive_pricing']) && is_array($data['degressive_pricing'])) {
            foreach ($data['degressive_pricing'] as $i => $tier) {
                if (!is_array($tier)) {
                    continue;
                }

                $tierDzd = (float) ($tier['price_per_day'] ?? 0);
                $tierEur = (float) ($tier['price_per_day_eur'] ?? 0);

                if ($tierDzd <= 0 && $tierEur > 0) {
                    $converted = self::eurToDzd($tierEur);

                    if ($converted !== null) {
                        $data['degressive_pricing'][$i]['price_per_day'] = $converted;
                    }
                }
            }
        }

        return $data;
    }
}
