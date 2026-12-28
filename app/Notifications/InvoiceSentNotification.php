<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Models\Loueur;
use App\Models\Setting;
use App\Support\CommissionPayment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceSentNotification extends Notification
{
    public function __construct(public Invoice $invoice, public bool $reminder = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invoice = $this->invoice;
        $company = Setting::get('company_name', 'ResaDZ');
        $total = number_format((float) $invoice->total, 0, ',', ' ') . ' DA';
        $eur = number_format($invoice->totalEur(), 2, ',', ' ') . ' €';

        $mail = (new MailMessage)
            ->subject(($this->reminder ? 'Rappel : facture ' : 'Facture ') . "{$invoice->invoice_number} - {$company}")
            ->greeting('Salam ' . ($invoice->billing_name ?? '') . ',')
            ->line($this->reminder
                ? "Votre facture {$invoice->invoice_number} devait être réglée le {$invoice->due_date->format('d/m/Y')}. Si vous venez de payer, ignorez ce message."
                : "Votre facture {$invoice->invoice_number} est disponible, à régler avant le {$invoice->due_date->format('d/m/Y')}.")
            ->line("**Montant : {$total}** (soit {$eur})");

        if ($this->reminder && ($date = Loueur::commissionSuspensionDate($invoice)) && $date->isFuture()) {
            $mail->line("Sans règlement, vos véhicules ne seront plus visibles sur le site à partir du {$date->format('d/m/Y')}.");
        }

        foreach (CommissionPayment::methods() as $method) {
            $mail->line("**{$method['label']}** - {$method['detail']}");
        }

        return $mail
            ->line("Indiquez le numéro {$invoice->invoice_number} avec votre paiement.")
            // /loueur/invoices/{id} n'existe pas : le lien menait a une page 404
            ->action('Voir ma facture', $invoice->loueur?->isTaxi() ? route('admin.invoices.pdf', $invoice) : url('/loueur/invoices'))
            ->salutation("L'équipe {$company}");
    }
}
