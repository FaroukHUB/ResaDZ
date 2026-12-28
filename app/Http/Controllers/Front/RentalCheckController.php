<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;

/**
 * Le client confirme que la location a eu lieu. La reponse passe par un POST :
 * les messageries ouvrent parfois les liens toutes seules.
 */
class RentalCheckController extends Controller
{
    public function show(string $token)
    {
        return view('front.pages.rental-check', ['booking' => $this->find($token)]);
    }

    public function store(Request $request, string $token)
    {
        $data = $request->validate(['answer' => 'required|in:yes,no']);
        $booking = $this->find($token);

        if ($booking->client_took_place === null) {
            $booking->update([
                'client_took_place' => $data['answer'] === 'yes',
                'client_answered_at' => now(),
            ]);
        }

        return redirect()->route('booking.verify', $token);
    }

    private function find(string $token): Booking
    {
        return Booking::with('vehicle')
            ->where('confirmation_token', $token)
            ->where('start_date', '<=', now())
            ->firstOrFail();
    }
}
