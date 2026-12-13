<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VehicleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $vehicles = $request->user()
            ->vehicles()
            ->with(['vehicleMake:id,name,vehicle_type', 'vehicleModel:id,name,vehicle_type,vehicle_make_id'])
            ->latest()
            ->get();

        return response()->json([
            'vehicles' => $vehicles,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $vehicle = Vehicle::with(['vehicleMake:id,name,vehicle_type', 'vehicleModel:id,name,vehicle_type,vehicle_make_id'])
            ->find($id);

        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        if ($vehicle->user_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'You are not allowed to view this vehicle.'], 403);
        }

        return response()->json([
            'vehicle' => $vehicle,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $resolved = $this->validateAndResolveVehicle($request);

        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        $rcPath = $request->hasFile('rc_document')
            ? $request->file('rc_document')->store("vehicles/rc-documents/{$user->id}", 'local')
            : null;

        $imagePath = $request->hasFile('vehicle_image')
            ? $request->file('vehicle_image')->store("vehicles/images/{$user->id}", 'public')
            : null;

        $hasVehicles = $user->vehicles()->exists();

        $vehicle = Vehicle::create([
            'user_id' => $user->id,
            ...$resolved,
            'rc_document' => $rcPath,
            'vehicle_image' => $imagePath,
            'is_primary' => ! $hasVehicles,
        ]);

        $vehicle->load(['vehicleMake:id,name,vehicle_type', 'vehicleModel:id,name,vehicle_type,vehicle_make_id']);

        return response()->json([
            'message' => 'Vehicle registered successfully. You can now publish rides!',
            'vehicle' => $vehicle,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $vehicle = Vehicle::find($id);

        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        if ($vehicle->user_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'You are not allowed to modify this vehicle.'], 403);
        }

        $resolved = $this->validateAndResolveVehicle($request, $vehicle);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        $rcPath = $vehicle->rc_document;
        if ($request->hasFile('rc_document')) {
            if ($rcPath) {
                Storage::disk('local')->delete($rcPath);
            }
            $rcPath = $request->file('rc_document')->store("vehicles/rc-documents/{$vehicle->user_id}", 'local');
        }

        $imagePath = $vehicle->vehicle_image;
        if ($request->hasFile('vehicle_image')) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = $request->file('vehicle_image')->store("vehicles/images/{$vehicle->user_id}", 'public');
        }

        $vehicle->update([
            ...$resolved,
            'rc_document' => $rcPath,
            'vehicle_image' => $imagePath,
        ]);

        $vehicle->load(['vehicleMake:id,name,vehicle_type', 'vehicleModel:id,name,vehicle_type,vehicle_make_id']);

        return response()->json([
            'message' => 'Vehicle updated successfully.',
            'vehicle' => $vehicle,
        ]);
    }

    public function image(int $id): StreamedResponse|JsonResponse
    {
        $vehicle = Vehicle::find($id);
        if (! $vehicle || ! $vehicle->vehicle_image || ! Storage::disk('public')->exists($vehicle->vehicle_image)) {
            return response()->json(['message' => 'Vehicle image not found.'], 404);
        }

        return Storage::disk('public')->response($vehicle->vehicle_image);
    }

    public function rcDocument(Request $request, int $id): StreamedResponse|JsonResponse
    {
        $vehicle = Vehicle::find($id);
        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        $user = $request->user();
        if ($vehicle->user_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'You are not allowed to access this RC document.'], 403);
        }

        if (! $vehicle->rc_document || ! Storage::disk('local')->exists($vehicle->rc_document)) {
            return response()->json(['message' => 'RC document not found.'], 404);
        }

        return Storage::disk('local')->response($vehicle->rc_document);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $vehicle = Vehicle::find($id);

        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        if ($vehicle->user_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'You are not allowed to remove this vehicle.'], 403);
        }

        $hasActiveRides = $vehicle->rides()
            ->where('status', 'scheduled')
            ->exists();

        if ($hasActiveRides) {
            return response()->json([
                'message' => 'Cannot remove a vehicle that has active scheduled rides.',
            ], 422);
        }

        if ($vehicle->rc_document) {
            Storage::disk('local')->delete($vehicle->rc_document);
        }
        if ($vehicle->vehicle_image) {
            Storage::disk('public')->delete($vehicle->vehicle_image);
        }

        $vehicle->delete();

        return response()->json(['message' => 'Vehicle removed.']);
    }

    /**
     * Validate request according to vehicle_type and resolve Make/Model + normalized columns.
     *
     * @return array<string, mixed>|JsonResponse
     */
    private function validateAndResolveVehicle(Request $request, ?Vehicle $existing = null): array|JsonResponse
    {
        $rawType = $request->input('vehicle_type', $existing?->vehicle_type ?? 'car');
        $vehicleType = Vehicle::normalizeType(is_string($rawType) ? $rawType : 'car');

        $rawPlate = (string) ($request->input('registration_number') ?? $request->input('plate_number') ?? '');
        $normalizedPlate = strtoupper(preg_replace('/\s+/', ' ', trim($rawPlate)));

        $rawMakeId = $request->input('vehicle_make_id');
        $makeId = ($rawMakeId !== null && $rawMakeId !== '' && $rawMakeId !== 'other') ? (int) $rawMakeId : null;

        $rawModelId = $request->input('vehicle_model_id');
        $modelId = ($rawModelId !== null && $rawModelId !== '' && $rawModelId !== 'other') ? (int) $rawModelId : null;

        $customMake = trim((string) ($request->input('custom_make') ?? ''));
        $customModel = trim((string) ($request->input('custom_model') ?? ''));
        $legacyMake = trim((string) ($request->input('make') ?? ''));
        $legacyModel = trim((string) ($request->input('model') ?? ''));

        $isStructuredPayload = $request->hasAny([
            'vehicle_make_id',
            'custom_make',
            'vehicle_model_id',
            'custom_model',
            'registration_number',
            'manufacturing_year',
            'fuel_type',
            'total_seats',
            'available_passenger_seats',
            'bike_type',
            'body_type',
            'load_capacity',
            'gross_vehicle_weight',
        ]);

        $maxYear = (int) date('Y') + 1;
        $fuelOptions = Vehicle::FUEL_TYPES_BY_VEHICLE[$vehicleType] ?? Vehicle::FUEL_TYPES_BY_VEHICLE['car'];

        $inputData = [
            'vehicle_type' => $vehicleType,
            'vehicle_make_id' => $makeId,
            'vehicle_model_id' => $modelId,
            'custom_make' => $customMake !== '' ? $customMake : null,
            'custom_model' => $customModel !== '' ? $customModel : null,
            'make_text' => $legacyMake !== '' ? $legacyMake : null,
            'model_text' => $legacyModel !== '' ? $legacyModel : null,
            'manufacturing_year' => $request->input('manufacturing_year') ?? $request->input('year'),
            'vehicle_color' => $request->input('vehicle_color') ?? $request->input('color'),
            'registration_number' => $normalizedPlate,
            'fuel_type' => $request->input('fuel_type'),
            'total_seats' => $request->input('total_seats'),
            'available_passenger_seats' => $request->input('available_passenger_seats') ?? $request->input('seats'),
            'bike_type' => $request->input('bike_type'),
            'engine_capacity' => $request->input('engine_capacity'),
            'body_type' => $request->input('body_type'),
            'number_of_wheels' => $request->input('number_of_wheels'),
            'axle_count' => $request->input('axle_count'),
            'gross_vehicle_weight' => $request->input('gross_vehicle_weight'),
            'load_capacity' => $request->input('load_capacity'),
            'rc_document' => $request->file('rc_document'),
            'vehicle_image' => $request->file('vehicle_image'),
            'additional_details' => $request->input('additional_details'),
        ];

        $rules = [
            'vehicle_type' => ['required', 'string', Rule::in(Vehicle::TYPES)],
            'manufacturing_year' => [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'min:1990', "max:{$maxYear}"],
            'vehicle_color' => [$isStructuredPayload ? 'required' : 'nullable', 'string', 'max:40'],
            'registration_number' => [
                'required',
                'string',
                'min:4',
                'max:30',
                'regex:/^[A-Z0-9][A-Z0-9\-\s]{2,28}[A-Z0-9]$/',
            ],
            'fuel_type' => [$isStructuredPayload ? 'required' : 'nullable', 'string', Rule::in($fuelOptions)],
            'rc_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'vehicle_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'additional_details' => ['nullable', 'array'],
        ];

        if ($vehicleType === 'car') {
            $rules['total_seats'] = [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'min:1', 'max:12'];
            $rules['available_passenger_seats'] = ['required', 'integer', 'min:1', 'max:8'];
            if ($isStructuredPayload) {
                $rules['available_passenger_seats'][] = 'lte:total_seats';
            }
        } elseif ($vehicleType === 'bike') {
            $rules['bike_type'] = [$isStructuredPayload ? 'required' : 'nullable', 'string', Rule::in(Vehicle::BIKE_TYPES)];
            $rules['engine_capacity'] = [
                ($isStructuredPayload && ($inputData['fuel_type'] ?? '') === 'Petrol') ? 'required' : 'nullable',
                'integer',
                ($inputData['fuel_type'] ?? '') === 'Electric' ? 'min:0' : 'min:49',
                'max:2500',
            ];
        } elseif ($vehicleType === 'minitruck') {
            $rules['body_type'] = [$isStructuredPayload ? 'required' : 'nullable', 'string', Rule::in(Vehicle::MINI_TRUCK_BODY_TYPES)];
            $rules['load_capacity'] = [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'min:1', 'max:25000'];
            $rules['number_of_wheels'] = [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'min:3', 'max:10'];
        } elseif ($vehicleType === 'bigtruck') {
            $rules['body_type'] = [$isStructuredPayload ? 'required' : 'nullable', 'string', Rule::in(Vehicle::BIG_TRUCK_BODY_TYPES)];
            $rules['number_of_wheels'] = [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'min:6', 'max:26'];
            $rules['axle_count'] = [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'min:2', 'max:8'];
            $rules['gross_vehicle_weight'] = [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'gt:0', 'max:100000'];
            $rules['load_capacity'] = [$isStructuredPayload ? 'required' : 'nullable', 'integer', 'gt:0', 'max:80000'];
        }

        $validator = Validator::make($inputData, $rules, [
            'registration_number.regex' => 'Registration number must contain only letters, numbers, spaces, or hyphens.',
            'available_passenger_seats.lte' => 'Available passenger seats cannot exceed total seats.',
            'gross_vehicle_weight.gt' => 'Gross vehicle weight must be greater than zero.',
            'load_capacity.gt' => 'Load capacity must be a positive number.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // Case-insensitive uniqueness check on registration / plate number
        $duplicatePlate = Vehicle::query()
            ->whereRaw('LOWER(plate_number) = ?', [strtolower($normalizedPlate)])
            ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
            ->exists();

        if ($duplicatePlate) {
            return response()->json([
                'message' => 'This registration number is already registered.',
                'errors' => ['registration_number' => ['This registration number is already registered.']],
            ], 422);
        }

        // Resolve Make
        $resolvedMakeName = null;
        $resolvedCustomMake = null;
        if ($makeId) {
            $makeRecord = VehicleMake::query()
                ->active()
                ->where('id', $makeId)
                ->where('vehicle_type', $vehicleType)
                ->first();

            if (! $makeRecord) {
                return response()->json([
                    'message' => 'Selected manufacturer does not match the chosen vehicle type.',
                    'errors' => ['vehicle_make_id' => ['Selected manufacturer does not match the chosen vehicle type.']],
                ], 422);
            }
            $resolvedMakeName = $makeRecord->name;
        } elseif ($customMake !== '') {
            $resolvedMakeName = $customMake;
            $resolvedCustomMake = $customMake;
        } elseif ($legacyMake !== '') {
            $resolvedMakeName = $legacyMake;
        } else {
            return response()->json([
                'message' => 'Please select a vehicle manufacturer or enter a custom make.',
                'errors' => ['custom_make' => ['Please select a vehicle manufacturer or enter a custom make.']],
            ], 422);
        }

        // Resolve Model
        $resolvedModelName = null;
        $resolvedCustomModel = null;
        if ($modelId) {
            if (! $makeId) {
                return response()->json([
                    'message' => 'Please enter a custom model when using a custom manufacturer.',
                    'errors' => ['custom_model' => ['Please enter a custom model when using a custom manufacturer.']],
                ], 422);
            }

            $modelRecord = VehicleModel::query()
                ->active()
                ->where('id', $modelId)
                ->where('vehicle_type', $vehicleType)
                ->where('vehicle_make_id', $makeId)
                ->first();

            if (! $modelRecord) {
                return response()->json([
                    'message' => 'Selected model does not belong to the chosen manufacturer and vehicle type.',
                    'errors' => ['vehicle_model_id' => ['Selected model does not belong to the chosen manufacturer and vehicle type.']],
                ], 422);
            }
            $resolvedModelName = $modelRecord->name;
        } elseif ($customModel !== '') {
            $resolvedModelName = $customModel;
            $resolvedCustomModel = $customModel;
        } elseif ($legacyModel !== '') {
            $resolvedModelName = $legacyModel;
        } else {
            return response()->json([
                'message' => 'Please select a vehicle model or enter a custom model.',
                'errors' => ['custom_model' => ['Please select a vehicle model or enter a custom model.']],
            ], 422);
        }

        // Determine seat fields by vehicle type
        $totalSeats = null;
        $availablePassengerSeats = null;
        $legacySeats = 4;

        if ($vehicleType === 'car') {
            $availablePassengerSeats = (int) $inputData['available_passenger_seats'];
            $totalSeats = $inputData['total_seats'] !== null ? (int) $inputData['total_seats'] : max($availablePassengerSeats, 4);
            $legacySeats = $availablePassengerSeats;
        } elseif ($vehicleType === 'bike') {
            $totalSeats = 2;
            $availablePassengerSeats = 1;
            $legacySeats = 1;
        } else {
            $legacySeats = $request->filled('seats') ? (int) $request->input('seats') : 2;
        }

        return [
            'vehicle_type' => $vehicleType,
            'vehicle_make_id' => $makeId,
            'vehicle_model_id' => $modelId,
            'make' => $resolvedMakeName,
            'custom_make' => $resolvedCustomMake,
            'model' => $resolvedModelName,
            'custom_model' => $resolvedCustomModel,
            'year' => $inputData['manufacturing_year'] !== null && $inputData['manufacturing_year'] !== ''
                ? (int) $inputData['manufacturing_year']
                : null,
            'color' => ! empty($inputData['vehicle_color']) ? trim((string) $inputData['vehicle_color']) : null,
            'fuel_type' => ! empty($inputData['fuel_type']) ? trim((string) $inputData['fuel_type']) : null,
            'plate_number' => $normalizedPlate,
            'seats' => $legacySeats,
            'total_seats' => $totalSeats,
            'available_passenger_seats' => $availablePassengerSeats,
            'bike_type' => $vehicleType === 'bike' && ! empty($inputData['bike_type']) ? trim((string) $inputData['bike_type']) : null,
            'engine_capacity' => $vehicleType === 'bike' && $inputData['engine_capacity'] !== null && $inputData['engine_capacity'] !== ''
                ? (int) $inputData['engine_capacity']
                : null,
            'body_type' => in_array($vehicleType, ['minitruck', 'bigtruck'], true) && ! empty($inputData['body_type'])
                ? trim((string) $inputData['body_type'])
                : null,
            'number_of_wheels' => in_array($vehicleType, ['minitruck', 'bigtruck'], true) && $inputData['number_of_wheels'] !== null && $inputData['number_of_wheels'] !== ''
                ? (int) $inputData['number_of_wheels']
                : null,
            'axle_count' => $vehicleType === 'bigtruck' && $inputData['axle_count'] !== null && $inputData['axle_count'] !== ''
                ? (int) $inputData['axle_count']
                : null,
            'gross_vehicle_weight' => $vehicleType === 'bigtruck' && $inputData['gross_vehicle_weight'] !== null && $inputData['gross_vehicle_weight'] !== ''
                ? (int) $inputData['gross_vehicle_weight']
                : null,
            'load_capacity' => in_array($vehicleType, ['minitruck', 'bigtruck'], true) && $inputData['load_capacity'] !== null && $inputData['load_capacity'] !== ''
                ? (int) $inputData['load_capacity']
                : null,
            'additional_details' => $inputData['additional_details'] ?? null,
        ];
    }
}
