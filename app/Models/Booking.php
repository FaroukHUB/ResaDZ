<?php

namespace App\Models;

use App\Support\VehiclePricing;
use App\Traits\HasCommission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Booking extends Model
{
    use HasFactory, HasCommission;

    protected $fillable = [
        'reference',
        'confirmation_token',
        'loueur_id',
        'vehicle_id',
        'client_id',
        'start_date',
        'end_date',
        'total_days',
        'pickup_zone_id',
        'return_zone_id',
        'pickup_address',
        'custom_pickup_location',
        'pickup_time',
        'return_address',
        'custom_return_location',
        'return_time',
        'pickup_notes',
        'return_notes',
        'base_price',
        'duration_discount',
        'season_surcharge',
        'options_total',
        'delivery_fee',
        'return_fee',
        'custom_delivery_fee',
        'custom_return_fee',
        'extra_fees',
        'discount_amount',
        'total_price',
        'total_price_eur',
        'commission_amount',
        'commission_rate',
        'commission_tier',
        'client_service_fee',
        'commission_paid',
        'commission_paid_at',
        'commission_amount_dzd',
        'invoice_id',
        'took_place',
        'took_place_by',
        'took_place_at',
        'client_took_place',
        'client_answered_at',
        'verification_sent_at',
        'currency',
        'selected_options',
        'deposit_amount',
        'deposit_amount_eur',
        'deposit_currency',
        'deposit_status',
        'deposit_notes',
        'advance_amount',
        'advance_amount_eur',
        'advance_status',
        'advance_payment_method',
        'advance_paid_at',
        'advance_expires_at',
        'amount_paid',
        'amount_remaining',
        'payment_method',
        'payment_status',
        'client_name',
        'client_phone',
        'client_email',
        'client_whatsapp',
        'client_id_document',
        'client_license_front',
        'client_license_back',
        'client_selfie',
        'photos_before',
        'photos_after',
        'condition_notes_before',
        'condition_notes_after',
        'mileage_start',
        'mileage_end',
        'fuel_level_start',
        'fuel_level_end',
        'contract_signed_at',
        'contract_signature',
        'contract_pdf',
        'confirmed_by_loueur_at',
        'status',
        'cancellation_reason',
        'cancelled_at',
        'cancelled_by',
        'client_reviewed',
        'loueur_reviewed',
        'internal_notes',
    ];

    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'selected_options' => 'array',
        'photos_before' => 'array',
        'photos_after' => 'array',
        'advance_paid_at' => 'datetime',
        'advance_expires_at' => 'datetime',
        'contract_signed_at' => 'datetime',
        'confirmed_by_loueur_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'client_reviewed' => 'boolean',
        'loueur_reviewed' => 'boolean',
        'base_price' => 'decimal:2',
        'duration_discount' => 'decimal:2',
        'season_surcharge' => 'decimal:2',
        'options_total' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'return_fee' => 'decimal:2',
        'custom_delivery_fee' => 'decimal:2',
        'custom_return_fee' => 'decimal:2',
        'extra_fees' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_price' => 'decimal:2',
        'total_price_eur' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'commission_paid' => 'boolean',
        'commission_amount_dzd' => 'decimal:2',
        'took_place_at' => 'datetime',
        'client_took_place' => 'boolean',
        'client_answered_at' => 'datetime',
        'verification_sent_at' => 'datetime',
        'commission_paid_at' => 'date',
        'deposit_amount' => 'decimal:2',
        'deposit_amount_eur' => 'decimal:2',
        'advance_amount' => 'decimal:2',
        'advance_amount_eur' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'amount_remaining' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($booking) {
            if (empty($booking->reference)) {
                $prefix = Setting::get('booking_reference_prefix', 'RES');
                $booking->reference = $prefix . '-' . strtoupper(Str::random(8));
            }
            if (empty($booking->confirmation_token)) {
                $booking->confirmation_token = Str::random(64);
            }

        });

        static::saving(function ($booking) {
            // Commission figee en dinars. Changer la devise apres coup ne la modifie pas.
            if (! $booking->exists || $booking->isDirty('commission_amount')) {
                $amount = (float) $booking->commission_amount;
                $booking->commission_amount_dzd = $booking->currency === 'EUR'
                    ? round($amount * VehiclePricing::rate(), 2)
                    : $amount;
            }
        });

        static::updating(function ($booking) {
            $booking->recordProviderDeclaration();

            // Créer une transaction d'entrée automatique quand le statut passe à "completed"
            if ($booking->isDirty('status') && $booking->status === 'completed') {
                $booking->createIncomeTransaction();
            }
        });
    }

    /**
     * Create an automatic income transaction when booking is completed.
     */
    public function createIncomeTransaction(): void
    {
        // Vérifier qu'une transaction n'existe pas déjà pour cette réservation
        $exists = Transaction::where('booking_id', $this->id)
            ->where('type', 'income')
            ->exists();

        if ($exists) {
            return;
        }

        Transaction::create([
            'loueur_id' => $this->loueur_id,
            'type' => 'income',
            'booking_id' => $this->id,
            'vehicle_id' => $this->vehicle_id,
            'description' => 'Location ' . ($this->vehicle?->full_name ?? 'Véhicule') . ' - ' . $this->client_name,
            'amount' => $this->total_price,
            'currency' => $this->currency ?? 'DZD',
            'payment_method' => $this->payment_method ?? 'cash',
            'transaction_date' => now(),
            'status' => 'completed',
        ]);
    }

    /**
     * Garde la trace de ce que le loueur declare en changeant le statut.
     */
    protected function recordProviderDeclaration(): void
    {
        if (! $this->isDirty('status') || ! self::actingAsProvider()) {
            return;
        }

        $before = $this->getOriginal('status');

        if ($before === 'pending' && in_array($this->status, ['confirmed', 'active', 'completed'], true)) {
            $this->confirmed_by_loueur_at ??= now();
        }

        if ($this->status === 'completed') {
            $this->confirmed_by_loueur_at ??= now();
            $this->fill(['took_place' => 'yes', 'took_place_by' => 'loueur', 'took_place_at' => now()]);
        }

        // Annuler une location deja commencee ne fait pas disparaitre la
        // commission : elle passe dans les locations a verifier par l'admin.
        $started = $this->getOriginal('start_date')?->isPast();
        if ($started && $this->commissionLocked() && in_array($this->status, ['pending', 'cancelled', 'expired'], true)) {
            $this->fill(['took_place' => 'no', 'took_place_by' => 'loueur', 'took_place_at' => now()]);
        }
    }

    /** L'admin tranche : sa decision prime sur celles du loueur et du client. */
    public function adminVerify(bool $tookPlace): void
    {
        $data = ['took_place' => $tookPlace ? 'yes' : 'no', 'took_place_by' => 'admin', 'took_place_at' => now()];

        if ($tookPlace) {
            $data['confirmed_by_loueur_at'] = $this->confirmed_by_loueur_at ?? now();
            $data['status'] = 'completed';
        }

        $this->update($data);
    }

    public static function commissionColumn(): string
    {
        return 'commission_amount_dzd';
    }

    public function scopeCommissionCertain(Builder $query): Builder
    {
        return $query->where('commission_amount', '>', 0)
            ->whereNotNull('confirmed_by_loueur_at')
            ->where('took_place', 'yes')
            ->where(fn ($q) => $q->where('took_place_by', 'admin')
                ->orWhereNull('client_took_place')
                ->orWhere('client_took_place', true));
    }

    public function scopeCommissionBillable(Builder $query): Builder
    {
        return $query->commissionCertain()
            ->whereNull('invoice_id')
            ->where('commission_paid', false)
            // 3 jours laisses au client pour signaler un probleme
            ->where(fn ($q) => $q->where('took_place_by', 'admin')
                ->orWhere('client_took_place', true)
                ->orWhere('took_place_at', '<=', now()->subDays(3)));
    }

    /** Locations passees dont on ne sait pas encore si elles ont eu lieu. */
    public function scopeCommissionToCheck(Builder $query): Builder
    {
        return $query->where('commission_amount', '>', 0)
            ->where('commission_paid', false)
            ->whereNull('invoice_id')
            ->where(fn ($q) => $q->where('end_date', '<', now())->orWhereNotNull('took_place'))
            ->where(fn ($q) => $q->whereIn('status', ['confirmed', 'active', 'returning', 'completed', 'dispute'])
                ->orWhereNotNull('took_place'))
            ->where(fn ($q) => $q
                ->whereNull('took_place')
                // validation du loueur absente
                ->orWhere(fn ($y) => $y->where('took_place', 'yes')->whereNull('confirmed_by_loueur_at'))
                // loueur oui, client non
                ->orWhere(fn ($y) => $y->where('took_place', 'yes')->where('took_place_by', 'loueur')->where('client_took_place', false))
                // loueur non, sauf si le client dit non aussi
                ->orWhere(fn ($n) => $n->where('took_place', 'no')->where('took_place_by', 'loueur')
                    ->where(fn ($c) => $c->whereNull('client_took_place')->orWhere('client_took_place', true))));
    }

    /** Locations acceptees, pas encore terminees. */
    public function scopeCommissionUpcoming(Builder $query): Builder
    {
        return $query->where('commission_amount', '>', 0)
            ->where('commission_paid', false)
            ->whereNull('invoice_id')
            ->whereNull('took_place')
            ->whereIn('status', ['confirmed', 'active', 'returning'])
            ->where('end_date', '>=', now());
    }

    /**
     * Mark commission as paid.
     */
    public function markCommissionPaid(): void
    {
        $this->update([
            'commission_paid' => true,
            'commission_paid_at' => now(),
        ]);
    }

    // Relations
    public function loueur(): BelongsTo
    {
        return $this->belongsTo(Loueur::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function pickupZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'pickup_zone_id');
    }

    public function returnZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'return_zone_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function conversation()
    {
        return $this->hasOne(BookingConversation::class);
    }

    // Helpers
    public function getClientDisplayName(): string
    {
        if ($this->client) {
            return $this->client->name;
        }
        return $this->client_name ?? 'Client inconnu';
    }

    public function isExpired(): bool
    {
        return $this->status === 'pending'
            && $this->advance_expires_at
            && $this->advance_expires_at->isPast();
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'confirmed']);
    }

    /**
     * Les coordonnees du client sont-elles visibles par le loueur ?
     * Elles restent masquees tant que la demande n'a pas ete acceptee.
     * Un enregistrement inexistant (creation manuelle par le loueur) reste
     * saisissable normalement.
     */
    public function contactsVisibleToProvider(): bool
    {
        return $this->exists && $this->status !== 'pending';
    }

    public function getFormattedTotal(): string
    {
        $symbol = $this->currency === 'EUR' ? '€' : 'DA';
        return number_format($this->total_price, 0, ',', ' ') . ' ' . $symbol;
    }

    /**
     * Get the formatted total in EUR (from stored value, not converted).
     */
    public function getFormattedTotalEur(): string
    {
        if (!$this->total_price_eur || $this->total_price_eur <= 0) {
            return '';
        }
        return number_format($this->total_price_eur, 0, ',', ' ') . ' €';
    }

    /**
     * Get the formatted advance amount in EUR (from stored value, not converted).
     */
    public function getFormattedAdvanceEur(): string
    {
        if (!$this->advance_amount_eur || $this->advance_amount_eur <= 0) {
            return '';
        }
        return number_format($this->advance_amount_eur, 0, ',', ' ') . ' €';
    }

    /**
     * Get the formatted deposit amount in EUR (from stored value, not converted).
     */
    public function getFormattedDepositEur(): string
    {
        if (!$this->deposit_amount_eur || $this->deposit_amount_eur <= 0) {
            return '';
        }
        return number_format($this->deposit_amount_eur, 0, ',', ' ') . ' €';
    }

    /**
     * Check if EUR amounts are available.
     */
    public function hasEurPrices(): bool
    {
        return $this->total_price_eur > 0 || $this->deposit_amount_eur > 0 || $this->advance_amount_eur > 0;
    }

    public function getConfirmationUrl(): string
    {
        return route('booking.client-confirmation', $this->confirmation_token);
    }

    public function isConfirmedByLoueur(): bool
    {
        return $this->confirmed_by_loueur_at !== null;
    }

    // Scopes
    public function scopeForLoueur($query, int $loueurId)
    {
        return $query->where('loueur_id', $loueurId);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeConfirmed($query)
    {
        return $query->where('status', 'confirmed');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeUpcoming($query)
    {
        return $query->whereIn('status', ['confirmed'])
            ->where('start_date', '>=', now());
    }
}
