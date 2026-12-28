<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Notifications\InvoiceSentNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class FollowUpInvoices extends Command
{
    private const MAX_REMINDERS = 3;

    protected $signature = 'invoices:follow-up';

    protected $description = 'Passe les factures echues en retard et relance les loueurs (3 fois, une par semaine)';

    public function handle(): int
    {
        // each() et non update() en masse : le changement de statut declenche syncCommissions()
        Invoice::where('status', Invoice::STATUS_SENT)->whereDate('due_date', '<', today())
            ->get()->each->update(['status' => Invoice::STATUS_OVERDUE]);

        $invoices = Invoice::forCommission()->with('loueur.user')
            ->where('status', Invoice::STATUS_OVERDUE)
            ->where('reminder_count', '<', self::MAX_REMINDERS)
            ->where(fn ($q) => $q->whereNull('last_reminder_at')->orWhere('last_reminder_at', '<=', now()->subDays(7)))
            ->get();

        foreach ($invoices as $invoice) {
            try {
                $invoice->loueur->notify(new InvoiceSentNotification($invoice, reminder: true));
                $invoice->update(['reminder_count' => $invoice->reminder_count + 1, 'last_reminder_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning("Relance facture {$invoice->invoice_number} : " . $e->getMessage());
            }
        }

        $this->info($invoices->count() . ' relance(s)');

        return self::SUCCESS;
    }
}
