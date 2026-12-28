<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Loueur;
use Filament\Widgets\Widget;

class CommissionOverviewWidget extends Widget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = -3;

    protected static string $view = 'filament.admin.widgets.commission-overview';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $due = 0.0;
        $toInvoice = 0.0;
        $paidMonth = 0.0;
        $paidTotal = 0.0;

        foreach (Invoice::COMMISSION_MODELS as $model) {
            $column = $model::commissionColumn();
            $due += (float) $model::commissionDue()->sum($column);
            $toInvoice += (float) $model::commissionDue()->whereNull('invoice_id')->sum($column);
            $paidTotal += (float) $model::where('commission_paid', true)->sum($column);
            $paidMonth += (float) $model::where('commission_paid', true)
                ->whereDate('commission_paid_at', '>=', now()->startOfMonth())->sum($column);
        }

        $overdue = Invoice::forCommission()->open()->whereDate('due_date', '<', today());

        return [
            'due' => $due,
            'toInvoice' => $toInvoice,
            'debtors' => Loueur::owingCommission()->count(),
            'overdue' => (float) (clone $overdue)->sum('total'),
            'overdueCount' => (clone $overdue)->count(),
            'paidMonth' => $paidMonth,
            'paidTotal' => $paidTotal,
            'toCheck' => (float) Booking::commissionToCheck()->sum('commission_amount_dzd'),
            'toCheckCount' => Booking::commissionToCheck()->count(),
            'upcoming' => (float) Booking::commissionUpcoming()->sum('commission_amount_dzd'),
            'upcomingCount' => Booking::commissionUpcoming()->count(),
            'noPaymentInfo' => \App\Support\CommissionPayment::methods() === [],
        ];
    }
}
