<?php

namespace App\Services;

use App\Models\Ride;
use App\Models\RideLocationLog;
use App\Models\RideStop;
use App\Models\User;

class RideGpsService
{
    public function __construct(
        private readonly PointToPointRideService $rideService,
    ) {}

    /**
     * @return array{log: RideLocationLog, event: ?string, ride: Ride}
     */
    public function recordLocation(Ride $ride, User $driver, float $lat, float $lng): array
    {
        $now = now();

        $log = RideLocationLog::create([
            'ride_id' => $ride->id,
            'driver_id' => $driver->id,
            'latitude' => $lat,
            'longitude' => $lng,
            'recorded_at' => $now,
        ]);

        $event = null;
        $radiusMeters = max(100, (int) ($ride->geofence_radius_meters ?: 300));

        $nextStop = $ride->stops()
            ->whereIn('status', [RideStop::STATUS_UPCOMING, RideStop::STATUS_ARRIVED])
            ->orderBy('stop_sequence')
            ->first();

        if ($nextStop && $nextStop->latitude !== null && $nextStop->longitude !== null) {
            $distMeters = $this->haversineMeters($lat, $lng, $nextStop->latitude, $nextStop->longitude);

            if ($nextStop->status === RideStop::STATUS_UPCOMING && $distMeters <= $radiusMeters) {
                $ride = $this->rideService->arriveStop($ride, $nextStop);
                $event = "arrived_stop_{$nextStop->stop_sequence}";
            } elseif ($nextStop->status === RideStop::STATUS_ARRIVED && $distMeters > ($radiusMeters * 1.5)) {
                $maxSeq = (int) ($ride->stops()->max('stop_sequence') ?? 1);
                if ($nextStop->stop_sequence < $maxSeq) {
                    $ride = $this->rideService->departStop($ride, $nextStop);
                    $event = "departed_stop_{$nextStop->stop_sequence}";
                }
            } elseif (
                $nextStop->status === RideStop::STATUS_UPCOMING
                && $nextStop->estimated_arrival_at
                && $now->greaterThan($nextStop->estimated_arrival_at)
            ) {
                $ride->update(['status' => Ride::STATUS_DELAYED]);
                $this->rideService->recalculateDownstreamEtas($ride, $nextStop, $now);
                $event = 'delayed_eta_updated';
            }
        }

        return [
            'log' => $log,
            'event' => $event,
            'ride' => $ride->fresh(['stops', 'segments.fromStop', 'segments.toStop']),
        ];
    }

    private function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthMeters = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthMeters * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
