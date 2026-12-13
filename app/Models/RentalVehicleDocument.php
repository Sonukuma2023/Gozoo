<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalVehicleDocument extends Model
{
    protected $fillable = [
        'vehicle_id',
        'document_type',
        'document_number',
        'file_path',
        'expiry_date',
        'verification_status',
        'admin_note',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date:Y-m-d',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(RentalVehicle::class, 'vehicle_id');
    }
}
