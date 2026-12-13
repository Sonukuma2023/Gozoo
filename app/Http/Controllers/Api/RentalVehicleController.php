<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentalSetting;
use App\Models\RentalVehicle;
use App\Services\Rentals\RentalAvailabilityService;
use App\Services\Rentals\RentalPricingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RentalVehicleController extends Controller
{
    public function __construct(
        private readonly RentalAvailabilityService $availability,
        private readonly RentalPricingService $pricing,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $settings = RentalSetting::current();

        $query = RentalVehicle::query()
            ->where('approval_status', RentalVehicle::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->whereHas('owner', function ($q) {
                $q->where('kyc_status', 'verified')->where('status', 'active');
            })
            ->with([
                'owner:id,full_name,city,state,kyc_status,status,verified_at',
                'images',
                'features',
                'documents',
            ]);

        if ($request->filled('vehicle_type')) {
            $query->where('vehicle_type', $request->string('vehicle_type')->lower()->value());
        }
        if ($request->filled('city')) {
            $city = trim((string) $request->input('city'));
            $query->where(function ($q) use ($city) {
                $q->where('city', 'like', "%{$city}%")
                    ->orWhere('pickup_address', 'like', "%{$city}%");
            });
        }
        if ($request->filled('location')) {
            $loc = trim((string) $request->input('location'));
            $query->where(function ($q) use ($loc) {
                $q->where('pickup_address', 'like', "%{$loc}%")
                    ->orWhere('city', 'like', "%{$loc}%");
            });
        }
        if ($request->filled('brand')) {
            $query->where('brand', 'like', '%'.trim((string) $request->input('brand')).'%');
        }
        if ($request->filled('fuel_type')) {
            $query->where('fuel_type', $request->input('fuel_type'));
        }
        if ($request->filled('transmission')) {
            $query->where('transmission', $request->input('transmission'));
        }
        if ($request->filled('min_price')) {
            $query->where('daily_price', '>=', (float) $request->input('min_price'));
        }
        if ($request->filled('max_price')) {
            $query->where('daily_price', '<=', (float) $request->input('max_price'));
        }
        if ($request->filled('min_rating')) {
            $query->where('rating_avg', '>=', (float) $request->input('min_rating'));
        }

        $vehicles = $query->latest()->get()->filter(function (RentalVehicle $v) {
            return $v->hasValidComplianceDocuments();
        });

        $pickupAt = $request->filled('pickup_at') ? Carbon::parse((string) $request->input('pickup_at'))->utc() : null;
        $returnAt = $request->filled('return_at') ? Carbon::parse((string) $request->input('return_at'))->utc() : null;

        if ($pickupAt && $returnAt && $returnAt->gt($pickupAt)) {
            $vehicles = $vehicles->filter(function (RentalVehicle $v) use ($pickupAt, $returnAt) {
                return $this->availability->isVehicleAvailable($v, $pickupAt, $returnAt);
            });
        }

        // Strip private document numbers/paths from public payload
        $sanitized = $vehicles->values()->map(function (RentalVehicle $v) use ($pickupAt, $returnAt, $settings) {
            $arr = $v->toArray();
            unset($arr['documents']);
            $arr['compliance_verified'] = true;
            if ($pickupAt && $returnAt && $returnAt->gt($pickupAt)) {
                $arr['price_preview'] = $this->pricing->calculate($v, $pickupAt, $returnAt, $settings);
            }
            return $arr;
        });

        return response()->json([
            'vehicles' => $sanitized,
            'settings' => [
                'customer_platform_fee' => $settings->customer_platform_fee,
                'min_rental_hours' => $settings->min_rental_hours,
                'max_rental_days' => $settings->max_rental_days,
                'supported_payment_methods' => $settings->supportedPaymentMethods(),
                'cancellation_policy' => $settings->cancellation_policy,
                'refund_policy' => $settings->refund_policy,
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $vehicle = RentalVehicle::query()
            ->with([
                'owner:id,full_name,city,state,kyc_status,status,verified_at',
                'images',
                'features',
                'documents',
                'reviews.customer:id,name',
            ])
            ->find($id);

        if (! $vehicle || ! $vehicle->isPubliclyBookable()) {
            return response()->json(['message' => 'Rental vehicle not found or not available.'], 404);
        }

        $settings = RentalSetting::current();
        $data = $vehicle->toArray();
        unset($data['documents']); // Protect private RC/insurance/permit file paths

        return response()->json([
            'vehicle' => $data,
            'settings' => [
                'customer_platform_fee' => $settings->customer_platform_fee,
                'min_rental_hours' => $settings->min_rental_hours,
                'max_rental_days' => $settings->max_rental_days,
                'cancellation_policy' => $settings->cancellation_policy,
                'refund_policy' => $settings->refund_policy,
                'supported_payment_methods' => $settings->supportedPaymentMethods(),
            ],
        ]);
    }

    public function availability(Request $request, int $id): JsonResponse
    {
        $vehicle = RentalVehicle::with(['owner', 'documents'])->find($id);
        if (! $vehicle || ! $vehicle->isPubliclyBookable()) {
            return response()->json(['message' => 'Rental vehicle not found or unavailable.'], 404);
        }

        $validated = $request->validate([
            'pickup_at' => ['required', 'date'],
            'return_at' => ['required', 'date', 'after:pickup_at'],
        ]);

        $pickupAt = Carbon::parse($validated['pickup_at'])->utc();
        $returnAt = Carbon::parse($validated['return_at'])->utc();

        $error = $this->availability->checkEligibilityAndAvailability($vehicle, $pickupAt, $returnAt);
        $pricing = $error === null ? $this->pricing->calculate($vehicle, $pickupAt, $returnAt) : null;

        return response()->json([
            'available' => $error === null,
            'message' => $error ?? 'Vehicle is available for selected dates.',
            'pricing' => $pricing,
        ]);
    }
}
