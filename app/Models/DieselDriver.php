<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DieselDriver extends Model
{
    protected $fillable = [
        'distributor_id',
        'user_id',
        'vehicle_id',
        'name',
        'mobile_number',
        'email',
        'license_number',
        'profile_photo_url',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(DieselDistributor::class, 'distributor_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(DieselVehicle::class, 'vehicle_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DieselOrder::class, 'assigned_driver_id');
    }

    public function gpsTrackings(): HasMany
    {
        return $this->hasMany(DieselGpsTracking::class, 'driver_id');
    }

    public function latestGps(): HasOne
    {
        return $this->hasOne(DieselGpsTracking::class, 'driver_id')->latestOfMany('recorded_at');
    }
}
