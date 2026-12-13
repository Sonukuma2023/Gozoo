<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RentalOwner extends Model
{
    use SoftDeletes;

    public const KYC_PENDING = 'pending';
    public const KYC_VERIFIED = 'verified';
    public const KYC_REJECTED = 'rejected';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'user_id',
        'full_name',
        'phone',
        'address',
        'city',
        'state',
        'kyc_status',
        'status',
        'rejection_reason',
        'bank_account_holder',
        'bank_name',
        'bank_account_number',
        'bank_ifsc',
        'upi_id',
        'bank_verified',
        'verified_at',
        'verified_by',
    ];

    protected function casts(): array
    {
        return [
            'bank_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function isVerifiedAndActive(): bool
    {
        return $this->kyc_status === self::KYC_VERIFIED && $this->status === self::STATUS_ACTIVE;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function kycDocuments(): HasMany
    {
        return $this->hasMany(RentalKycDocument::class, 'owner_id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(RentalVehicle::class, 'owner_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(RentalBooking::class, 'owner_id');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(RentalCommission::class, 'owner_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(RentalOwnerPayout::class, 'owner_id');
    }
}
