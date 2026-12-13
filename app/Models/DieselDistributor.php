<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DieselDistributor extends Model
{
    public const VERIFICATION_PENDING = 'pending';
    public const VERIFICATION_APPROVED = 'approved';
    public const VERIFICATION_REJECTED = 'rejected';

    protected $fillable = [
        'user_id',
        'company_name',
        'owner_name',
        'distributor_name',
        'mobile_number',
        'email',
        'gst_number',
        'petroleum_licence_number',
        'petroleum_licence_details',
        'business_address',
        'service_areas',
        'authorized_supply_details',
        'tank_capacity_liters',
        'available_stock_liters',
        'per_liter_price',
        'bulk_per_liter_price',
        'delivery_vehicles_summary',
        'bank_account_holder',
        'bank_name',
        'bank_account_number',
        'bank_ifsc',
        'upi_id',
        'driving_license',
        'location',
        'location_lat',
        'location_lng',
        'verification_status',
        'admin_verification_note',
        'verified_at',
        'verified_by',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'tank_capacity_liters' => 'integer',
            'available_stock_liters' => 'float',
            'per_liter_price' => 'float',
            'bulk_per_liter_price' => 'float',
            'location_lat' => 'float',
            'location_lng' => 'float',
            'verified_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DieselDistributorDocument::class, 'distributor_id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(DieselVehicle::class, 'distributor_id');
    }

    public function drivers(): HasMany
    {
        return $this->hasMany(DieselDriver::class, 'distributor_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DieselOrder::class, 'distributor_id');
    }

    public function isApproved(): bool
    {
        return $this->verification_status === self::VERIFICATION_APPROVED && $this->is_active;
    }
}
