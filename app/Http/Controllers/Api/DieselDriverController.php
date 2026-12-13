<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DieselDriver;
use App\Models\DieselGpsTracking;
use App\Models\DieselOrder;
use App\Models\DieselPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DieselDriverController extends Controller
{
    public function orders(Request $request): JsonResponse
    {
        $user = $request->user();
        $driverIds = $this->matchingDriverIds($user->id, $user->email, $user->phone);

        if (count($driverIds) === 0) {
            return response()->json([
                'driver_profiles' => [],
                'orders' => [],
            ]);
        }

        $driverProfiles = DieselDriver::query()
            ->whereIn('id', $driverIds)
            ->with(['distributor:id,company_name,location,mobile_number', 'vehicle'])
            ->get();

        $orders = DieselOrder::query()
            ->whereIn('assigned_driver_id', $driverIds)
            ->with([
                'customer:id,name,phone,email',
                'distributor:id,company_name,location,location_lat,location_lng,mobile_number',
                'assignedDriver:id,name,mobile_number,license_number,profile_photo_url',
                'assignedVehicle:id,registration_number,vehicle_type,tanker_capacity_liters',
                'statusHistories',
                'payment',
            ])
            ->latest()
            ->get();

        return response()->json([
            'driver_profiles' => $driverProfiles,
            'orders' => $orders,
        ]);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $order = DieselOrder::with(['assignedDriver', 'payment'])->find($id);

        if (! $order) {
            return response()->json(['message' => 'Diesel order not found.'], 404);
        }

        if (! $this->canActAsAssignedDriver($user, $order)) {
            return response()->json(['message' => 'You are not the assigned driver for this delivery.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                DieselOrder::STATUS_OUT_FOR_DELIVERY,
                DieselOrder::STATUS_DELIVERED,
            ])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $newStatus = $validated['status'];
        if ($newStatus === DieselOrder::STATUS_OUT_FOR_DELIVERY && $order->status !== DieselOrder::STATUS_DRIVER_ASSIGNED) {
            return response()->json(['message' => 'Delivery can only be started from Driver Assigned status.'], 422);
        }
        if ($newStatus === DieselOrder::STATUS_DELIVERED && $order->status !== DieselOrder::STATUS_OUT_FOR_DELIVERY) {
            return response()->json(['message' => 'Order must be Out for Delivery before marking Delivered.'], 422);
        }

        DB::transaction(function () use ($order, $newStatus, $validated, $user): void {
            $order->status = $newStatus;
            if ($newStatus === DieselOrder::STATUS_OUT_FOR_DELIVERY) {
                $order->out_for_delivery_at = now();
            } else {
                $order->delivered_at = now();
                if ($order->payment && $order->payment->payment_method === 'cash' && $order->payment->status === DieselPayment::STATUS_PENDING) {
                    $order->payment->update([
                        'status' => DieselPayment::STATUS_PAID,
                        'paid_at' => now(),
                    ]);
                }
            }
            $order->save();

            $defaultNote = $newStatus === DieselOrder::STATUS_OUT_FOR_DELIVERY
                ? 'Driver started diesel delivery with live GPS.'
                : 'Diesel delivery completed.';

            $order->recordStatusHistory(
                $newStatus,
                ! empty($validated['note']) ? trim($validated['note']) : $defaultNote,
                $user->id
            );
        });

        $order->load(['assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']);

        return response()->json([
            'message' => 'Delivery status updated.',
            'order' => $order,
        ]);
    }

    public function updateGps(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $order = DieselOrder::with('assignedDriver')->find($id);

        if (! $order) {
            return response()->json(['message' => 'Diesel order not found.'], 404);
        }

        if (! $this->canActAsAssignedDriver($user, $order)) {
            return response()->json(['message' => 'Only the assigned driver can share GPS location.'], 403);
        }

        if (! in_array($order->status, [DieselOrder::STATUS_DRIVER_ASSIGNED, DieselOrder::STATUS_OUT_FOR_DELIVERY], true)) {
            return response()->json(['message' => 'GPS tracking is only active during assigned/active deliveries.'], 422);
        }

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'heading' => ['nullable', 'numeric', 'min:0', 'max:360'],
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $distanceKm = null;
        $etaMinutes = null;

        if ($order->delivery_lat !== null && $order->delivery_lng !== null) {
            $straightKm = $this->haversineKm($lat, $lng, $order->delivery_lat, $order->delivery_lng);
            $distanceKm = round($straightKm * 1.25, 2);
            $etaMinutes = max(5, (int) round(($distanceKm / 40) * 60));
        }

        $order->update([
            'current_driver_lat' => $lat,
            'current_driver_lng' => $lng,
            'gps_updated_at' => now(),
            'distance_km' => $distanceKm ?? $order->distance_km,
            'eta_minutes' => $etaMinutes ?? $order->eta_minutes,
        ]);

        $point = DieselGpsTracking::create([
            'order_id' => $order->id,
            'driver_id' => $order->assigned_driver_id,
            'latitude' => $lat,
            'longitude' => $lng,
            'speed_kmh' => $validated['speed_kmh'] ?? null,
            'heading' => $validated['heading'] ?? null,
            'recorded_at' => now(),
        ]);

        return response()->json([
            'message' => 'Live GPS location updated.',
            'gps_point' => $point,
            'distance_km' => $order->distance_km,
            'eta_minutes' => $order->eta_minutes,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function matchingDriverIds(int $userId, ?string $email, ?string $phone): array
    {
        return DieselDriver::query()
            ->where(function ($q) use ($userId, $email, $phone) {
                $q->where('user_id', $userId);
                if ($email) {
                    $q->orWhere('email', strtolower($email));
                }
                if ($phone) {
                    $q->orWhere('mobile_number', $phone);
                }
            })
            ->pluck('id')
            ->all();
    }

    private function canActAsAssignedDriver($user, DieselOrder $order): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        $driver = $order->assignedDriver;
        if (! $driver) {
            return false;
        }
        if ($driver->user_id === $user->id) {
            return true;
        }
        if ($driver->email && strtolower($driver->email) === strtolower((string) $user->email)) {
            return true;
        }

        return $driver->mobile_number && $user->phone && $driver->mobile_number === $user->phone;
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
