<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class RentalBooking extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING_OWNER = 'pending_owner';
    public const STATUS_ACCEPTED_PAYMENT_PENDING = 'accepted_payment_pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_ACTIVE_RENTAL = 'active_rental';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_CASH_PENDING = 'cash_pending';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_FAILED = 'failed';
    public const PAYMENT_REFUNDED = 'refunded';

    public const BLOCKING_STATUSES = [
        self::STATUS_PENDING_OWNER,
        self::STATUS_ACCEPTED_PAYMENT_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_ACTIVE_RENTAL,
    ];

    protected $fillable = [
        'booking_number',
        'customer_id',
        'owner_id',
        'vehicle_id',
        'pickup_at',
        'return_at',
        'pickup_address_snapshot',
        'rental_duration',
        'rental_hours',
        'daily_price_snapshot',
        'hourly_price_snapshot',
        'commission_percent_snapshot',
        'rental_amount',
        'platform_fee',
        'commission_amount',
        'owner_earning_amount',
        'security_deposit',
        'discount_amount',
        'late_fee_amount',
        'total_amount',
        'payment_method',
        'payment_status',
        'booking_status',
        'agreement_accepted',
        'customer_dl_number',
        'owner_accepted_at',
        'hold_expires_at',
        'pickup_otp_hash',
        'pickup_otp_expires_at',
        'pickup_otp_attempts',
        'return_otp_hash',
        'return_otp_expires_at',
        'return_otp_attempts',
        'actual_pickup_at',
        'actual_return_at',
    ];

    protected $hidden = [
        'pickup_otp_hash',
        'return_otp_hash',
    ];

    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'rental_hours' => 'integer',
            'daily_price_snapshot' => 'float',
            'hourly_price_snapshot' => 'float',
            'commission_percent_snapshot' => 'float',
            'rental_amount' => 'float',
            'platform_fee' => 'float',
            'commission_amount' => 'float',
            'owner_earning_amount' => 'float',
            'security_deposit' => 'float',
            'discount_amount' => 'float',
            'late_fee_amount' => 'float',
            'total_amount' => 'float',
            'agreement_accepted' => 'boolean',
            'owner_accepted_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'pickup_otp_expires_at' => 'datetime',
            'return_otp_expires_at' => 'datetime',
            'actual_pickup_at' => 'datetime',
            'actual_return_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(RentalOwner::class, 'owner_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(RentalVehicle::class, 'vehicle_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RentalPayment::class, 'booking_id')->latest();
    }

    public function deposit(): HasOne
    {
        return $this->hasOne(RentalDeposit::class, 'booking_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(RentalInspection::class, 'booking_id');
    }

    public function agreement(): HasOne
    {
        return $this->hasOne(RentalAgreement::class, 'booking_id');
    }

    public function commission(): HasOne
    {
        return $this->hasOne(RentalCommission::class, 'booking_id');
    }

    public function cancellation(): HasOne
    {
        return $this->hasOne(RentalCancellation::class, 'booking_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(RentalReview::class, 'booking_id');
    }
}
