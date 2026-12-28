@php $da = fn ($n) => number_format($n, 0, ',', ' ') . ' DA'; @endphp
<x-filament-widgets::widget>
    <style>
        .rdz-money{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr) minmax(0,1fr);gap:1px;background:#e5e7eb;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden}
        .rdz-money>div{background:#fff;padding:20px 22px}
        .rdz-money .main{grid-row:span 2;background:#0b3d24;color:#fff;display:flex;flex-direction:column;justify-content:center;padding:28px}
        .rdz-money .l{font-size:14px;color:#4b5563}
        .rdz-money .v{font-size:26px;font-weight:700;color:#111827;line-height:1.25;font-variant-numeric:tabular-nums}
        .rdz-money .n{font-size:13px;color:#6b7280;margin-top:2px}
        .rdz-money .main .l,.rdz-money .main .n{color:#c6e3d2}
        .rdz-money .main .v{font-size:clamp(34px,4.4vw,52px);color:#fff;line-height:1.1;margin:6px 0}
        .rdz-money .late .v{color:#b91c1c}
        .rdz-money .ok .v{color:#15803d}
        .rdz-pay{margin-top:12px;padding:12px 16px;border-radius:10px;background:#fef3c7;color:#78350f;font-size:14px}
        .rdz-pay a{font-weight:700;text-decoration:underline}
        .dark .rdz-money{background:#374151;border-color:#374151}
        .dark .rdz-money>div:not(.main){background:#111827}
        .dark .rdz-money>div:not(.main) .l,.dark .rdz-money>div:not(.main) .n{color:#9ca3af}
        .dark .rdz-money>div:not(.main):not(.late):not(.ok) .v{color:#f9fafb}
        .dark .rdz-money .late .v{color:#f87171}.dark .rdz-money .ok .v{color:#4ade80}
        @media(max-width:900px){.rdz-money{grid-template-columns:1fr 1fr}.rdz-money .main{grid-column:1/-1;grid-row:auto}.rdz-money .v{font-size:21px}.rdz-money>div{padding:16px}}
    </style>
    <div class="rdz-money">
        <div class="main">
            <div class="l">À encaisser</div>
            <div class="v">{{ $da($due) }}</div>
            <div class="n">{{ $debtors }} {{ $debtors > 1 ? 'loueurs concernés' : 'loueur concerné' }}, dont {{ $da($toInvoice) }} pas encore facturés</div>
        </div>
        <div class="late"><div class="l">En retard</div><div class="v">{{ $da($overdue) }}</div><div class="n">{{ $overdueCount }} facture{{ $overdueCount > 1 ? 's' : '' }}</div></div>
        <div class="ok"><div class="l">Encaissé ce mois</div><div class="v">{{ $da($paidMonth) }}</div><div class="n">{{ $da($paidTotal) }} depuis le début</div></div>
        <div><div class="l">À vérifier</div><div class="v">{{ $da($toCheck) }}</div><div class="n">{{ $toCheckCount }} location{{ $toCheckCount > 1 ? 's' : '' }}, pas compté dans le dû</div></div>
        <div><div class="l">À venir</div><div class="v">{{ $da($upcoming) }}</div><div class="n">{{ $upcomingCount }} location{{ $upcomingCount > 1 ? 's' : '' }} acceptée{{ $upcomingCount > 1 ? 's' : '' }}</div></div>
    </div>
    @if($noPaymentInfo)
        <div class="rdz-pay">Les loueurs ne savent pas encore où payer. <a href="{{ \App\Filament\Admin\Pages\PlatformSettings::getUrl() }}">Ajouter vos coordonnées BaridiMob, CCP, IBAN et espèces</a></div>
    @endif
</x-filament-widgets::widget>
