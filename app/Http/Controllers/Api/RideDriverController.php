<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Models\RideDriver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RideDriverController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $drivers = $request->user()
            ->rideDrivers()
            ->orderByDesc('is_active')
            ->latest()
            ->get();

        return response()->json([
            'ride_drivers' => $drivers,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'license_number' => ['nullable', 'string', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $makeActive = (bool) ($validated['is_active'] ?? false);

        $driver = DB::transaction(function () use ($user, $validated, $makeActive): RideDriver {
            if ($makeActive) {
                $user->rideDrivers()->update(['is_active' => false]);
            }

            return RideDriver::create([
                'user_id' => $user->id,
                'name' => trim($validated['name']),
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
                'license_number' => ! empty($validated['license_number']) ? trim($validated['license_number']) : null,
                'is_active' => $makeActive,
            ]);
        });

        return response()->json([
            'message' => 'Driver added successfully.',
            'ride_driver' => $driver,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $driver = $user->rideDrivers()->find($id);

        if (! $driver) {
            return response()->json(['message' => 'Driver not found.'], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'license_number' => ['nullable', 'string', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $makeActive = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : $driver->is_active;

        $updated = DB::transaction(function () use ($user, $driver, $validated, $makeActive): RideDriver {
            if ($makeActive) {
                $user->rideDrivers()->where('id', '!=', $driver->id)->update(['is_active' => false]);
            }

            $driver->update([
                'name' => trim($validated['name']),
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
                'license_number' => ! empty($validated['license_number']) ? trim($validated['license_number']) : null,
                'is_active' => $makeActive,
            ]);

            Ride::query()
                ->where('driver_id', $user->id)
                ->where('ride_driver_id', $driver->id)
                ->where('status', 'scheduled')
                ->update([
                    'driving_driver_name' => $driver->name,
                    'driving_driver_phone' => $driver->phone,
                    'driving_driver_license' => $driver->license_number,
                ]);

            return $driver->fresh();
        });

        return response()->json([
            'message' => 'Driver updated successfully.',
            'ride_driver' => $updated,
        ]);
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if ($id === 0) {
            $user->rideDrivers()->update(['is_active' => false]);

            return response()->json([
                'message' => 'You are now set as the active driver.',
                'active_driver' => null,
            ]);
        }

        $driver = $user->rideDrivers()->find($id);
        if (! $driver) {
            return response()->json(['message' => 'Driver not found.'], 404);
        }

        DB::transaction(function () use ($user, $driver): void {
            $user->rideDrivers()->where('id', '!=', $driver->id)->update(['is_active' => false]);
            $driver->update(['is_active' => true]);
        });

        return response()->json([
            'message' => "{$driver->name} is now set as the active driver.",
            'active_driver' => $driver->fresh(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $driver = $user->rideDrivers()->find($id);

        if (! $driver) {
            return response()->json(['message' => 'Driver not found.'], 404);
        }

        $hasActiveRides = Ride::query()
            ->where('driver_id', $user->id)
            ->where('ride_driver_id', $driver->id)
            ->where('status', 'scheduled')
            ->exists();

        if ($hasActiveRides) {
            return response()->json([
                'message' => 'Cannot remove a driver currently assigned to scheduled rides. Edit or cancel those rides first.',
            ], 422);
        }

        $driver->delete();

        return response()->json(['message' => 'Driver removed.']);
    }
}
