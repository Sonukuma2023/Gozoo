<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Ride;
use App\Models\RideSegment;
use App\Models\RideStop;
use App\Models\UserNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PointToPointRideService
{
    /**
     * Build ordered RideStop records (Origin -> Intermediate Stops -> Destination)
     * and consecutive RideSegment records with Google Maps / fallback timings & distances.
     *
     * @param  array<int, array<string, mixed>>  $intermediateStops
     */
    public function syncStopsAndSegments(Ride $ride, array $intermediateStops = [], string $vehicleType = 'car'): void
    {
        $rawStops = [];

        $rawStops[] = [
            'name' => $ride->origin_city,
            'address' => $ride->origin_address,
            'place_id' => $ride->origin_place_id,
            'latitude' => $ride->origin_lat,
            'longitude' => $ride->origin_lng,
        ];

        foreach ($intermediateStops as $stop) {
            $name = trim((string) ($stop['name'] ?? $stop['city_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $rawStops[] = [
                'name' => $name,
                'address' => ! empty($stop['address']) ? trim((string) $stop['address']) : null,
                'place_id' => ! empty($stop['place_id']) ? trim((string) $stop['place_id']) : null,
                'latitude' => isset($stop['latitude']) && $stop['latitude'] !== '' ? (float) $stop['latitude'] : null,
                'longitude' => isset($stop['longitude']) && $stop['longitude'] !== '' ? (float) $stop['longitude'] : null,
                'distance_from_prev_km' => isset($stop['distance_from_prev_km']) ? (float) $stop['distance_from_prev_km'] : null,
                'duration_from_prev_minutes' => isset($stop['duration_from_prev_minutes']) ? (int) $stop['duration_from_prev_minutes'] : null,
            ];
        }

        $rawStops[] = [
            'name' => $ride->destination_city,
            'address' => $ride->destination_address,
            'place_id' => $ride->destination_place_id,
            'latitude' => $ride->destination_lat,
            'longitude' => $ride->destination_lng,
        ];

        $legs = $this->resolveGoogleDirectionsLegs($rawStops) ?? [];

        $dateStr = $ride->journey_date instanceof Carbon
            ? $ride->journey_date->format('Y-m-d')
            : (string) $ride->journey_date;
        $depTime = trim((string) ($ride->departure_time ?: '09:00'));
        $localTz = config('app.timezone', 'UTC');
        $departureLocal = Carbon::parse("{$dateStr} {$depTime}", $localTz);

        $speedByType = ['car' => 55, 'bike' => 45, 'bicycle' => 45, 'minitruck' => 40, 'bigtruck' => 35];
        $speedKmh = $speedByType[strtolower($vehicleType)] ?? 50;
        $totalSeats = (int) ($ride->total_seats ?? $ride->available_seats);

        DB::transaction(function () use ($ride, $rawStops, $legs, $departureLocal, $speedKmh, $totalSeats): void {
            $ride->segments()->delete();
            $ride->stops()->delete();

            $cumDist = 0.0;
            $cumMins = 0;
            $count = count($rawStops);
            $createdStops = [];

            for ($i = 0; $i < $count; $i++) {
                $stop = $rawStops[$i];
                $legDist = 0.0;
                $legMins = 0;

                if ($i > 0) {
                    if (isset($legs[$i - 1])) {
                        $legDist = $legs[$i - 1]['distance_km'];
                        $legMins = $legs[$i - 1]['duration_minutes'];
                    } elseif (! empty($stop['distance_from_prev_km']) && ! empty($stop['duration_from_prev_minutes'])) {
                        $legDist = round((float) $stop['distance_from_prev_km'], 2);
                        $legMins = max(5, (int) $stop['duration_from_prev_minutes']);
                    } else {
                        $prev = $rawStops[$i - 1];
                        $straightKm = $this->haversineKm(
                            $prev['latitude'] ?? null,
                            $prev['longitude'] ?? null,
                            $stop['latitude'] ?? null,
                            $stop['longitude'] ?? null
                        );

                        if ($straightKm !== null) {
                            $legDist = round(max(1.0, $straightKm * 1.25), 2);
                            $legMins = max(10, (int) round(($legDist / $speedKmh) * 60));
                        } else {
                            $fallbackTotal = $ride->distance_km ? (float) $ride->distance_km : (25.0 * ($count - 1));
                            $legDist = round($fallbackTotal / max(1, $count - 1), 2);
                            $legMins = max(15, (int) round(($legDist / $speedKmh) * 60));
                        }
                    }
                }

                $cumDist = round($cumDist + $legDist, 2);
                $cumMins += $legMins;
                $etaLocal = $departureLocal->copy()->addMinutes($cumMins);

                $createdStops[] = RideStop::create([
                    'ride_id' => $ride->id,
                    'name' => $stop['name'],
                    'address' => $stop['address'] ?? null,
                    'place_id' => $stop['place_id'] ?? null,
                    'latitude' => $stop['latitude'] ?? null,
                    'longitude' => $stop['longitude'] ?? null,
                    'stop_sequence' => $i + 1,
                    'distance_from_prev_km' => $legDist,
                    'cumulative_distance_km' => $cumDist,
                    'duration_from_prev_minutes' => $legMins,
                    'estimated_arrival_time' => $etaLocal->format('H:i'),
                    'estimated_arrival_at' => $etaLocal->copy()->utc(),
                    'status' => RideStop::STATUS_UPCOMING,
                ]);
            }

            for ($i = 0; $i < count($createdStops) - 1; $i++) {
                $from = $createdStops[$i];
                $to = $createdStops[$i + 1];
                RideSegment::create([
                    'ride_id' => $ride->id,
                    'from_stop_id' => $from->id,
                    'to_stop_id' => $to->id,
                    'distance' => $to->distance_from_prev_km,
                    'total_seats' => $totalSeats,
                    'available_seats' => $totalSeats,
                ]);
            }

            $hours = intdiv($cumMins, 60);
            $mins = $cumMins % 60;
            $durationLabel = $hours > 0 ? ($mins > 0 ? "{$hours}h {$mins}m" : "{$hours}h") : "{$mins}m";
            $finalEtaLocal = $departureLocal->copy()->addMinutes($cumMins);

            $ride->update([
                'total_seats' => $totalSeats,
                'distance_km' => round($cumDist, 1),
                'duration_label' => $durationLabel,
                'arrival_time' => $finalEtaLocal->format('H:i'),
            ]);
        });
    }

    public function coveredSegments(Ride $ride, RideStop $pickup, RideStop $drop, bool $lock = false): Collection
    {
        $stopIds = $ride->stops()
            ->where('stop_sequence', '>=', $pickup->stop_sequence)
            ->where('stop_sequence', '<=', $drop->stop_sequence)
            ->orderBy('stop_sequence')
            ->pluck('id')
            ->all();

        if (count($stopIds) < 2) {
            return collect();
        }

        $query = RideSegment::query()
            ->where('ride_id', $ride->id)
            ->whereIn('from_stop_id', array_slice($stopIds, 0, -1))
            ->whereIn('to_stop_id', array_slice($stopIds, 1));

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    public function availableSeatsForJourney(Ride $ride, RideStop $pickup, RideStop $drop): int
    {
        $segments = $this->coveredSegments($ride, $pickup, $drop, false);
        if ($segments->isEmpty()) {
            return (int) $ride->available_seats;
        }

        return (int) $segments->min('available_seats');
    }

    /**
     * @return array{segment_distance: float, price_per_km: ?float, unit_price: float, total_amount: float, pricing_mode: string}
     */
    public function calculatePrice(Ride $ride, RideStop $pickup, RideStop $drop, int $passengers): array
    {
        $segments = $this->coveredSegments($ride, $pickup, $drop, false);
        $segmentDistance = $segments->isNotEmpty()
            ? round((float) $segments->sum('distance'), 2)
            : round(max(0.0, (float) $drop->cumulative_distance_km - (float) $pickup->cumulative_distance_km), 2);

        $mode = $ride->pricing_mode ?: 'per_seat';
        if ($mode === 'per_km' && $ride->price_per_km !== null && (float) $ride->price_per_km > 0) {
            $billableKm = max(1.0, $segmentDistance);
            $ppk = round((float) $ride->price_per_km, 2);
            $totalAmount = round($billableKm * $ppk * $passengers, 2);

            return [
                'segment_distance' => $segmentDistance,
                'price_per_km' => $ppk,
                'unit_price' => $ppk,
                'total_amount' => $totalAmount,
                'pricing_mode' => 'per_km',
            ];
        }

        $unitPrice = round((float) $ride->price_per_seat, 2);
        return [
            'segment_distance' => $segmentDistance,
            'price_per_km' => null,
            'unit_price' => $unitPrice,
            'total_amount' => round($unitPrice * $passengers, 2),
            'pricing_mode' => 'per_seat',
        ];
    }

    public function reserveSeats(Ride $ride, RideStop $pickup, RideStop $drop, int $seats): bool
    {
        $segments = $this->coveredSegments($ride, $pickup, $drop, true);
        if ($segments->isEmpty()) {
            return false;
        }

        foreach ($segments as $seg) {
            if ($seg->available_seats < $seats) {
                return false;
            }
        }

        foreach ($segments as $seg) {
            $seg->decrement('available_seats', $seats);
        }

        return true;
    }

    public function restoreSeats(Booking $booking): void
    {
        if (! $booking->pickup_stop_id || ! $booking->drop_stop_id) {
            return;
        }

        $ride = $booking->ride;
        $pickup = $booking->pickupStop;
        $drop = $booking->dropStop;
        if (! $ride || ! $pickup || ! $drop) {
            return;
        }

        $segments = $this->coveredSegments($ride, $pickup, $drop, true);
        foreach ($segments as $seg) {
            $restored = min($seg->total_seats, $seg->available_seats + $booking->seats_requested);
            $seg->update(['available_seats' => $restored]);
        }
    }

    public function startRide(Ride $ride): Ride
    {
        if ($ride->status === Ride::STATUS_SCHEDULED) {
            $ride->update([
                'status' => Ride::STATUS_ONGOING,
                'actual_start_time' => now(),
                'current_stop_sequence' => max(1, (int) $ride->current_stop_sequence),
            ]);
        }

        return $ride->fresh(['stops', 'segments.fromStop', 'segments.toStop']);
    }

    public function arriveStop(Ride $ride, RideStop $stop): Ride
    {
        if (in_array($stop->status, [RideStop::STATUS_ARRIVED, RideStop::STATUS_DEPARTED], true)) {
            return $ride->fresh(['stops', 'segments']);
        }

        $now = now();
        $stop->update([
            'status' => RideStop::STATUS_ARRIVED,
            'actual_arrival_time' => $now,
        ]);

        if ($ride->status === Ride::STATUS_SCHEDULED) {
            $ride->update([
                'status' => Ride::STATUS_ONGOING,
                'actual_start_time' => $ride->actual_start_time ?? $now,
            ]);
        }

        $this->recalculateDownstreamEtas($ride, $stop, $now);

        $maxSeq = (int) ($ride->stops()->max('stop_sequence') ?? 1);
        if ($stop->stop_sequence >= $maxSeq) {
            return $this->completeRide($ride);
        }

        return $ride->fresh(['stops', 'segments.fromStop', 'segments.toStop']);
    }

    public function departStop(Ride $ride, RideStop $stop): Ride
    {
        if ($stop->status === RideStop::STATUS_DEPARTED) {
            return $ride->fresh(['stops', 'segments']);
        }

        $now = now();
        $stop->update([
            'status' => RideStop::STATUS_DEPARTED,
            'actual_arrival_time' => $stop->actual_arrival_time ?? $now,
            'actual_departure_time' => $now,
        ]);

        $ride->update([
            'status' => $ride->status === Ride::STATUS_SCHEDULED ? Ride::STATUS_ONGOING : $ride->status,
            'actual_start_time' => $ride->actual_start_time ?? $now,
            'current_stop_sequence' => max((int) $ride->current_stop_sequence, $stop->stop_sequence),
        ]);

        $maxSeq = (int) ($ride->stops()->max('stop_sequence') ?? 1);
        if ($stop->stop_sequence >= $maxSeq) {
            return $this->completeRide($ride);
        }

        return $ride->fresh(['stops', 'segments.fromStop', 'segments.toStop']);
    }

    public function completeRide(Ride $ride): Ride
    {
        if ($ride->status === Ride::STATUS_COMPLETED) {
            return $ride->fresh(['stops', 'segments']);
        }

        DB::transaction(function () use ($ride): void {
            $now = now();
            $ride->update([
                'status' => Ride::STATUS_COMPLETED,
                'actual_end_time' => $now,
            ]);

            $ride->stops()
                ->where('status', RideStop::STATUS_UPCOMING)
                ->update([
                    'status' => RideStop::STATUS_ARRIVED,
                    'actual_arrival_time' => $now,
                ]);

            $bookings = $ride->bookings()
                ->whereIn('status', [Booking::STATUS_ACCEPTED])
                ->get();

            foreach ($bookings as $booking) {
                if ($booking->passenger_id) {
                    UserNotification::create([
                        'user_id' => $booking->passenger_id,
                        'actor_id' => $ride->driver_id,
                        'ride_id' => $ride->id,
                        'booking_id' => $booking->id,
                        'type' => 'ride_completed',
                        'title' => 'Journey Completed',
                        'message' => "Your ride {$ride->origin_city} → {$ride->destination_city} has arrived and been completed.",
                    ]);
                }
            }
        });

        return $ride->fresh(['stops', 'segments.fromStop', 'segments.toStop']);
    }

    public function recalculateDownstreamEtas(Ride $ride, RideStop $currentStop, Carbon $referenceUtc): void
    {
        $downstream = $ride->stops()
            ->where('stop_sequence', '>', $currentStop->stop_sequence)
            ->orderBy('stop_sequence')
            ->get();

        $localTz = config('app.timezone', 'UTC');
        $runningUtc = $referenceUtc->copy();

        foreach ($downstream as $nextStop) {
            $runningUtc = $runningUtc->copy()->addMinutes(max(5, (int) $nextStop->duration_from_prev_minutes));
            $nextStop->update([
                'estimated_arrival_at' => $runningUtc,
                'estimated_arrival_time' => $runningUtc->copy()->timezone($localTz)->format('H:i'),
            ]);
        }

        if ($downstream->isNotEmpty()) {
            $last = $downstream->last();
            $ride->update(['arrival_time' => $last->estimated_arrival_time]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $stops
     * @return array<int, array{distance_km: float, duration_minutes: int}>|null
     */
    private function resolveGoogleDirectionsLegs(array $stops): ?array
    {
        $apiKey = (string) config('services.google.maps_api_key');
        if ($apiKey === '' || count($stops) < 2) {
            return null;
        }

        $formatPoint = function (array $s): string {
            if (! empty($s['latitude']) && ! empty($s['longitude'])) {
                return "{$s['latitude']},{$s['longitude']}";
            }
            return (string) ($s['address'] ?: $s['name']);
        };

        $params = [
            'origin' => $formatPoint($stops[0]),
            'destination' => $formatPoint($stops[count($stops) - 1]),
            'mode' => 'driving',
            'key' => $apiKey,
        ];

        if (count($stops) > 2) {
            $params['waypoints'] = implode('|', array_map($formatPoint, array_slice($stops, 1, -1)));
        }

        try {
            $res = Http::timeout(6)->get('https://maps.googleapis.com/maps/api/directions/json', $params);
            if (! $res->successful() || $res->json('status') !== 'OK') {
                return null;
            }
            $legs = $res->json('routes.0.legs', []);
            if (count($legs) !== count($stops) - 1) {
                return null;
            }

            return array_map(fn (array $leg) => [
                'distance_km' => round(((int) ($leg['distance']['value'] ?? 0)) / 1000, 2),
                'duration_minutes' => max(5, (int) round(((int) ($leg['duration']['value'] ?? 0)) / 60)),
            ], $legs);
        } catch (\Throwable) {
            return null;
        }
    }

    private function haversineKm(?float $lat1, ?float $lng1, ?float $lat2, ?float $lng2): ?float
    {
        if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
            return null;
        }
        $earth = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
