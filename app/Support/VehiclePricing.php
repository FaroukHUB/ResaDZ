<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Conversion du prix journalier entre euro et dinar.
 *
 * Le reglage de reference est 'eur_to_dzd_rate' : combien de dinars vaut un
 * euro (par exemple 274). C'est le sens dans lequel les tarifs se pensent.
 *
 * L'ancien reglage 'dzd_to_eur_rate' exprimait l'inverse (1 DZD = X EUR). Il
 * sert encore de repli tant que le nouveau n'a pas ete enregistre, pour qu'un
 * deploiement ne change aucun calcul avant que le reglage soit mis a jour.
 */
class VehiclePricing
{
    /** Valeur de repli si aucun reglage n'est disponible : 1 EUR = 274 DA. */
    public const DEFAUT_EUR_TO_DZD = 274.0;

    /**
     * Nombre de dinars pour un euro.
     */
    public static function rate(): float
    {
        $rate = (float) Setting::get('eur_to_dzd_rate', 0);

        if ($rate > 0) {
            return $rate;
        }

        // Repli sur l'ancien reglage, exprime dans l'autre sens.
        $legacy = (float) Setting::get('dzd_to_eur_rate', 0);

        if ($legacy > 0) {
            return 1 / $legacy;
        }

        return self::DEFAUT_EUR_TO_DZD;
    }

    /**
     * Convertit un montant en euros vers le dinar. Retourne null si la
     * conversion n'est pas possible.
     */
    public static function eurToDzd(?float $eur): ?float
    {
        $rate = self::rate();

        if (!$eur || $eur <= 0 || $rate <= 0) {
            return null;
        }

        return round($eur * $rate);
    }

    /**
     * Convertit un montant en dinars vers l'euro.
     */
    public static function dzdToEur(?float $dzd): ?float
    {
        $rate = self::rate();

        if (!$dzd || $dzd <= 0 || $rate <= 0) {
            return null;
        }

        return round($dzd / $rate, 2);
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
