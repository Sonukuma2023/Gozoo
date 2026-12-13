<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ride extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_ONGOING = 'ongoing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_DELAYED = 'delayed';
    public const BOOKING_GRACE_MINUTES = 10;

    public const CANCELLATION_PENDING_ADMIN = 'pending_admin';
    public const CANCELLATION_APPROVED = 'approved';
    public const CANCELLATION_REJECTED = 'rejected';

    protected $fillable = [
        'driver_id',
        'ride_driver_id',
        'driving_driver_name',
        'driving_driver_phone',
        'driving_driver_license',
        'vehicle_id',
        'origin_city',
        'destination_city',
        'origin_address',
        'destination_address',
        'origin_place_id',
        'destination_place_id',
        'origin_lat',
        'origin_lng',
        'destination_lat',
        'destination_lng',
        'pickup_point',
        'pickup_points',
        'dropoff_point',
        'instructions',
        'journey_date',
        'departure_time',
        'arrival_time',
        'actual_start_time',
        'actual_end_time',
        'duration_label',
        'distance_km',
        'available_seats',
        'total_seats',
        'price_per_seat',
        'pricing_mode',
        'price_per_km',
        'status',
        'current_stop_sequence',
        'geofence_radius_meters',
        'cancellation_status',
        'cancellation_reason',
        'cancellation_note',
        'cancellation_requested_at',
        'cancellation_reviewed_at',
        'cancellation_reviewed_by',
        'admin_cancellation_note',
    ];

    protected function casts(): array
    {
        return [
            'journey_date' => 'date:Y-m-d',
            'pickup_points' => 'array',
            'origin_lat' => 'float',
            'origin_lng' => 'float',
            'destination_lat' => 'float',
            'destination_lng' => 'float',
            'distance_km' => 'float',
            'available_seats' => 'integer',
            'total_seats' => 'integer',
            'price_per_seat' => 'float',
            'price_per_km' => 'float',
            'current_stop_sequence' => 'integer',
            'geofence_radius_meters' => 'integer',
            'actual_start_time' => 'datetime',
            'actual_end_time' => 'datetime',
            'cancellation_requested_at' => 'datetime',
            'cancellation_reviewed_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function rideDriver(): BelongsTo
    {
        return $this->belongsTo(RideDriver::class, 'ride_driver_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function stops(): HasMany
    {
        return $this->hasMany(RideStop::class)->orderBy('stop_sequence');
    }

    public function segments(): HasMany
    {
        return $this->hasMany(RideSegment::class)->orderBy('id');
    }

    public function locationLogs(): HasMany
    {
        return $this->hasMany(RideLocationLog::class)->latest('recorded_at');
    }

    public function cancellationReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancellation_reviewed_by');
    }

    public function departureDateTime(): Carbon
    {
        $dateStr = $this->journey_date instanceof Carbon
            ? $this->journey_date->format('Y-m-d')
            : (string) $this->journey_date;
        $depTime = trim((string) ($this->departure_time ?: '00:00'));

        return Carbon::parse("{$dateStr} {$depTime}");
    }

    public function arrivalDateTime(): Carbon
    {
        $departure = $this->departureDateTime();
        $arrTime = trim((string) ($this->arrival_time ?? ''));

        if ($arrTime !== '') {
            $arrival = Carbon::parse($departure->format('Y-m-d')." {$arrTime}");
            if ($arrival->lessThanOrEqualTo($departure)) {
                $arrival->addDay();
            }

            return $arrival;
        }

        $minutes = self::parseDurationMinutes($this->duration_label) ?? 60;

        return $departure->copy()->addMinutes($minutes);
    }

    public static function parseDurationMinutes(?string $label): ?int
    {
        if (! $label) {
            return null;
        }

        $total = 0;
        if (preg_match('/(\d+)\s*h/i', $label, $h)) {
            $total += ((int) $h[1]) * 60;
        }
        if (preg_match('/(\d+)\s*m/i', $label, $m)) {
            $total += (int) $m[1];
        }

        return $total > 0 ? $total : null;
    }

    /**
     * Transition any scheduled rides whose arrival time has passed to completed.
     */
    public static function syncCompletedRides(?Carbon $now = null): void
    {
        $now = $now ?? now();

        $candidates = self::query()
            ->where('status', self::STATUS_SCHEDULED)
            ->whereDate('journey_date', '<=', $now->toDateString())
            ->get();

        foreach ($candidates as $candidate) {
            if ($now->greaterThanOrEqualTo($candidate->arrivalDateTime())) {
                $candidate->forceFill(['status' => self::STATUS_COMPLETED])->save();
            }
        }
    }

    /**
     * Check whether a passenger has an active or overlapping ride on the same date.
     * Multiple rides on the same date are allowed when:
     * - different dates (handled independently)
     * - previous ride is completed (or cancelled)
     * - next ride starts at or after (previous ride end - 10 minutes), and if the previous
     *   ride is currently in progress, current time is within 10 minutes of its end.
     *
     * @return array{booking: Booking, message: string}|null
     */
    public static function findBookingConflictForPassenger(int $passengerId, self $targetRide, ?Carbon $now = null): ?array
    {
        $now = $now ?? now();
        self::syncCompletedRides($now);

        $journeyDate = $targetRide->journey_date instanceof Carbon
            ? $targetRide->journey_date->format('Y-m-d')
            : (string) $targetRide->journey_date;

        $existingBookings = Booking::query()
            ->where('passenger_id', $passengerId)
            ->where('ride_id', '!=', $targetRide->id)
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED])
            ->whereHas('ride', function ($q) use ($journeyDate) {
                $q->whereDate('journey_date', $journeyDate)
                    ->where('status', self::STATUS_SCHEDULED);
            })
            ->with('ride:id,origin_city,destination_city,journey_date,departure_time,arrival_time,duration_label,status')
            ->latest()
            ->get();

        if ($existingBookings->isEmpty()) {
            return null;
        }

        $targetStart = $targetRide->departureDateTime();
        $targetEnd = $targetRide->arrivalDateTime();

        foreach ($existingBookings as $existingBooking) {
            $existingRide = $existingBooking->ride;
            if (! $existingRide) {
                continue;
            }

            $existingStart = $existingRide->departureDateTime();
            $existingEnd = $existingRide->arrivalDateTime();
            $allowFrom = $existingEnd->copy()->subMinutes(self::BOOKING_GRACE_MINUTES);
            $beforeStartLimit = $existingStart->copy()->subMinutes(self::BOOKING_GRACE_MINUTES);

            // 1. If the existing ride is currently in progress and more than 10 mins remain before completion
            if ($now->greaterThanOrEqualTo($existingStart) && $now->lessThan($allowFrom)) {
                return [
                    'booking' => $existingBooking,
                    'message' => "Your current ride ({$existingRide->origin_city} → {$existingRide->destination_city}) ends at {$existingEnd->format('H:i')}. You can book your next ride starting at {$allowFrom->format('H:i')} (10 minutes before completion).",
                ];
            }

            // 2. Schedule overlap on the same date (allowing a 10-minute buffer before ride end)
            if ($targetStart->lessThan($allowFrom) && $targetEnd->greaterThan($beforeStartLimit)) {
                return [
                    'booking' => $existingBooking,
                    'message' => "This ride ({$targetStart->format('H:i')}–{$targetEnd->format('H:i')}) overlaps with your {$existingBooking->status} ride ({$existingRide->origin_city} → {$existingRide->destination_city}, {$existingStart->format('H:i')}–{$existingEnd->format('H:i')}). Next ride can start from {$allowFrom->format('H:i')}.",
                ];
            }
        }

        return null;
    }
}
