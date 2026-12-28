<?php

namespace App\Models;

use App\Traits\HasWebpImages;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Setting;
use Illuminate\Support\Str;

class Vehicle extends Model
{
    use HasFactory, SoftDeletes, HasWebpImages;

    const AVAILABLE_FEATURES = [
        'air_conditioning' => ['label' => 'Climatisation', 'icon' => '❄️'],
        'onboard_computer' => ['label' => 'Ordinateur de bord', 'icon' => '🖥️'],
        'carplay' => ['label' => 'Apple CarPlay / Android Auto', 'icon' => '📱'],
        'cruise_control' => ['label' => 'Régulateur de vitesse', 'icon' => '🚀'],
        'bluetooth' => ['label' => 'Bluetooth', 'icon' => '🔵'],
        'rear_camera' => ['label' => 'Caméra de recul', 'icon' => '📷'],
        'parking_sensors' => ['label' => 'Radar de stationnement', 'icon' => '📡'],
        'gps' => ['label' => 'GPS intégré', 'icon' => '🗺️'],
        'heated_seats' => ['label' => 'Sièges chauffants', 'icon' => '🔥'],
        'sunroof' => ['label' => 'Toit ouvrant', 'icon' => '☀️'],
        'electric_windows' => ['label' => 'Vitres électriques', 'icon' => '🪟'],
        'central_locking' => ['label' => 'Verrouillage centralisé', 'icon' => '🔒'],
        'dashcam' => ['label' => 'Dashcam', 'icon' => '🎥'],
        'usb_port' => ['label' => 'Port USB', 'icon' => '🔌'],
        'start_stop' => ['label' => 'Start & Stop', 'icon' => '⏯️'],
        'keyless_entry' => ['label' => 'Démarrage sans clé', 'icon' => '🔑'],
        'abs_esp' => ['label' => 'ABS / ESP', 'icon' => '🛡️'],
        'led_lights' => ['label' => 'Phares LED', 'icon' => '💡'],
    ];

    /**
     * Image fields to convert to WebP
     */
    public function getWebpImageFields(): array
    {
        return ['image'];
    }

    protected $fillable = [
        'loueur_id',
        'brand_id',
        'category_id',
        'model',
        'full_name',
        'slug',
        'price_per_day',
        'price_per_day_eur',
        'price_per_week',
        'price_per_month',
        'pricing',
        'degressive_pricing',
        'deposit_amount',
        'deposit_amount_eur',
        'deposit_currency',
        'available_options',
        'vehicle_badges',
        'vehicle_options',
        'fuel_return_fee',
        'wash_return_fee',
        'transmission',
        'fuel_type',
        'has_air_conditioning',
        'seats',
        'doors',
        'luggage_capacity',
        'year',
        'mileage',
        'mileage_limit_per_day',
        'extra_mileage_fee',
        'color',
        'features',
        'image',
        'gallery',
        'max_gallery_images',
        'status',
        'is_featured',
        'is_in_selection',
        'selection_order',
        'is_active',
        'available_from',
        'available_until',
        'min_rental_days',
        'max_rental_days',
        'meta_title',
        'meta_description',
        'sort_order',
    ];

    protected $casts = [
        'price_per_day' => 'decimal:2',
        'price_per_day_eur' => 'decimal:2',
        'price_per_week' => 'decimal:2',
        'price_per_month' => 'decimal:2',
        'pricing' => 'array',
        'degressive_pricing' => 'array',
        'deposit_amount' => 'decimal:2',
        'deposit_amount_eur' => 'decimal:2',
        'available_options' => 'array',
        'vehicle_badges' => 'array',
        'vehicle_options' => 'array',
        'features' => 'array',
        'mileage_limit_per_day' => 'integer',
        'has_air_conditioning' => 'boolean',
        'extra_mileage_fee' => 'decimal:2',
        'gallery' => 'array',
        'is_featured' => 'boolean',
        'is_in_selection' => 'boolean',
        'is_active' => 'boolean',
        'available_from' => 'date',
        'available_until' => 'date',
        'min_rental_days' => 'integer',
        'max_rental_days' => 'integer',
    ];

    public function hasLockedBookings(): bool
    {
        return Booking::where('vehicle_id', $this->id)
            ->where('commission_amount', '>', 0)
            ->whereNotIn('status', ['pending', 'expired'])
            ->exists();
    }

