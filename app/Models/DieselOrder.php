<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DieselOrder extends Model
{
    public const FUEL_TYPE_DIESEL = 'diesel';
    public const SERVICE_DELIVERY = 'delivery';
    public const SERVICE_BULK = 'bulk';
    public const BULK_MIN_LITERS = 1000;
    public const CANCEL_WINDOW_MINUTES = 10;

    public const STATUS_ORDER_PLACED = 'order_placed';
    public const STATUS_ORDER_ACCEPTED = 'order_accepted';
    public const STATUS_DRIVER_ASSIGNED = 'driver_assigned';
    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    public const ALL_STATUSES = [
        self::STATUS_ORDER_PLACED,
        self::STATUS_ORDER_ACCEPTED,
        self::STATUS_DRIVER_ASSIGNED,
        self::STATUS_OUT_FOR_DELIVERY,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'order_number',
        'customer_id',
        'distributor_id',
        'product_id',
        'assigned_driver_id',
        'assigned_vehicle_id',
        'service_type',
        'customer_name',
        'mobile_number',
        'diesel_type',
        'fuel_type',
        'quantity_liters',
        'price_per_liter',
        'subtotal_amount',
        'delivery_charge',
        'tax_amount',
        'commission_amount',
        'total_amount',
        'delivery_address',
        'delivery_lat',
        'delivery_lng',
        'delivery_date',
        'delivery_time',
        'vehicle_machinery_details',
        'payment_method',
        'status',
        'cancellation_reason',
        'idempotency_key',
        'distance_km',
        'eta_minutes',
        'current_driver_lat',
        'current_driver_lng',
        'gps_updated_at',
        'accepted_at',
        'driver_assigned_at',
        'out_for_delivery_at',
        'delivered_at',
        'cancelled_at',
    ];

    protected $appends = [
        'can_customer_cancel',
        'cancel_deadline_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_liters' => 'float',
            'price_per_liter' => 'float',
            'subtotal_amount' => 'float',
            'delivery_charge' => 'float',
            'tax_amount' => 'float',
            'commission_amount' => 'float',
            'total_amount' => 'float',
            'delivery_lat' => 'float',
            'delivery_lng' => 'float',
            'delivery_date' => 'date:Y-m-d',
            'distance_km' => 'float',
            'eta_minutes' => 'integer',
            'current_driver_lat' => 'float',
            'current_driver_lng' => 'float',
            'gps_updated_at' => 'datetime',
            'accepted_at' => 'datetime',
            'driver_assigned_at' => 'datetime',
            'out_for_delivery_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getCancelDeadlineAtAttribute(): ?string
    {
        return $this->created_at
            ? $this->created_at->copy()->addMinutes(self::CANCEL_WINDOW_MINUTES)->toIso8601String()
            : null;
    }

    public function getCanCustomerCancelAttribute(): bool
    {
        return $this->canBeCancelledByCustomer();
    }

    public function canBeCancelledByCustomer(?Carbon $now = null): bool
    {
        if ($this->status !== self::STATUS_ORDER_PLACED || ! $this->created_at) {
            return false;
        }

        $now = $now ?? now();

        return $now->lessThanOrEqualTo($this->created_at->copy()->addMinutes(self::CANCEL_WINDOW_MINUTES));
    }

    public function recordStatusHistory(string $status, ?string $note = null, ?int $changedBy = null): DieselOrderStatusHistory
    {
        return $this->statusHistories()->create([
            'status' => $status,
            'note' => $note,
            'changed_by' => $changedBy,
        ]);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(DieselDistributor::class, 'distributor_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(DieselProduct::class, 'product_id');
    }

    public function assignedDriver(): BelongsTo
    {
        return $this->belongsTo(DieselDriver::class, 'assigned_driver_id');
    }

    public function assignedVehicle(): BelongsTo
    {
        return $this->belongsTo(DieselVehicle::class, 'assigned_vehicle_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(DieselOrderStatusHistory::class, 'order_id')->orderBy('created_at');
    }

    public function gpsTrackings(): HasMany
    {
        return $this->hasMany(DieselGpsTracking::class, 'order_id')->latest('recorded_at');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(DieselPayment::class, 'order_id')->latestOfMany();
    }
}
