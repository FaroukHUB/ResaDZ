<?php

namespace App\Traits;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Regles communes aux locations, transferts et livraisons.
 *
 * Certaine   : la prestation a ete validee puis effectuee.
 * Due        : certaine ou deja facturee, et pas encore payee.
 * Facturable : certaine, pas encore facturee, delai de verification passe.
 */
trait HasCommission
{
    abstract public function scopeCommissionCertain(Builder $query): Builder;

    abstract public function scopeCommissionBillable(Builder $query): Builder;

    /** Colonne contenant la commission en dinars. */
    public static function commissionColumn(): string
    {
        return 'commission_amount';
    }

    public static function bootHasCommission(): void
    {
        static::deleting(function ($record) {
            if (self::actingAsProvider() && $record->commissionLocked()) {
                return false;
            }
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function scopeCommissionDue(Builder $query): Builder
    {
        return $query->where('commission_paid', false)
            ->where('commission_amount', '>', 0)
            ->where(fn ($q) => $q->whereNotNull('invoice_id')->orWhere(fn ($c) => $c->commissionCertain()));
    }

    /** Une prestation acceptee qui porte une commission ne s'efface pas. */
    public function commissionLocked(): bool
    {
        return (float) $this->commission_amount > 0
            && ! in_array($this->getOriginal('status') ?? $this->status, ['pending', 'expired'], true);
    }

    public static function actingAsProvider(): bool
    {
        return Auth::user()?->role === 'loueur';
    }
}