    protected static function boot()
    {
        parent::boot();

        // Supprimer un vehicule efface ses reservations en base : le loueur ne
        // peut pas le faire tant qu'elles portent une commission.
        static::deleting(function ($vehicle) {
            if (Booking::actingAsProvider() && $vehicle->hasLockedBookings()) {
                return false;
            }
        });


        static::creating(function ($vehicle) {
            if (empty($vehicle->slug)) {
                $baseSlug = Str::slug($vehicle->full_name);
                $slug = $baseSlug;
                $i = 1;
                while (static::withTrashed()->where('slug', $slug)->exists()) {
                    $slug = $baseSlug . '-' . $i++;
                }
                $vehicle->slug = $slug;
            }
        });
    }

    // Relations
    public function loueur(): BelongsTo
    {
        return $this->belongsTo(Loueur::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(Availability::class);
    }

    /**
     * Returns the display image: custom upload or template fallback
     */
    /**
     * Visuel studio correspondant (marque + modele + couleur), s'il existe.
     * Resolu a chaque affichage : un visuel cree plus tard s'applique
     * retroactivement a tous les vehicules qui correspondent.
     */
    public function getStudioImageAttribute(): ?string
    {
        if (!$this->brand_id || !$this->model || !$this->color) {
            return null;
        }

        try {
            $base = VehicleTemplate::where('brand_id', $this->brand_id)
                ->whereRaw('LOWER(model_name) = ?', [strtolower($this->model)])
                ->where('color', $this->color)
                ->where('is_active', true);

            // Annee du vehicule : on extrait les 4 chiffres, ce qui tolere
            // les saisies libres du type "fin 2018" ou "2019/2020".
            $year = null;
            if (preg_match('/(19|20)\d{2}/', (string) $this->year, $m)) {
                $year = (int) $m[0];
            }

            if ($year) {
                // Visuel dont la plage couvre l'annee ; le plus precis passe
                // devant le visuel generique (sans plage).
                $match = (clone $base)
                    ->where(fn ($q) => $q->whereNull('year_from')->orWhere('year_from', '<=', $year))
                    ->where(fn ($q) => $q->whereNull('year_to')->orWhere('year_to', '>=', $year))
                    ->orderByRaw('CASE WHEN year_from IS NULL AND year_to IS NULL THEN 1 ELSE 0 END')
                    ->value('image_path');

                if ($match) {
                    return $match;
                }
            }

            // Pas d'annee exploitable, ou aucune plage ne correspond :
            // on retombe sur le visuel generique s'il existe.
            return $base
                ->orderByRaw('CASE WHEN year_from IS NULL AND year_to IS NULL THEN 0 ELSE 1 END')
                ->value('image_path');
        } catch (\Exception $e) {
            // Table ou colonnes absentes (migrations non jouees)
            return null;
        }
    }

    /**
     * Image principale affichee.
     * Par defaut : la photo du loueur prime, le visuel studio sert de secours.
     * Si le reglage 'studio_visual_priority' est actif : le visuel studio passe
     * devant et la photo du loueur bascule en galerie (voir display_gallery).
     */
    public function getDisplayImageAttribute(): ?string
    {
        $studioPriority = (bool) Setting::get('studio_visual_priority', false);

        // Sans priorite studio, la photo du loueur l'emporte de toute facon :
        // inutile d'interroger vehicle_templates quand elle existe. Le resultat
        // est identique a la logique ci-dessous, sans la requete.
        if (! $studioPriority && $this->image) {
            return $this->image;
        }

        $studio = $this->studio_image;

        if ($studio && $studioPriority) {
            return $studio;
        }

        return $this->image ?: $studio;
    }

    /**
     * Galerie affichee. Quand le visuel studio occupe la place principale,
     * la photo du loueur est replacee en tete de galerie : rien n'est perdu,
     * le client voit le vrai vehicule en un clic.
     */
    public function getDisplayGalleryAttribute(): array
    {
        $gallery = is_array($this->gallery) ? $this->gallery : [];

        if ($this->image && $this->display_image !== $this->image) {
            array_unshift($gallery, $this->image);
        }

        return array_values(array_unique(array_filter($gallery)));
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(VehicleOffer::class);
    }

    public function boosts(): HasMany
    {
        return $this->hasMany(VehicleBoost::class);
    }

    public function seasonalRates(): HasMany
    {
        return $this->hasMany(SeasonalRate::class);
    }

    /**
     * Get the active boost for this vehicle.
     */
    public function getActiveBoostAttribute(): ?VehicleBoost
    {
        return $this->boosts()
            ->where('status', 'active')
            ->where('ends_at', '>=', now())
            ->first();
    }

    /**
     * Get active features with labels and icons.
     */
    public function getActiveFeatures(): array
    {
        $features = $this->features ?? [];
        $active = [];

        // Legacy: migrate has_air_conditioning to features
        if ($this->has_air_conditioning && empty($features['air_conditioning'])) {
            $features['air_conditioning'] = true;
        }

        foreach (self::AVAILABLE_FEATURES as $key => $meta) {
            if (!empty($features[$key])) {
                $active[] = ['key' => $key, 'label' => $meta['label'], 'icon' => $meta['icon']];
            }
        }

        return $active;
    }

    /**
     * Check if this vehicle is currently boosted.
     */
    public function getIsBoostedAttribute(): bool
    {
        return $this->boosts()
            ->where('status', 'active')
            ->where('ends_at', '>=', now())
            ->exists();
    }

    /**
     * Get the currently active offer for this vehicle.
     */
    public function getActiveOfferAttribute(): ?VehicleOffer
    {
        return $this->offers()
            ->where('is_active', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->first();
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Restreint aux vehicules dont le loueur a ete valide par un administrateur.
     * Utilise uniquement sur le front public : les panels loueur et admin
     * doivent continuer a voir les vehicules des comptes en attente.
     */
    public function scopeFromApprovedLoueur($query)
    {
        return $query->whereHas('loueur', fn ($q) => $q->where('is_approved', true));
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeInSelection($query)
    {
        return $query->where('is_in_selection', true)
            ->orderBy('selection_order')
            ->orderBy('created_at', 'desc');
    }

    public function scopeByCategory($query, $categorySlug)
    {
        return $query->whereHas('category', function ($q) use ($categorySlug) {
            $q->where('slug', $categorySlug);
        });
    }

    public function scopeByBrand($query, $brandSlug)
    {
        return $query->whereHas('brand', function ($q) use ($brandSlug) {
            $q->where('slug', $brandSlug);
        });
    }

    public function scopeForLoueur($query, int $loueurId)
    {
        return $query->where('loueur_id', $loueurId);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('full_name');
    }

    /**
     * Get badges configured for this vehicle.
     */
    public function getBadges(): array
    {
        $badges = [];
        $config = $this->vehicle_badges ?? [];

        if (!empty($config['badge_insurance'])) {
            $badges[] = ['icon' => 'check', 'text' => 'Assurance incluse', 'color' => 'green'];
        }
        if (!empty($config['badge_delivery'])) {
            $minDays = $config['free_delivery_min_days'] ?? null;
            $text = $minDays ? "Livraison offerte à partir de {$minDays} jours" : 'Livraison offerte';
            $badges[] = ['icon' => 'truck', 'text' => $text, 'color' => 'blue'];
        }
        if (!empty($config['badge_degressive'])) {
            $badges[] = ['icon' => 'arrow-down', 'text' => 'Prix dégressif selon la durée', 'color' => 'amber'];
        }
        if (!empty($config['badge_airport'])) {
            $badges[] = ['icon' => 'plane', 'text' => 'Livraison aéroport', 'color' => 'blue'];
        }
        if (!empty($config['badge_km_unlimited'])) {
            $badges[] = ['icon' => 'infinity', 'text' => 'Kilométrage illimité', 'color' => 'green'];
        }

        $customBadges = $config['custom_badges'] ?? [];
        if (is_array($customBadges)) {
            foreach ($customBadges as $custom) {
                if (!empty($custom['text'])) {
                    $badges[] = ['icon' => 'star', 'text' => $custom['text'], 'color' => 'amber'];
                }
            }
        }

        return $badges;
    }

    /**
     * Get rental options configured for this vehicle.
     */
    public function getRentalOptions(): array
    {
        return $this->vehicle_options ?? [];
    }

    // Calculer le prix selon la durée avec prix dégressif et commission
    public function calculatePrice(int $days, string $currency = 'DZD'): array
    {
        $pricePerDay = $currency === 'EUR'
            ? ($this->price_per_day_eur ?? 0)
            : $this->price_per_day;

        // Chercher le prix dégressif applicable
        if ($this->degressive_pricing && is_array($this->degressive_pricing)) {
            // Trier par from_days descendant pour prendre le meilleur palier
            $tiers = collect($this->degressive_pricing)
                ->filter(fn($tier) => isset($tier['from_days']) && $days >= $tier['from_days'])
                ->sortByDesc('from_days')
                ->first();

            if ($tiers) {
                $pricePerDay = $currency === 'EUR'
                    ? ($tiers['price_per_day_eur'] ?? $pricePerDay)
                    : ($tiers['price_per_day'] ?? $pricePerDay);
            }
        }

        // Prix du loueur (ce qu'il affiche)
        $loueurGrossTotal = $pricePerDay * $days;

        // Commission ResaDZ - taux dégressif selon durée
        // 1-10 jours: 8%, +10 jours: 6%
        $commissionRate = $this->getCommissionRate($days);
        $loueurCommissionTotal = round($loueurGrossTotal * $commissionRate / 100, 2);
        $loueurCommissionPerDay = round($loueurCommissionTotal / $days, 2);

        // Ce que le loueur reçoit réellement
        $loueurNetTotal = $loueurGrossTotal - $loueurCommissionTotal;

        // Pas de frais de service client (nouveau modèle 2026)
        $clientServiceFeePerDay = 0;
        $clientServiceFeeTotal = 0;

        // Prix affiché au client = prix loueur (pas de frais supplémentaires)
        $clientTotal = $loueurGrossTotal;

        return [
            'price_per_day_loueur' => $pricePerDay,
            'price_per_day_client' => $pricePerDay, // Même prix pour le client
            'loueur_gross_total' => $loueurGrossTotal,
            'loueur_commission_per_day' => $loueurCommissionPerDay,
            'loueur_commission_total' => $loueurCommissionTotal,
            'loueur_commission_rate' => $commissionRate,
            'loueur_net_total' => $loueurNetTotal,
            'client_service_fee_per_day' => 0,
            'client_service_fee_total' => 0,
            'client_total' => $clientTotal,
            'days' => $days,
            'currency' => $currency,
        ];
    }

    /**
     * Get commission rate based on rental duration (degressive rates).
     * 1-10 days = 8%, 11+ days = 6%
     */
    public function getCommissionRate(int $days): float
    {
        $rate1to10 = (float) Setting::get('commission_rate_1_to_10_days', 8);
        $rate11plus = (float) Setting::get('commission_rate_11_plus_days', 6);

        if ($days > 10) {
            return $rate11plus;
        }
        return $rate1to10;
    }

    // Prix affiché au client (pas de frais de service - nouveau modèle 2026)
    public function getClientPricePerDay(string $currency = 'DZD'): float
    {
        // Le client paie exactement le prix affiché par le loueur, sans frais supplémentaires
        return $currency === 'EUR'
            ? ($this->price_per_day_eur ?? 0)
            : $this->price_per_day;
    }

    // Helpers
    public function isAvailable(): bool
    {
        return $this->status === 'available' && $this->is_active;
    }

    public function getFormattedPriceAttribute(): string
    {
        $clientPrice = $this->getClientPricePerDay('DZD');
        return number_format($clientPrice, 0, ',', ' ') . ' DA';
    }

    public function getFormattedPriceEurAttribute(): string
    {
        if (!$this->price_per_day_eur) {
            return '';
        }
        return number_format($this->price_per_day_eur, 0, ',', ' ') . ' €';
    }

    public function isAvailableForDates($startDate, $endDate): bool
    {
        $start = \Carbon\Carbon::parse($startDate);
        $end = \Carbon\Carbon::parse($endDate);

        // Vérifier available_from / available_until
        if ($this->available_from && $start->lt($this->available_from)) {
            return false;
        }
        if ($this->available_until && $end->gt($this->available_until)) {
            return false;
        }

        // Vérifier s'il n'y a pas de blocage sur ces dates
        $hasBlocking = $this->availabilities()
            ->where(function ($query) use ($startDate, $endDate) {
                $query->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($q) use ($startDate, $endDate) {
                        $q->where('start_date', '<=', $startDate)
                          ->where('end_date', '>=', $endDate);
                    });
            })
            ->exists();

        return !$hasBlocking && $this->isAvailable();
    }
}
