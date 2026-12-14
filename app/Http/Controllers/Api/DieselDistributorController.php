<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\DieselDriverAssignedMail;
use App\Mail\DieselDriverCredentialsMail;
use App\Models\DieselDistributor;
use App\Models\DieselDriver;
use App\Models\DieselOrder;
use App\Models\DieselPayment;
use App\Models\DieselVehicle;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class DieselDistributorController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        $distributor = DieselDistributor::query()
            ->where('user_id', $user->id)
            ->with([
                'documents',
                'vehicles',
                'drivers.vehicle',
                'drivers.latestGps',
                'drivers.user:id,name,email,role',
            ])
            ->latest()
            ->first();

        if (! $distributor) {
            return response()->json([
                'distributor' => null,
                'orders' => [],
                'payments' => [],
            ]);
        }

        $orders = DieselOrder::query()
            ->where(function ($q) use ($distributor) {
                $q->where('distributor_id', $distributor->id)
                    ->orWhereNull('distributor_id');
            })
            ->with([
                'customer:id,name,email,phone',
                'assignedDriver:id,name,mobile_number,license_number,profile_photo_url',
                'assignedVehicle:id,registration_number,vehicle_type,tanker_capacity_liters',
                'statusHistories',
                'payment',
            ])
            ->latest()
            ->get();

        $payments = DieselPayment::query()
            ->whereIn('order_id', $orders->where('distributor_id', $distributor->id)->pluck('id'))
            ->with('order:id,order_number,customer_name,quantity_liters,total_amount,status')
            ->latest()
            ->get();

        return response()->json([
            'distributor' => $distributor,
            'orders' => $orders,
            'payments' => $payments,
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:180'],
            'owner_name' => ['required', 'string', 'max:150'],
            'mobile_number' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:180'],
            'gst_number' => ['required', 'string', 'max:40'],
            'petroleum_licence_number' => ['required', 'string', 'max:100'],
            'petroleum_licence_details' => ['nullable', 'string', 'max:500'],
            'business_address' => ['required', 'string', 'max:255'],
            'service_areas' => ['required', 'string', 'max:500'],
            'authorized_supply_details' => ['nullable', 'string', 'max:1000'],
            'tank_capacity_liters' => ['required', 'integer', 'min:500', 'max:500000'],
            'available_stock_liters' => ['required', 'numeric', 'min:0', 'max:500000'],
            'per_liter_price' => ['required', 'numeric', 'min:10', 'max:500'],
            'bulk_per_liter_price' => ['required', 'numeric', 'min:10', 'max:500'],
            'delivery_vehicles_summary' => ['nullable', 'string', 'max:255'],
            'bank_account_holder' => ['required', 'string', 'max:150'],
            'bank_name' => ['required', 'string', 'max:150'],
            'bank_account_number' => ['required', 'string', 'max:60'],
            'bank_ifsc' => ['required', 'string', 'max:30'],
            'upi_id' => ['nullable', 'string', 'max:120'],
            'driving_license' => ['nullable', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:255'],
            'location_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'location_lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $distributor = DB::transaction(function () use ($user, $validated): DieselDistributor {
            $distributor = DieselDistributor::create([
                'user_id' => $user->id,
                'company_name' => trim($validated['company_name']),
                'owner_name' => trim($validated['owner_name']),
                'distributor_name' => trim($validated['company_name']),
                'mobile_number' => trim($validated['mobile_number']),
                'email' => strtolower(trim($validated['email'])),
                'gst_number' => strtoupper(trim($validated['gst_number'])),
                'petroleum_licence_number' => strtoupper(trim($validated['petroleum_licence_number'])),
                'petroleum_licence_details' => $validated['petroleum_licence_details'] ?? null,
                'business_address' => trim($validated['business_address']),
                'service_areas' => trim($validated['service_areas']),
                'authorized_supply_details' => $validated['authorized_supply_details'] ?? null,
                'tank_capacity_liters' => (int) $validated['tank_capacity_liters'],
                'available_stock_liters' => (float) $validated['available_stock_liters'],
                'per_liter_price' => (float) $validated['per_liter_price'],
                'bulk_per_liter_price' => (float) $validated['bulk_per_liter_price'],
                'delivery_vehicles_summary' => $validated['delivery_vehicles_summary'] ?? null,
                'bank_account_holder' => trim($validated['bank_account_holder']),
                'bank_name' => trim($validated['bank_name']),
                'bank_account_number' => trim($validated['bank_account_number']),
                'bank_ifsc' => strtoupper(trim($validated['bank_ifsc'])),
                'upi_id' => ! empty($validated['upi_id']) ? trim($validated['upi_id']) : null,
                'driving_license' => ! empty($validated['driving_license']) ? strtoupper(trim($validated['driving_license'])) : null,
                'location' => trim($validated['location'] ?? $validated['business_address']),
                'location_lat' => $validated['location_lat'] ?? null,
                'location_lng' => $validated['location_lng'] ?? null,
                'verification_status' => DieselDistributor::VERIFICATION_PENDING,
                'is_active' => true,
            ]);

            $distributor->documents()->create([
                'document_type' => 'petroleum_licence',
                'document_number' => $distributor->petroleum_licence_number,
                'verification_status' => 'pending',
            ]);

            $distributor->documents()->create([
                'document_type' => 'gst_certificate',
                'document_number' => $distributor->gst_number,
                'verification_status' => 'pending',
            ]);

            return $distributor;
        });

        $distributor->load(['documents', 'vehicles', 'drivers']);

        return response()->json([
            'message' => 'Distributor registration submitted for Admin verification.',
            'distributor' => $distributor,
        ], 201);
    }

    public function updateStockAndPrice(Request $request): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $validated = $request->validate([
            'available_stock_liters' => ['required', 'numeric', 'min:0', 'max:500000'],
            'per_liter_price' => ['required', 'numeric', 'min:10', 'max:500'],
            'bulk_per_liter_price' => ['required', 'numeric', 'min:10', 'max:500'],
        ]);

        $distributor->update([
            'available_stock_liters' => (float) $validated['available_stock_liters'],
            'per_liter_price' => (float) $validated['per_liter_price'],
            'bulk_per_liter_price' => (float) $validated['bulk_per_liter_price'],
        ]);

        return response()->json([
            'message' => 'Stock and selling prices updated.',
            'distributor' => $distributor,
        ]);
    }

    public function storeVehicle(Request $request): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $validated = $request->validate([
            'registration_number' => ['required', 'string', 'max:50'],
            'vehicle_type' => ['required', 'string', 'max:80'],
            'tanker_capacity_liters' => ['required', 'integer', 'min:100', 'max:100000'],
            'pesc_approval_number' => ['nullable', 'string', 'max:100'],
        ]);

        $vehicle = $distributor->vehicles()->create([
            'registration_number' => strtoupper(trim($validated['registration_number'])),
            'vehicle_type' => trim($validated['vehicle_type']),
            'tanker_capacity_liters' => (int) $validated['tanker_capacity_liters'],
            'pesc_approval_number' => ! empty($validated['pesc_approval_number']) ? strtoupper(trim($validated['pesc_approval_number'])) : null,
            'is_active' => true,
        ]);

        return response()->json([
            'message' => 'Delivery tanker vehicle added.',
            'vehicle' => $vehicle,
        ], 201);
    }

    public function updateVehicle(Request $request, int $id): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $vehicle = $distributor->vehicles()->find($id);
        if (! $vehicle) {
            return response()->json(['message' => 'Tanker vehicle not found for your distributorship.'], 404);
        }

        $validated = $request->validate([
            'registration_number' => ['required', 'string', 'max:50'],
            'vehicle_type' => ['required', 'string', 'max:80'],
            'tanker_capacity_liters' => ['required', 'integer', 'min:100', 'max:100000'],
            'pesc_approval_number' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $vehicle->update([
            'registration_number' => strtoupper(trim($validated['registration_number'])),
            'vehicle_type' => trim($validated['vehicle_type']),
            'tanker_capacity_liters' => (int) $validated['tanker_capacity_liters'],
            'pesc_approval_number' => ! empty($validated['pesc_approval_number']) ? strtoupper(trim($validated['pesc_approval_number'])) : null,
            'is_active' => $validated['is_active'] ?? $vehicle->is_active,
        ]);

        return response()->json([
            'message' => 'Tanker vehicle updated.',
            'vehicle' => $vehicle,
        ]);
    }

    public function deleteVehicle(Request $request, int $id): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $vehicle = $distributor->vehicles()->find($id);
        if (! $vehicle) {
            return response()->json(['message' => 'Tanker vehicle not found for your distributorship.'], 404);
        }

        $hasActiveOrder = DieselOrder::query()
            ->where('assigned_vehicle_id', $vehicle->id)
            ->whereIn('status', [
                DieselOrder::STATUS_ORDER_ACCEPTED,
                DieselOrder::STATUS_DRIVER_ASSIGNED,
                DieselOrder::STATUS_OUT_FOR_DELIVERY,
            ])
            ->exists();

        if ($hasActiveOrder) {
            return response()->json([
                'message' => 'Cannot delete a tanker vehicle assigned to an active delivery.',
            ], 422);
        }

        $vehicle->delete();

        return response()->json([
            'message' => 'Tanker vehicle deleted.',
        ]);
    }

    public function storeDriver(Request $request): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile_number' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:180'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'license_number' => ['required', 'string', 'max:80'],
            'vehicle_id' => ['nullable', 'integer', 'exists:diesel_vehicles,id'],
            'profile_photo_url' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['vehicle_id']) && ! $distributor->vehicles()->where('id', $validated['vehicle_id'])->exists()) {
            return response()->json(['message' => 'Selected tanker vehicle does not belong to your distributorship.'], 422);
        }

        $normalizedEmail = strtolower(trim($validated['email']));

        [$driver, $driverUser] = DB::transaction(function () use (
            $distributor,
            $validated,
            $normalizedEmail
        ): array {
            $driverUser = User::query()->where('email', $normalizedEmail)->first();

            if (! $driverUser && ! empty($validated['password'])) {
                $driverUser = User::create([
                    'name' => trim($validated['name']),
                    'email' => $normalizedEmail,
                    'phone' => trim($validated['mobile_number']),
                    'role' => User::ROLE_DRIVER,
                    'is_active' => true,
                    'password' => $validated['password'],
                ]);
            }

            $driver = $distributor->drivers()->create([
                'user_id' => $driverUser?->id,
                'vehicle_id' => $validated['vehicle_id'] ?? null,
                'name' => trim($validated['name']),
                'mobile_number' => trim($validated['mobile_number']),
                'email' => $normalizedEmail,
                'license_number' => strtoupper(trim($validated['license_number'])),
                'profile_photo_url' => $validated['profile_photo_url'] ?? null,
                'is_active' => true,
            ]);

            return [$driver, $driverUser];
        });

        $driver->load(['vehicle', 'latestGps', 'user:id,name,email,role']);

        if ($driverUser) {
            UserNotification::create([
                'user_id' => $driverUser->id,
                'actor_id' => $request->user()->id,
                'type' => UserNotification::TYPE_DIESEL_DRIVER_WELCOME,
                'title' => "Welcome to {$distributor->company_name} Fleet",
                'message' => "You have been added as a GOZOO diesel delivery driver by {$distributor->company_name}. Open the Diesel Driver Panel to view your assigned deliveries.",
            ]);
        }

        $emailSent = false;
        try {
            Mail::to($normalizedEmail)->send(new DieselDriverCredentialsMail(
                driver: $driver,
                distributor: $distributor,
            ));
            $emailSent = true;
        } catch (\Throwable $e) {
            Log::warning('Failed to send diesel driver welcome email.', [
                'driver_id' => $driver->id,
                'email' => $normalizedEmail,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Delivery driver added and welcome email sent.',
            'driver' => $driver,
            'email_sent' => $emailSent,
        ], 201);
    }

    public function updateDriver(Request $request, int $id): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $driver = $distributor->drivers()->find($id);
        if (! $driver) {
            return response()->json(['message' => 'Driver not found for your distributorship.'], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile_number' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:180'],
            'license_number' => ['required', 'string', 'max:80'],
            'vehicle_id' => ['nullable', 'integer', 'exists:diesel_vehicles,id'],
            'profile_photo_url' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['vehicle_id']) && ! $distributor->vehicles()->where('id', $validated['vehicle_id'])->exists()) {
            return response()->json(['message' => 'Selected tanker vehicle does not belong to your distributorship.'], 422);
        }

        $normalizedEmail = strtolower(trim($validated['email']));
        $linkedUser = User::query()->where('email', $normalizedEmail)->first();

        $driver->update([
            'user_id' => $linkedUser?->id ?? $driver->user_id,
            'vehicle_id' => $validated['vehicle_id'] ?? null,
            'name' => trim($validated['name']),
            'mobile_number' => trim($validated['mobile_number']),
            'email' => $normalizedEmail,
            'license_number' => strtoupper(trim($validated['license_number'])),
            'profile_photo_url' => $validated['profile_photo_url'] ?? $driver->profile_photo_url,
            'is_active' => $validated['is_active'] ?? $driver->is_active,
        ]);

        $driver->load(['vehicle', 'latestGps', 'user:id,name,email,role']);

        return response()->json([
            'message' => 'Delivery driver updated.',
            'driver' => $driver,
        ]);
    }

    public function deleteDriver(Request $request, int $id): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $driver = $distributor->drivers()->find($id);
        if (! $driver) {
            return response()->json(['message' => 'Driver not found for your distributorship.'], 404);
        }

        $hasActiveOrder = DieselOrder::query()
            ->where('assigned_driver_id', $driver->id)
            ->whereIn('status', [
                DieselOrder::STATUS_ORDER_ACCEPTED,
                DieselOrder::STATUS_DRIVER_ASSIGNED,
                DieselOrder::STATUS_OUT_FOR_DELIVERY,
            ])
            ->exists();

        if ($hasActiveOrder) {
            return response()->json([
                'message' => 'Cannot delete a driver assigned to an active delivery.',
            ], 422);
        }

        $driver->delete();

        return response()->json([
            'message' => 'Delivery driver deleted.',
        ]);
    }

    public function liveTracking(Request $request): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['drivers' => []]);
        }

        $drivers = $distributor->drivers()
            ->with(['vehicle', 'latestGps'])
            ->get()
            ->map(function (DieselDriver $driver) use ($distributor) {
                $activeOrder = DieselOrder::query()
                    ->where('distributor_id', $distributor->id)
                    ->where('assigned_driver_id', $driver->id)
                    ->whereIn('status', [
                        DieselOrder::STATUS_DRIVER_ASSIGNED,
                        DieselOrder::STATUS_OUT_FOR_DELIVERY,
                    ])
                    ->latest('driver_assigned_at')
                    ->first([
                        'id',
                        'order_number',
                        'customer_name',
                        'mobile_number',
                        'delivery_address',
                        'delivery_lat',
                        'delivery_lng',
                        'quantity_liters',
                        'status',
                        'current_driver_lat',
                        'current_driver_lng',
                        'gps_updated_at',
                        'eta_minutes',
                    ]);

                $lat = $activeOrder?->current_driver_lat ?? $driver->latestGps?->latitude;
                $lng = $activeOrder?->current_driver_lng ?? $driver->latestGps?->longitude;
                $updatedAt = $activeOrder?->gps_updated_at ?? $driver->latestGps?->recorded_at;

                return [
                    'id' => $driver->id,
                    'name' => $driver->name,
                    'mobile_number' => $driver->mobile_number,
                    'email' => $driver->email,
                    'license_number' => $driver->license_number,
                    'is_active' => $driver->is_active,
                    'vehicle' => $driver->vehicle,
                    'latitude' => $lat !== null ? (float) $lat : null,
                    'longitude' => $lng !== null ? (float) $lng : null,
                    'speed_kmh' => $driver->latestGps?->speed_kmh,
                    'gps_updated_at' => $updatedAt?->toIso8601String(),
                    'active_order' => $activeOrder,
                ];
            });

        return response()->json([
            'drivers' => $drivers,
        ]);
    }

    public function decideOrder(Request $request, int $id): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        if (! $distributor->isApproved()) {
            return response()->json([
                'message' => 'Your distributor account must be verified by Admin before accepting orders.',
            ], 403);
        }

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'reject'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $result = DB::transaction(function () use ($id, $distributor, $validated, $request): array {
            $lockedDistributor = DieselDistributor::query()->lockForUpdate()->findOrFail($distributor->id);
            $order = DieselOrder::query()->lockForUpdate()->find($id);

            if (! $order) {
                return ['error' => 'Order not found.', 'status' => 404];
            }

            if ($order->distributor_id !== null && $order->distributor_id !== $lockedDistributor->id) {
                return ['error' => 'This order has already been accepted by another distributor.', 'status' => 422];
            }

            if ($order->status !== DieselOrder::STATUS_ORDER_PLACED) {
                return ['error' => 'This order has already been accepted or processed.', 'status' => 422];
            }

            if ($validated['decision'] === 'accept') {
                if ($lockedDistributor->available_stock_liters < $order->quantity_liters) {
                    return [
                        'error' => "Insufficient stock ({$lockedDistributor->available_stock_liters} Ltr available, {$order->quantity_liters} Ltr requested).",
                        'status' => 422,
                    ];
                }

                $lockedDistributor->decrement('available_stock_liters', $order->quantity_liters);
                $order->distributor_id = $lockedDistributor->id;
                $order->status = DieselOrder::STATUS_ORDER_ACCEPTED;
                $order->accepted_at = now();
                $order->save();
                $order->recordStatusHistory(
                    DieselOrder::STATUS_ORDER_ACCEPTED,
                    "Accepted by {$lockedDistributor->company_name}.",
                    $request->user()->id
                );

                return ['message' => 'Order accepted. Assigned exclusively to your distributorship.', 'order' => $order, 'status' => 200];
            }

            if ($order->distributor_id === null) {
                return ['message' => 'Order skipped. It remains open for other distributors.', 'order' => $order, 'status' => 200];
            }

            $order->status = DieselOrder::STATUS_CANCELLED;
            $order->cancellation_reason = ! empty($validated['reason'])
                ? trim($validated['reason'])
                : "Rejected by {$lockedDistributor->company_name}.";
            $order->cancelled_at = now();
            $order->save();
            $order->recordStatusHistory(
                DieselOrder::STATUS_CANCELLED,
                $order->cancellation_reason,
                $request->user()->id
            );

            return ['message' => 'Order rejected.', 'order' => $order, 'status' => 200];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        $order = $result['order']->load(['assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']);

        return response()->json([
            'message' => $result['message'],
            'order' => $order,
        ]);
    }

    public function assignDriver(Request $request, int $id): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor || ! $distributor->isApproved()) {
            return response()->json(['message' => 'Verified distributor account required.'], 403);
        }

        $validated = $request->validate([
            'driver_id' => ['required', 'integer', 'exists:diesel_drivers,id'],
            'vehicle_id' => ['required', 'integer', 'exists:diesel_vehicles,id'],
        ]);

        $order = DieselOrder::find($id);
        if (! $order || $order->distributor_id !== $distributor->id) {
            return response()->json(['message' => 'Order not found for your distributorship.'], 404);
        }

        if (! in_array($order->status, [DieselOrder::STATUS_ORDER_ACCEPTED, DieselOrder::STATUS_DRIVER_ASSIGNED], true)) {
            return response()->json(['message' => 'Order must be accepted before assigning a driver.'], 422);
        }

        $driver = $distributor->drivers()->find($validated['driver_id']);
        $vehicle = $distributor->vehicles()->find($validated['vehicle_id']);
        if (! $driver || ! $vehicle) {
            return response()->json(['message' => 'Driver or vehicle does not belong to your distributorship.'], 422);
        }

        $order->update([
            'assigned_driver_id' => $driver->id,
            'assigned_vehicle_id' => $vehicle->id,
            'status' => DieselOrder::STATUS_DRIVER_ASSIGNED,
            'driver_assigned_at' => now(),
        ]);

        $order->recordStatusHistory(
            DieselOrder::STATUS_DRIVER_ASSIGNED,
            "Driver {$driver->name} ({$vehicle->registration_number}) assigned.",
            $request->user()->id
        );

        $driverUser = $driver->user ?: (! empty($driver->email)
            ? User::query()->where('email', strtolower(trim($driver->email)))->first()
            : null);

        if ($driverUser) {
            UserNotification::create([
                'user_id' => $driverUser->id,
                'actor_id' => $request->user()->id,
                'type' => UserNotification::TYPE_DIESEL_DRIVER_ASSIGNED,
                'title' => "New Diesel Delivery Assigned: {$order->order_number}",
                'message' => "{$distributor->company_name} assigned you {$order->quantity_liters} Ltr diesel delivery to {$order->customer_name} ({$order->delivery_address}) with tanker {$vehicle->registration_number}.",
            ]);
        }

        $targetEmail = $driver->email ?: $driverUser?->email;
        if (! empty($targetEmail)) {
            try {
                Mail::to($targetEmail)->send(new DieselDriverAssignedMail(
                    driver: $driver,
                    distributor: $distributor,
                    order: $order,
                    vehicle: $vehicle,
                ));
            } catch (\Throwable $e) {
                Log::warning('Failed to send diesel driver assignment email.', [
                    'order_id' => $order->id,
                    'driver_id' => $driver->id,
                    'email' => $targetEmail,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $order->load(['assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']);

        return response()->json([
            'message' => 'Driver and tanker vehicle assigned. Driver notified via bell and email.',
            'order' => $order,
        ]);
    }
}
