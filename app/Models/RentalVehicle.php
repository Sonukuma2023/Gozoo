<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RentalVehicle extends Model
{
    use SoftDeletes;

    public const TYPE_BIKE = 'bike';
    public const TYPE_CAR = 'car';

    public const APPROVAL_PENDING = 'pending';
    public const APPROVAL_APPROVED = 'approved';
    public const APPROVAL_REJECTED = 'rejected';
    public const APPROVAL_SUSPENDED = 'suspended';

    protected $fillable = [
        'owner_id',
        'vehicle_type',
        'brand',
        'model',
        'year',
        'registration_number',
        'fuel_type',
        'transmission',
        'color',
        'seats',
        'ac',
        'engine_cc',
        'mileage',
        'hourly_price',
        'daily_price',
        'security_deposit',
        'minimum_rental_hours',
        'minimum_rental_days',
        'maximum_rental_days',
        'late_fee_per_hour',
        'city',
        'pickup_address',
        'latitude',
        'longitude',
        'description',
        'approval_status',
        'admin_note',
        'is_active',
        'rating_avg',
        'total_reviews',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'seats' => 'integer',
            'ac' => 'boolean',
            'engine_cc' => 'integer',
            'hourly_price' => 'float',
            'daily_price' => 'float',
            'security_deposit' => 'float',
            'minimum_rental_hours' => 'integer',
            'minimum_rental_days' => 'integer',
            'maximum_rental_days' => 'integer',
            'late_fee_per_hour' => 'float',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_active' => 'boolean',
            'rating_avg' => 'float',
            'total_reviews' => 'integer',
        ];
    }

    public function isPubliclyBookable(?Carbon $asOf = null): bool
    {
        if ($this->approval_status !== self::APPROVAL_APPROVED || ! $this->is_active) {
            return false;
        }
        if (! $this->owner || ! $this->owner->isVerifiedAndActive()) {
            return false;
        }

        return $this->hasValidComplianceDocuments($asOf);
    }

    public function hasValidComplianceDocuments(?Carbon $asOf = null): bool
    {
        $asOf = $asOf ?? now()->startOfDay();
        $required = RentalSetting::current()->required_compliance_documents ?? ['rc', 'insurance', 'self_drive_permit'];
        $docs = $this->relationLoaded('documents') ? $this->documents : $this->documents()->get();

        foreach ($required as $reqType) {
            $doc = $docs->firstWhere('document_type', $reqType);
            if (! $doc || $doc->verification_status !== 'verified') {
                return false;
            }
            if ($doc->expiry_date && Carbon::parse($doc->expiry_date)->lt($asOf)) {
                return false;
            }
        }

        return true;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(RentalOwner::class, 'owner_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(RentalVehicleImage::class, 'vehicle_id')->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(RentalVehicleDocument::class, 'vehicle_id');
    }

    public function features(): HasMany
    {
        return $this->hasMany(RentalVehicleFeature::class, 'vehicle_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(RentalBooking::class, 'vehicle_id');
    }

    public function availabilityBlocks(): HasMany
    {
        return $this->hasMany(RentalAvailabilityBlock::class, 'vehicle_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(RentalReview::class, 'vehicle_id')->latest();
    }
}
