<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleCatalogController extends Controller
{
    public function types(): JsonResponse
    {
        $currentYear = (int) date('Y');
        $years = range($currentYear + 1, 1990);

        return response()->json([
            'vehicle_types' => [
                [
                    'value' => 'car',
                    'label' => 'Car',
                    'tagline' => 'City-to-city rides',
                    'seat_label' => 'Passengers',
                    'mode' => 'passenger',
                    'fuel_types' => Vehicle::FUEL_TYPES_BY_VEHICLE['car'],
                ],
                [
                    'value' => 'bike',
                    'label' => 'Bike',
                    'tagline' => 'Quick motorcycle & scooter rides',
                    'seat_label' => 'Pillion',
                    'mode' => 'passenger',
                    'fuel_types' => Vehicle::FUEL_TYPES_BY_VEHICLE['bike'],
                    'bike_types' => Vehicle::BIKE_TYPES,
                ],
                [
                    'value' => 'minitruck',
                    'label' => 'Mini Truck',
                    'tagline' => 'Light cargo & shifting',
                    'seat_label' => 'Crew seats',
                    'mode' => 'cargo',
                    'fuel_types' => Vehicle::FUEL_TYPES_BY_VEHICLE['minitruck'],
                    'body_types' => Vehicle::MINI_TRUCK_BODY_TYPES,
                ],
                [
                    'value' => 'bigtruck',
                    'label' => 'Big Truck',
                    'tagline' => 'Heavy freight & haul',
                    'seat_label' => 'Crew seats',
                    'mode' => 'cargo',
                    'fuel_types' => Vehicle::FUEL_TYPES_BY_VEHICLE['bigtruck'],
                    'body_types' => Vehicle::BIG_TRUCK_BODY_TYPES,
                ],
            ],
            'colors' => Vehicle::COLORS,
            'years' => $years,
        ]);
    }

    public function makes(Request $request): JsonResponse
    {
        $rawType = $request->query('vehicle_type', 'car');
        $vehicleType = Vehicle::normalizeType(is_string($rawType) ? $rawType : 'car');

        if (! in_array($vehicleType, Vehicle::TYPES, true)) {
            return response()->json(['message' => 'Invalid vehicle type.'], 422);
        }

        $search = trim((string) $request->query('search', ''));

        $makes = VehicleMake::query()
            ->active()
            ->where('vehicle_type', $vehicleType)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->get(['id', 'vehicle_type', 'name', 'status']);

        return response()->json([
            'vehicle_type' => $vehicleType,
            'makes' => $makes,
        ]);
    }

    public function models(Request $request): JsonResponse
    {
        $rawType = $request->query('vehicle_type', '');
        $vehicleType = Vehicle::normalizeType(is_string($rawType) ? $rawType : '');

        if (! in_array($vehicleType, Vehicle::TYPES, true)) {
            return response()->json(['message' => 'Invalid vehicle type.'], 422);
        }

        $makeId = (int) $request->query('vehicle_make_id', 0);
        if ($makeId <= 0) {
            return response()->json([
                'vehicle_type' => $vehicleType,
                'vehicle_make_id' => null,
                'models' => [],
            ]);
        }

        $make = VehicleMake::query()
            ->active()
            ->where('id', $makeId)
            ->where('vehicle_type', $vehicleType)
            ->first();

        if (! $make) {
            return response()->json([
                'message' => 'Selected manufacturer does not match the chosen vehicle type.',
            ], 422);
        }

        $search = trim((string) $request->query('search', ''));

        $models = VehicleModel::query()
            ->active()
            ->where('vehicle_type', $vehicleType)
            ->where('vehicle_make_id', $make->id)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->get(['id', 'vehicle_make_id', 'vehicle_type', 'name', 'status']);

        return response()->json([
            'vehicle_type' => $vehicleType,
            'vehicle_make_id' => $make->id,
            'models' => $models,
        ]);
    }

    public function storeMake(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vehicle_type' => ['required', 'string', Rule::in(Vehicle::TYPES)],
            'name' => ['required', 'string', 'max:80'],
            'status' => ['nullable', Rule::in([VehicleMake::STATUS_ACTIVE, VehicleMake::STATUS_INACTIVE])],
        ]);

        $name = trim($validated['name']);
        $exists = VehicleMake::query()
            ->where('vehicle_type', $validated['vehicle_type'])
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'This manufacturer already exists for this vehicle type.'], 422);
        }

        $make = VehicleMake::create([
            'vehicle_type' => $validated['vehicle_type'],
            'name' => $name,
            'status' => $validated['status'] ?? VehicleMake::STATUS_ACTIVE,
        ]);

        return response()->json([
            'message' => 'Manufacturer added.',
            'make' => $make,
        ], 201);
    }

    public function storeModel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vehicle_make_id' => ['required', 'integer', 'exists:vehicle_makes,id'],
            'vehicle_type' => ['required', 'string', Rule::in(Vehicle::TYPES)],
            'name' => ['required', 'string', 'max:80'],
            'status' => ['nullable', Rule::in([VehicleModel::STATUS_ACTIVE, VehicleModel::STATUS_INACTIVE])],
        ]);

        $make = VehicleMake::findOrFail($validated['vehicle_make_id']);
        if ($make->vehicle_type !== $validated['vehicle_type']) {
            return response()->json(['message' => 'Manufacturer does not match the selected vehicle type.'], 422);
        }

        $name = trim($validated['name']);
        $exists = VehicleModel::query()
            ->where('vehicle_make_id', $make->id)
            ->where('vehicle_type', $validated['vehicle_type'])
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'This model already exists for this manufacturer.'], 422);
        }

        $model = VehicleModel::create([
            'vehicle_make_id' => $make->id,
            'vehicle_type' => $validated['vehicle_type'],
            'name' => $name,
            'status' => $validated['status'] ?? VehicleModel::STATUS_ACTIVE,
        ]);

        return response()->json([
            'message' => 'Model added.',
            'model' => $model,
        ], 201);
    }
}
