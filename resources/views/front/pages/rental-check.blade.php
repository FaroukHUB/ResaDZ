@extends('front.layouts.app')

@section('title', 'Votre location - ResaDZ')

@section('content')
<section style="max-width:560px;margin:0 auto;padding:72px 20px 96px;text-align:center;">
    <p style="color:#6b7280;">{{ $booking->vehicle?->full_name }}, du {{ $booking->start_date->format('d/m/Y') }} au {{ $booking->end_date->format('d/m/Y') }}</p>

    @if($booking->client_took_place === null)
        <h1 style="font-size:32px;line-height:1.2;font-weight:800;color:#0a0a0a;margin:12px 0 28px;">Votre location a-t-elle bien eu lieu ?</h1>
        <form method="POST" action="{{ route('booking.verify.store', $booking->confirmation_token) }}" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
            @csrf
            <button name="answer" value="yes" style="min-width:200px;padding:16px 24px;border-radius:12px;background:#15803d;color:#fff;font-weight:700;">Oui, elle a eu lieu</button>
            <button name="answer" value="no" style="min-width:200px;padding:16px 24px;border-radius:12px;background:#fff;color:#0a0a0a;border:1px solid #d1d5db;font-weight:700;">Non</button>
        </form>
    @else
        <h1 style="font-size:32px;line-height:1.2;font-weight:800;color:#0a0a0a;margin:12px 0;">Merci pour votre réponse</h1>
        <p style="color:#4b5563;">Elle a bien été enregistrée.</p>
    @endif
</section>
@endsection
