<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\RentalCheckNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class VerifyRentals extends Command
{
    protected $signature = 'bookings:verify-rentals';

    protected $description = 'Demande au client et au loueur si la location a bien eu lieu';

    public function handle(): int
    {
        // Fenetre courte : a la mise en service, on n'ecrit pas aux anciens clients
        $bookings = Booking::with(['loueur.user', 'vehicle'])
            ->where('commission_amount', '>', 0)
            ->whereIn('status', ['confirmed', 'active', 'returning', 'completed'])
            ->whereNull('verification_sent_at')
            ->whereBetween('end_date', [now()->subDays(4), now()])
            ->get();

        foreach ($bookings as $booking) {
            if ($booking->client_email && $booking->client_took_place === null) {
                $this->safely($booking, fn () => Notification::route('mail', $booking->client_email)
                    ->notify(new RentalCheckNotification($booking, 'client')));
            }
            if ($booking->took_place === null && $booking->loueur) {
                $this->safely($booking, fn () => $booking->loueur->notify(new RentalCheckNotification($booking, 'loueur')));
            }
            $booking->update(['verification_sent_at' => now()]);
        }

        $this->info($bookings->count() . ' location(s) a verifier');

        return self::SUCCESS;
    }

    private function safely(Booking $booking, callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $e) {
            Log::warning("Verification {$booking->reference} : " . $e->getMessage());
        }
    }
}
