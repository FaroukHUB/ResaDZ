<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Loueur;
use App\Models\Setting;
use App\Notifications\AccountSuspendedNotification;
use App\Notifications\InvoiceSentNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class FollowUpInvoices extends Command
{
    private const MAX_REMINDERS = 3;

    protected $signature = 'invoices:follow-up';

    protected $description = 'Passe les factures echues en retard et relance les loueurs (3 fois, une par semaine) et suspend apres le delai regle';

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

        $suspended = $this->suspend();

        $this->info($invoices->count() . " relance(s), {$suspended} suspension(s)");

        return self::SUCCESS;
    }

    /** Suspend les loueurs dont une facture de commission a trop de retard. */
    private function suspend(): int
    {
        $days = (int) Setting::get('commission_suspend_after_days', 15);
        if ($days <= 0) {
            return 0;
        }

        $loueurs = Loueur::where('is_suspended', false)
            ->whereHas('invoices', fn ($q) => $q->forCommission()->open()
                ->whereDate('due_date', '<=', today()->subDays($days))
                // Jamais sans que le loueur ait ete prevenu par une relance
                ->where('reminder_count', '>', 0))
            ->get();

        foreach ($loueurs as $loueur) {
            $loueur->update(['is_suspended' => true, 'suspension_reason' => Loueur::SUSPENDED_FOR_COMMISSION]);
            try {
                $loueur->notify(new AccountSuspendedNotification($loueur));
            } catch (\Throwable $e) {
                Log::warning("Suspension loueur {$loueur->id} : " . $e->getMessage());
            }
        }

        return $loueurs->count();
    }
}
