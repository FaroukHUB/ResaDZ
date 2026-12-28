<?php

namespace App\Support;

use App\Models\Setting;

/** Moyens de paiement des commissions, saisis dans les parametres admin. */
class CommissionPayment
{
    /** @return array<int, array{label: string, detail: string}> uniquement ceux renseignes */
    public static function methods(): array
    {
        $holder = trim((string) Setting::get('pay_holder', ''));
        $suffix = $holder !== '' ? " (au nom de {$holder})" : '';

        $methods = [
            ['BaridiMob', Setting::get('pay_baridimob_rip', ''), 'RIP : ', $suffix],
            ['CCP', Setting::get('pay_ccp', ''), 'Compte : ', $suffix],
            ['Virement en euros', Setting::get('pay_eur_iban', ''), 'IBAN : ', $suffix],
            ['Espèces', Setting::get('pay_cash', ''), '', ''],
        ];

        return collect($methods)
            ->filter(fn ($m) => trim((string) $m[1]) !== '')
            ->map(fn ($m) => ['label' => $m[0], 'detail' => $m[2] . trim((string) $m[1]) . $m[3]])
            ->values()->all();
    }

    public static function asText(): string
    {
        return collect(self::methods())->map(fn ($m) => "- {$m['label']} : {$m['detail']}")->implode("\n");
    }
}
