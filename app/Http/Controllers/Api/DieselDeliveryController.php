<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DieselDistributor;
use App\Models\DieselOrder;
use App\Models\DieselPayment;
use App\Models\DieselProduct;
use App\Models\DieselSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DieselDeliveryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $settings = DieselSetting::current();

        $products = DieselProduct::query()->where('is_active', true)->orderBy('min_quantity_liters')->get();

        $distributors = DieselDistributor::query()
            ->where('verification_status', DieselDistributor::VERIFICATION_APPROVED)
            ->where('is_active', true)
            ->with(['vehicles:id,distributor_id,registration_number,vehicle_type,tanker_capacity_liters'])
            ->orderByDesc('created_at')
            ->get([
                'id',
                'company_name',
                'distributor_name',
                'mobile_number',
                'location',
                'service_areas',
                'tank_capacity_liters',
                'available_stock_liters',
                'per_liter_price',
                'bulk_per_liter_price',
                'location_lat',
                'location_lng',
                'verification_status',
            ]);

        $myOrders = [];
        if ($user) {
            $myOrders = DieselOrder::query()
                ->where('customer_id', $user->id)
                ->with([
                    'distributor:id,company_name,distributor_name,mobile_number,location',
                    'assignedDriver:id,name,mobile_number,license_number,profile_photo_url',
                    'assignedVehicle:id,registration_number,vehicle_type,tanker_capacity_liters',
                    'statusHistories',
                    'payment',
                ])
                ->latest()
                ->get();
        }

        return response()->json([
            'settings' => [
                'standard_price_per_liter' => $settings->standard_price_per_liter,
                'bulk_price_per_liter' => $settings->bulk_price_per_liter,
                'delivery_charge_standard' => $settings->delivery_charge_standard,
                'delivery_charge_bulk' => $settings->delivery_charge_bulk,
                'tax_percent' => $settings->tax_percent,
                'allowed_payment_methods' => $settings->allowedPaymentMethods(),
            ],
            'products' => $products,
            'distributors' => $distributors,
            'my_orders' => $myOrders,
        ]);
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $user = $request->user();
        $settings = DieselSetting::current();
        $allowedPayments = $settings->allowedPaymentMethods();

        $serviceType = $request->input('service_type', DieselOrder::SERVICE_DELIVERY);
        $minQty = $serviceType === DieselOrder::SERVICE_BULK ? DieselOrder::BULK_MIN_LITERS : 10;

        $validated = $request->validate([
            'service_type' => ['required', Rule::in([DieselOrder::SERVICE_DELIVERY, DieselOrder::SERVICE_BULK])],
            'customer_name' => ['required', 'string', 'max:150'],
            'mobile_number' => ['required', 'string', 'max:30'],
            'diesel_type' => ['nullable', 'string', 'max:80'],
            'fuel_type' => ['nullable', Rule::in([DieselOrder::FUEL_TYPE_DIESEL])],
            'quantity_liters' => ['required', 'numeric', "min:{$minQty}", 'max:100000'],
            'delivery_address' => ['required', 'string', 'max:500'],
            'delivery_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'delivery_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'delivery_date' => ['required', 'date', 'after_or_equal:today'],
            'delivery_time' => ['required', 'string', 'max:20'],
            'vehicle_machinery_details' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in($allowedPayments)],
            'distributor_id' => ['nullable', 'integer', 'exists:diesel_distributors,id'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'transaction_ref' => ['nullable', 'string', 'max:120'],
        ], [
            'fuel_type.in' => 'Only Diesel fuel type can be ordered.',
            'quantity_liters.min' => $serviceType === DieselOrder::SERVICE_BULK
                ? 'Bulk Diesel Supply requires a minimum order of 1,000 litres.'
                : 'Minimum diesel order quantity is 10 litres.',
            'payment_method.in' => 'Selected payment method is currently disabled by Admin.',
        ]);

        if (! empty($validated['idempotency_key'])) {
            $existing = DieselOrder::query()
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first();
            if ($existing) {
                $existing->load(['distributor', 'assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']);

                return response()->json([
                    'message' => 'Order already submitted.',
                    'order' => $existing,
                ], 200);
            }
        }

        $distributor = null;
        if (! empty($validated['distributor_id'])) {
            $distributor = DieselDistributor::query()
                ->where('id', (int) $validated['distributor_id'])
                ->where('verification_status', DieselDistributor::VERIFICATION_APPROVED)
                ->where('is_active', true)
                ->first();

            if (! $distributor) {
                return response()->json([
                    'message' => 'Selected distributor is not verified or active.',
                ], 422);
            }
        }

        // Prevent accidental duplicate submission within 60 seconds
        $duplicate = DieselOrder::query()
            ->where('customer_id', $user->id)
            ->where('service_type', $validated['service_type'])
            ->where('quantity_liters', (float) $validated['quantity_liters'])
            ->where('delivery_address', trim($validated['delivery_address']))
            ->where('delivery_date', $validated['delivery_date'])
            ->where('status', DieselOrder::STATUS_ORDER_PLACED)
            ->where('created_at', '>=', now()->subMinute())
            ->exists();

        if ($duplicate) {
            return response()->json([
                'message' => 'Duplicate order detected. Please check your existing orders.',
            ], 422);
        }

        $quantity = round((float) $validated['quantity_liters'], 2);
        $isBulk = $validated['service_type'] === DieselOrder::SERVICE_BULK;

        $pricePerLiter = $distributor
            ? ($isBulk ? $distributor->bulk_per_liter_price : $distributor->per_liter_price)
            : ($isBulk ? $settings->bulk_price_per_liter : $settings->standard_price_per_liter);

        $deliveryCharge = $isBulk ? $settings->delivery_charge_bulk : $settings->delivery_charge_standard;
        $subtotal = round($quantity * $pricePerLiter, 2);
        $taxAmount = round(($subtotal * $settings->tax_percent) / 100, 2);
        $commissionAmount = round(($subtotal * $settings->commission_percent) / 100, 2);
        $totalAmount = round($subtotal + $deliveryCharge + $taxAmount, 2);

        $product = DieselProduct::query()->where('service_type', $validated['service_type'])->first();

        $order = DB::transaction(function () use (
            $user,
            $distributor,
            $product,
            $validated,
            $quantity,
            $pricePerLiter,
            $subtotal,
            $deliveryCharge,
            $taxAmount,
            $commissionAmount,
            $totalAmount,
            $isBulk
        ): DieselOrder {
            $orderNumber = 'GZ-DSL-'.strtoupper(Str::random(6));

            $order = DieselOrder::create([
                'order_number' => $orderNumber,
                'customer_id' => $user->id,
                'distributor_id' => $distributor?->id,
                'product_id' => $product?->id,
                'service_type' => $validated['service_type'],
                'customer_name' => trim($validated['customer_name']),
                'mobile_number' => trim($validated['mobile_number']),
                'diesel_type' => ! empty($validated['diesel_type'])
                    ? trim($validated['diesel_type'])
                    : ($isBulk ? 'Bulk Industrial Diesel (HSD)' : 'Standard Diesel (HSD)'),
                'fuel_type' => DieselOrder::FUEL_TYPE_DIESEL,
                'quantity_liters' => $quantity,
                'price_per_liter' => $pricePerLiter,
                'subtotal_amount' => $subtotal,
                'delivery_charge' => $deliveryCharge,
                'tax_amount' => $taxAmount,
                'commission_amount' => $commissionAmount,
                'total_amount' => $totalAmount,
                'delivery_address' => trim($validated['delivery_address']),
                'delivery_lat' => $validated['delivery_lat'] ?? null,
                'delivery_lng' => $validated['delivery_lng'] ?? null,
                'delivery_date' => $validated['delivery_date'],
                'delivery_time' => trim($validated['delivery_time']),
                'vehicle_machinery_details' => ! empty($validated['vehicle_machinery_details'])
                    ? trim($validated['vehicle_machinery_details'])
                    : null,
                'payment_method' => $validated['payment_method'],
                'status' => DieselOrder::STATUS_ORDER_PLACED,
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ]);

            $order->recordStatusHistory(
                DieselOrder::STATUS_ORDER_PLACED,
                'Order placed by customer.',
                $user->id
            );

            $isPaidOnline = in_array($validated['payment_method'], ['upi', 'online'], true)
                && ! empty($validated['transaction_ref']);

            DieselPayment::create([
                'order_id' => $order->id,
                'user_id' => $user->id,
                'payment_method' => $validated['payment_method'],
                'amount' => $totalAmount,
                'transaction_ref' => $validated['transaction_ref'] ?? null,
                'idempotency_key' => ! empty($validated['idempotency_key']) ? 'pay_'.$validated['idempotency_key'] : null,
                'status' => $isPaidOnline ? DieselPayment::STATUS_PAID : DieselPayment::STATUS_PENDING,
                'paid_at' => $isPaidOnline ? now() : null,
            ]);

            return $order;
        });

        $order->load(['distributor', 'assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']);

        return response()->json([
            'message' => 'Diesel order placed successfully.',
            'order' => $order,
        ], 201);
    }

    public function cancelOrder(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $order = DieselOrder::with('payment')->find($id);

        if (! $order) {
            return response()->json(['message' => 'Diesel order not found.'], 404);
        }

        if ($order->customer_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'Not authorized to cancel this order.'], 403);
        }

        if (! $user->isAdmin() && ! $order->canBeCancelledByCustomer()) {
            return response()->json([
                'message' => 'Order can only be cancelled within 10 minutes of placement while still in Order Placed status.',
            ], 422);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($order, $validated, $user): void {
            $order->status = DieselOrder::STATUS_CANCELLED;
            $order->cancellation_reason = ! empty($validated['reason'])
                ? trim($validated['reason'])
                : 'Cancelled by customer within 10-minute window.';
            $order->cancelled_at = now();
            $order->save();

            $order->recordStatusHistory(
                DieselOrder::STATUS_CANCELLED,
                $order->cancellation_reason,
                $user->id
            );

            if ($order->payment && $order->payment->status === DieselPayment::STATUS_PAID) {
                $order->payment->update(['status' => DieselPayment::STATUS_REFUNDED]);
            }
        });

        $order->load(['distributor', 'assignedDriver', 'assignedVehicle', 'statusHistories', 'payment']);

        return response()->json([
            'message' => 'Diesel order cancelled.',
            'order' => $order,
        ]);
    }

    public function trackOrder(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $order = DieselOrder::with([
            'distributor:id,company_name,distributor_name,mobile_number,location,location_lat,location_lng',
            'assignedDriver:id,user_id,name,mobile_number,license_number,profile_photo_url',
            'assignedVehicle:id,registration_number,vehicle_type,tanker_capacity_liters',
            'statusHistories',
            'payment',
        ])->find($id);

        if (! $order) {
            return response()->json(['message' => 'Diesel order not found.'], 404);
        }

        $isOwner = $order->customer_id === $user->id;
        $isAssignedDriver = $order->assignedDriver && $order->assignedDriver->user_id === $user->id;
        $isDistributorOwner = $order->distributor && $order->distributor->user_id === $user->id;

        if (! $isOwner && ! $isAssignedDriver && ! $isDistributorOwner && ! $user->isAdmin()) {
            return response()->json(['message' => 'Only the order owner can view live GPS tracking.'], 403);
        }

        $recentPoints = $order->gpsTrackings()->limit(20)->get();

        return response()->json([
            'order' => $order,
            'gps_points' => $recentPoints,
        ]);
    }
}
