<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverProfile extends Model
{
    protected $fillable = [
        'user_id',
        'license_number',
        'license_verified',
        'years_experience',
        'preferences',
        'rating_avg',
        'total_trips',
    ];

    protected function casts(): array
    {
        return [
            'license_verified' => 'boolean',
            'years_experience' => 'integer',
            'preferences' => 'array',
            'rating_avg' => 'float',
            'total_trips' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
