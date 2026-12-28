<?php

namespace App\Notifications;

use App\Models\Loueur;
use App\Support\CommissionPayment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountSuspendedNotification extends Notification
{
    public function __construct(public Loueur $loueur) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = number_format($this->loueur->getTotalUnpaidCommission(), 0, ',', ' ');

        $mail = (new MailMessage)
            ->subject('Votre compte ResaDZ est suspendu')
            ->greeting("Salam {$this->loueur->company_name},")
            ->line('Malgré nos rappels, votre commission n\'est pas réglée. Vos annonces ne sont plus visibles sur le site.')
            ->line("**À régler : {$amount} DA**");

        foreach (CommissionPayment::methods() as $m) {
            $mail->line("**{$m['label']}** - {$m['detail']}");
        }

        return $mail->line('Votre compte sera réactivé dès que votre paiement sera enregistré. Si vous avez déjà payé, contactez-nous.')
            ->action('Ouvrir mon espace', url('/loueur'))
            ->salutation("L'équipe ResaDZ");
    }
}
