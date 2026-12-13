<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DieselDistributor;
use App\Models\DieselDriver;
use App\Models\DieselOrder;
use App\Models\DieselPayment;
use App\Models\DieselProduct;
use App\Models\DieselSetting;
use App\Models\DieselVehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminDieselController extends Controller
{
    public function index(): JsonResponse
    {
        $settings = DieselSetting::current();
        $products = DieselProduct::query()->orderBy('min_quantity_liters')->get();

        $distributors = DieselDistributor::query()
            ->with(['user:id,name,email', 'documents', 'vehicles', 'drivers'])
            ->latest()
            ->get();

        $orders = DieselOrder::query()
            ->with([
                'customer:id,name,email,phone',
                'distributor:id,company_name,mobile_number,location',
                'assignedDriver:id,name,mobile_number,license_number',
                'assignedVehicle:id,registration_number,vehicle_type,tanker_capacity_liters',
                'statusHistories',
                'payment',
            ])
            ->latest()
            ->get();

        $payments = DieselPayment::query()
            ->with(['order:id,order_number,customer_name,quantity_liters,status', 'user:id,name,email'])
            ->latest()
            ->get();

        return response()->json([
            'settings' => $settings,
            'products' => $products,
            'distributors' => $distributors,
            'orders' => $orders,
            'payments' => $payments,
            'summary' => [
                'total_orders' => $orders->count(),
                'active_deliveries' => $orders->whereIn('status', [
                    DieselOrder::STATUS_ORDER_ACCEPTED,
                    DieselOrder::STATUS_DRIVER_ASSIGNED,
                    DieselOrder::STATUS_OUT_FOR_DELIVERY,
                ])->count(),
                'delivered_liters' => round((float) $orders->where('status', DieselOrder::STATUS_DELIVERED)->sum('quantity_liters'), 2),
                'total_revenue' => round((float) $orders->where('status', '!=', DieselOrder::STATUS_CANCELLED)->sum('total_amount'), 2),
                'total_commission' => round((float) $orders->where('status', '!=', DieselOrder::STATUS_CANCELLED)->sum('commission_amount'), 2),
                'pending_distributors' => $distributors->where('verification_status', DieselDistributor::VERIFICATION_PENDING)->count(),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $settings = DieselSetting::current();

        $validated = $request->validate([
            'standard_price_per_liter' => ['required', 'numeric', 'min:10', 'max:500'],
            'bulk_price_per_liter' => ['required', 'numeric', 'min:10', 'max:500'],
            'delivery_charge_standard' => ['required', 'numeric', 'min:0', 'max:10000'],
            'delivery_charge_bulk' => ['required', 'numeric', 'min:0', 'max:50000'],
            'tax_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'commission_percent' => ['required', 'numeric', 'min:0', 'max:30'],
            'allow_upi' => ['required', 'boolean'],
            'allow_online' => ['required', 'boolean'],
            'allow_cash' => ['required', 'boolean'],
        ]);

        $settings->update($validated);

        DieselProduct::query()->where('slug', 'standard-diesel')->update([
            'price_per_liter' => $settings->standard_price_per_liter,
        ]);
        DieselProduct::query()->where('slug', 'bulk-industrial-diesel')->update([
            'price_per_liter' => $settings->bulk_price_per_liter,
        ]);

        return response()->json([
            'message' => 'Diesel pricing, delivery charges, and payment settings updated.',
            'settings' => $settings->fresh(),
        ]);
    }

    public function verifyDistributor(Request $request, int $id): JsonResponse
    {
        $distributor = DieselDistributor::with('documents')->find($id);
        if (! $distributor) {
            return response()->json(['message' => 'Distributor not found.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                DieselDistributor::VERIFICATION_APPROVED,
                DieselDistributor::VERIFICATION_REJECTED,
            ])],
            'admin_verification_note' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($distributor, $validated, $request): void {
            $distributor->update([
                'verification_status' => $validated['status'],
                'admin_verification_note' => $validated['admin_verification_note'] ?? null,
                'verified_at' => now(),
                'verified_by' => $request->user()->id,
            ]);

            $docStatus = $validated['status'] === DieselDistributor::VERIFICATION_APPROVED ? 'verified' : 'rejected';
            $distributor->documents()->update([
                'verification_status' => $docStatus,
                'admin_note' => $validated['admin_verification_note'] ?? null,
            ]);
        });

        return response()->json([
            'message' => $validated['status'] === DieselDistributor::VERIFICATION_APPROVED
                ? 'Distributor verified and approved.'
                : 'Distributor registration rejected.',
            'distributor' => $distributor->fresh(['documents', 'vehicles', 'drivers']),
        ]);
    }

    public function assignDriver(Request $request, int $id): JsonResponse
    {
        $order = DieselOrder::find($id);
        if (! $order) {
            return response()->json(['message' => 'Diesel order not found.'], 404);
        }

        $validated = $request->validate([
            'driver_id' => ['required', 'integer', 'exists:diesel_drivers,id'],
            'vehicle_id' => ['required', 'integer', 'exists:diesel_vehicles,id'],
        ]);

        $driver = DieselDriver::findOrFail($validated['driver_id']);
        $vehicle = DieselVehicle::findOrFail($validated['vehicle_id']);

        $order->update([
            'distributor_id' => $order->distributor_id ?? $driver->distributor_id,
            'assigned_driver_id' => $driver->id,
            'assigned_vehicle_id' => $vehicle->id,
            'status' => DieselOrder::STATUS_DRIVER_ASSIGNED,
            'driver_assigned_at' => now(),
        ]);

        $order->recordStatusHistory(
            DieselOrder::STATUS_DRIVER_ASSIGNED,
            "Admin assigned driver {$driver->name} ({$vehicle->registration_number}).",
            $request->user()->id
        );

        return response()->json([
            'message' => 'Driver assigned by Admin.',
            'order' => $order->fresh(['assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']),
        ]);
    }

    public function updatePaymentStatus(Request $request, int $id): JsonResponse
    {
        $payment = DieselPayment::find($id);
        if (! $payment) {
            return response()->json(['message' => 'Payment record not found.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                DieselPayment::STATUS_PENDING,
                DieselPayment::STATUS_PAID,
                DieselPayment::STATUS_FAILED,
                DieselPayment::STATUS_REFUNDED,
            ])],
        ]);

        $payment->update([
            'status' => $validated['status'],
            'paid_at' => $validated['status'] === DieselPayment::STATUS_PAID ? ($payment->paid_at ?? now()) : $payment->paid_at,
        ]);

        return response()->json([
            'message' => 'Payment status updated.',
            'payment' => $payment->fresh(),
        ]);
    }
}
