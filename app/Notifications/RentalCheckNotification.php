<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RentalCheckNotification extends Notification
{
    public function __construct(public Booking $booking, public string $audience) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $vehicle = $b->vehicle?->full_name ?? 'le véhicule';
        $dates = "du {$b->start_date->format('d/m/Y')} au {$b->end_date->format('d/m/Y')}";
        $mail = (new MailMessage)->salutation("L'équipe ResaDZ");

        if ($this->audience === 'client') {
            return $mail->subject("Votre location a-t-elle bien eu lieu ? ({$b->reference})")
                ->greeting("Salam {$b->client_name},")
                ->line("Vous aviez réservé {$vehicle} {$dates}.")
                ->line('Pouvez-vous nous dire si la location a bien eu lieu ? Un clic suffit.')
                ->action('Répondre', route('booking.verify', $b->confirmation_token));
        }

        return $mail->subject("Location {$b->reference} : a-t-elle eu lieu ?")
            ->greeting("Salam {$b->loueur->company_name},")
            ->line("La location de {$vehicle} {$dates} est arrivée à sa date de fin.")
            ->line('Dans « Mes Réservations », cliquez sur « Terminer » si elle a eu lieu, ou sur « N\'a pas eu lieu » dans le cas contraire.')
            ->action('Ouvrir mes réservations', url('/loueur/bookings'));
    }
}
