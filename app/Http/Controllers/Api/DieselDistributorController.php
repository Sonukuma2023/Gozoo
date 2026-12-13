<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DieselDistributor;
use App\Models\DieselDriver;
use App\Models\DieselOrder;
use App\Models\DieselPayment;
use App\Models\DieselVehicle;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DieselDistributorController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        $distributor = DieselDistributor::query()
            ->where('user_id', $user->id)
            ->with(['documents', 'vehicles', 'drivers.vehicle'])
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

    public function storeDriver(Request $request): JsonResponse
    {
        $distributor = DieselDistributor::query()->where('user_id', $request->user()->id)->first();
        if (! $distributor) {
            return response()->json(['message' => 'Distributor profile not found.'], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile_number' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:180'],
            'license_number' => ['required', 'string', 'max:80'],
            'vehicle_id' => ['nullable', 'integer', 'exists:diesel_vehicles,id'],
            'profile_photo_url' => ['nullable', 'string', 'max:500'],
        ]);

        $linkedUser = ! empty($validated['email'])
            ? User::query()->where('email', strtolower(trim($validated['email'])))->first()
            : null;

        $driver = $distributor->drivers()->create([
            'user_id' => $linkedUser?->id,
            'vehicle_id' => $validated['vehicle_id'] ?? null,
            'name' => trim($validated['name']),
            'mobile_number' => trim($validated['mobile_number']),
            'email' => ! empty($validated['email']) ? strtolower(trim($validated['email'])) : null,
            'license_number' => strtoupper(trim($validated['license_number'])),
            'profile_photo_url' => $validated['profile_photo_url'] ?? null,
            'is_active' => true,
        ]);

        $driver->load('vehicle');

        return response()->json([
            'message' => 'Delivery driver added.',
            'driver' => $driver,
        ], 201);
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

        $order->load(['assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']);

        return response()->json([
            'message' => 'Driver and tanker vehicle assigned.',
            'order' => $order,
        ]);
    }
}
