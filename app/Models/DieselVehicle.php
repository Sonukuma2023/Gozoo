<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DieselVehicle extends Model
{
    protected $fillable = [
        'distributor_id',
        'registration_number',
        'vehicle_type',
        'tanker_capacity_liters',
        'pesc_approval_number',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'tanker_capacity_liters' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(DieselDistributor::class, 'distributor_id');
    }
}
