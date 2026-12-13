<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalInspection extends Model
{
    protected $fillable = [
        'booking_id',
        'inspection_type',
        'odometer_reading',
        'fuel_level',
        'damage_notes',
        'damage_charge',
        'inspected_by',
        'inspected_at',
    ];

    protected function casts(): array
    {
        return [
            'odometer_reading' => 'integer',
            'damage_charge' => 'float',
            'inspected_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'booking_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(RentalInspectionImage::class, 'inspection_id');
    }
}
