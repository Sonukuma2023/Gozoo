<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DieselDistributorDocument extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'distributor_id',
        'document_type',
        'document_number',
        'document_url',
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

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(DieselDistributor::class, 'distributor_id');
    }
}
