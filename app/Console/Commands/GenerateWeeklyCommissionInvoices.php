<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\DeliveryBooking;
use App\Models\Invoice;
use App\Models\Loueur;
use App\Models\Setting;
use App\Models\TransferBooking;
use App\Notifications\InvoiceSentNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Facture toutes les commissions certaines qui ne l'ont pas encore ete, quelle
 * que soit la date de la location : une cloture tardive n'est plus perdue.
 */
class GenerateWeeklyCommissionInvoices extends Command
{
    protected $signature = 'invoices:generate-weekly
                            {--loueur= : Uniquement ce loueur (ID)}
                            {--dry-run : Afficher sans rien creer}';

    protected $description = 'Facture les commissions des locations, transferts et livraisons effectues';

    public function handle(): int
    {
        $failed = 0;
        $count = 0;
        $total = 0.0;

        $loueurs = Loueur::query()
            ->when($this->option('loueur'), fn ($q, $id) => $q->whereKey($id))
            ->where(fn ($q) => $q
                ->whereHas('bookings', fn ($b) => $b->commissionBillable())
                ->orWhereHas('transferBookings', fn ($b) => $b->commissionBillable())
                ->orWhereHas('deliveryBookings', fn ($b) => $b->commissionBillable()))
            ->get();

        foreach ($loueurs as $loueur) {
            try {
                $invoice = $this->option('dry-run') ? null : $this->invoice($loueur);
            } catch (\Throwable $e) {
                // Un loueur en erreur ne doit jamais bloquer les suivants
                $failed++;
                Log::error("Facturation loueur {$loueur->id} : " . $e->getMessage());
                $this->error("{$loueur->company_name} : {$e->getMessage()}");

                continue;
            }

            $amount = $invoice ? (float) $invoice->total : $this->billableTotal($loueur);
            $count++;
            $total += $amount;
            $this->line("{$loueur->company_name} : " . number_format($amount, 0, ',', ' ') . ' DA');

            if ($invoice) {
                $this->notifyLoueur($loueur, $invoice);
            }
        }

        $this->info("Factures : {$count} - Total : " . number_format($total, 0, ',', ' ') . ' DA');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function billableTotal(Loueur $loueur): float
    {
        return (float) $loueur->bookings()->commissionBillable()->sum(Booking::commissionColumn())
            + (float) $loueur->transferBookings()->commissionBillable()->sum(TransferBooking::commissionColumn())
            + (float) $loueur->deliveryBookings()->commissionBillable()->sum(DeliveryBooking::commissionColumn());
    }

    private function invoice(Loueur $loueur): ?Invoice
    {
        return DB::transaction(function () use ($loueur) {
            $bookings = $loueur->bookings()->commissionBillable()->with('vehicle')->lockForUpdate()->get();
            $transfers = $loueur->transferBookings()->commissionBillable()->lockForUpdate()->get();
            $deliveries = $loueur->deliveryBookings()->commissionBillable()->lockForUpdate()->get();

            if ($bookings->isEmpty() && $transfers->isEmpty() && $deliveries->isEmpty()) {
                return null;
            }

            $invoice = Invoice::create([
                'loueur_id' => $loueur->id,
                'status' => Invoice::STATUS_SENT,
                'issue_date' => now(),
                'due_date' => now()->addDays((int) Setting::get('commission_invoice_due_days', 15)),
                'tax_rate' => 0,
                'billing_name' => $loueur->company_name,
                'billing_address' => $loueur->address,
                'billing_city' => $loueur->city,
                'billing_phone' => $loueur->phone,
                'billing_email' => $loueur->routeNotificationForMail(),
                'notes' => 'Commissions ResaDZ sur les prestations effectuées',
                'sent_at' => now(),
            ]);

            foreach ($bookings as $b) {
                $this->add($invoice, $b, 'commission_location', "Location {$b->reference} - " . ($b->vehicle?->full_name ?? 'Véhicule')
                    . " - du {$b->start_date->format('d/m/Y')} au {$b->end_date->format('d/m/Y')}", (float) $b->commission_amount_dzd);
            }
            foreach ($transfers as $t) {
                $this->add($invoice, $t, 'commission_transfert', "Transfert {$t->reference} - {$t->departure} / {$t->destination}", (float) $t->commission_amount);
            }
            foreach ($deliveries as $d) {
                $this->add($invoice, $d, 'commission_livraison', "Livraison {$d->reference} - {$d->pickup_city} / {$d->delivery_city}", (float) $d->commission_amount);
            }

            return $invoice->refresh();
        });
    }

    private function add(Invoice $invoice, $record, string $type, string $description, float $amount): void
    {
        $invoice->addItem(mb_substr($description, 0, 250), $amount, 1, $type, $record);
        $record->newQuery()->whereKey($record->getKey())->update(['invoice_id' => $invoice->id]);
    }

    private function notifyLoueur(Loueur $loueur, Invoice $invoice): void
    {
        try {
            $loueur->notify(new InvoiceSentNotification($invoice));
        } catch (\Throwable $e) {
            Log::warning("Facture {$invoice->invoice_number} creee mais email non envoye : " . $e->getMessage());
        }
    }
}
