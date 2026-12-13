<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentalAvailabilityBlock;
use App\Models\RentalBooking;
use App\Models\RentalOwner;
use App\Models\RentalVehicle;
use App\Services\Rentals\RentalBookingService;
use App\Services\Rentals\RentalInspectionService;
use App\Services\Rentals\RentalNotificationService;
use App\Services\Rentals\RentalPaymentService;
use App\Services\Rentals\RentalPayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RentalOwnerController extends Controller
{
    public function __construct(
        private readonly RentalBookingService $bookingService,
        private readonly RentalInspectionService $inspectionService,
        private readonly RentalPaymentService $paymentService,
        private readonly RentalPayoutService $payoutService,
        private readonly RentalNotificationService $notifications,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $owner = RentalOwner::query()
            ->where('user_id', $request->user()->id)
            ->with(['kycDocuments', 'vehicles.images', 'vehicles.documents', 'vehicles.features', 'payouts'])
            ->first();

        if (! $owner) {
            return response()->json(['owner' => null]);
        }

        $bookings = RentalBooking::query()
            ->where('owner_id', $owner->id)
            ->with(['customer:id,name,email,phone', 'vehicle.images', 'deposit', 'payments', 'inspections'])
            ->latest()
            ->get();

        $balance = $this->payoutService->getOwnerBalanceSummary($owner);

        return response()->json([
            'owner' => $owner,
            'bookings' => $bookings,
            'balance' => $balance,
            'stats' => [
                'total_vehicles' => $owner->vehicles->count(),
                'pending_approval' => $owner->vehicles->where('approval_status', 'pending')->count(),
                'approved_vehicles' => $owner->vehicles->where('approval_status', 'approved')->count(),
                'total_bookings' => $bookings->count(),
                'active_rentals' => $bookings->where('booking_status', RentalBooking::STATUS_ACTIVE_RENTAL)->count(),
                'completed_rentals' => $bookings->where('booking_status', RentalBooking::STATUS_COMPLETED)->count(),
                'total_earnings' => $balance['total_earnings'],
                'pending_payouts' => $balance['available_balance'],
            ],
        ]);
    }

    public function submitKyc(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['required', 'string', 'max:120'],
            'bank_account_holder' => ['nullable', 'string', 'max:150'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'max:60'],
            'bank_ifsc' => ['nullable', 'string', 'max:30'],
            'upi_id' => ['nullable', 'string', 'max:120'],
            'documents' => ['nullable', 'array'],
            'documents.*.document_type' => ['required_with:documents', 'string', 'in:aadhaar,pan,driving_license,bank_proof'],
            'documents.*.document_number' => ['required_with:documents', 'string', 'max:100'],
            'documents.*.file_path' => ['nullable', 'string', 'max:500'],
        ]);

        $owner = DB::transaction(function () use ($user, $validated): RentalOwner {
            $owner = RentalOwner::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'full_name' => trim($validated['full_name']),
                    'phone' => trim($validated['phone']),
                    'address' => trim($validated['address']),
                    'city' => trim($validated['city']),
                    'state' => trim($validated['state']),
                    'bank_account_holder' => $validated['bank_account_holder'] ?? null,
                    'bank_name' => $validated['bank_name'] ?? null,
                    'bank_account_number' => $validated['bank_account_number'] ?? null,
                    'bank_ifsc' => ! empty($validated['bank_ifsc']) ? strtoupper(trim($validated['bank_ifsc'])) : null,
                    'upi_id' => $validated['upi_id'] ?? null,
                    'kyc_status' => RentalOwner::KYC_PENDING,
                    'status' => RentalOwner::STATUS_ACTIVE,
                ]
            );

            foreach ($validated['documents'] ?? [] as $doc) {
                $owner->kycDocuments()->updateOrCreate(
                    ['document_type' => $doc['document_type']],
                    [
                        'document_number' => strtoupper(trim($doc['document_number'])),
                        'file_path' => $doc['file_path'] ?? null,
                        'verification_status' => 'pending',
                    ]
                );
            }

            return $owner;
        });

        $this->notifications->notify(
            $user->id,
            'kyc_submitted',
            'Owner KYC Submitted',
            'Your rental owner KYC has been submitted for Admin verification.',
            null,
            $user->id
        );

        return response()->json([
            'message' => 'Owner KYC submitted for Admin verification.',
            'owner' => $owner->fresh('kycDocuments'),
        ], 201);
    }

    public function storeVehicle(Request $request): JsonResponse
    {
        $owner = RentalOwner::query()->where('user_id', $request->user()->id)->first();
        if (! $owner) {
            return response()->json(['message' => 'Complete owner KYC registration before listing a vehicle.'], 403);
        }

        if (! $owner->isVerifiedAndActive()) {
            return response()->json(['message' => 'Your owner account must be KYC-verified by Admin before publishing vehicles.'], 403);
        }

        $validated = $this->validateVehiclePayload($request);

        $vehicle = DB::transaction(function () use ($owner, $validated): RentalVehicle {
            $vehicle = $owner->vehicles()->create([
                'vehicle_type' => $validated['vehicle_type'],
                'brand' => trim($validated['brand']),
                'model' => trim($validated['model']),
                'year' => (int) $validated['year'],
                'registration_number' => strtoupper(trim($validated['registration_number'])),
                'fuel_type' => $validated['fuel_type'],
                'transmission' => $validated['transmission'],
                'color' => trim($validated['color']),
                'seats' => $validated['seats'] ?? ($validated['vehicle_type'] === 'bike' ? 2 : 5),
                'ac' => $validated['ac'] ?? ($validated['vehicle_type'] === 'car'),
                'engine_cc' => $validated['engine_cc'] ?? null,
                'mileage' => $validated['mileage'] ?? null,
                'hourly_price' => $validated['hourly_price'] ?? null,
                'daily_price' => (float) $validated['daily_price'],
                'security_deposit' => (float) $validated['security_deposit'],
                'minimum_rental_hours' => (int) ($validated['minimum_rental_hours'] ?? 4),
                'minimum_rental_days' => (int) ($validated['minimum_rental_days'] ?? 1),
                'maximum_rental_days' => (int) ($validated['maximum_rental_days'] ?? 30),
                'late_fee_per_hour' => (float) ($validated['late_fee_per_hour'] ?? 150),
                'city' => trim($validated['city']),
                'pickup_address' => trim($validated['pickup_address']),
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'description' => $validated['description'] ?? null,
                'approval_status' => RentalVehicle::APPROVAL_PENDING,
                'is_active' => true,
            ]);

            foreach ($validated['image_urls'] ?? [] as $idx => $url) {
                $vehicle->images()->create([
                    'image_path' => $url,
                    'is_primary' => $idx === 0,
                    'sort_order' => $idx,
                ]);
            }

            foreach ($validated['documents'] ?? [] as $doc) {
                $vehicle->documents()->create([
                    'document_type' => $doc['document_type'],
                    'document_number' => $doc['document_number'] ?? null,
                    'file_path' => $doc['file_path'] ?? null,
                    'expiry_date' => $doc['expiry_date'] ?? null,
                    'verification_status' => 'pending',
                ]);
            }

            foreach ($validated['features'] ?? [] as $feat) {
                $vehicle->features()->create(['feature_name' => trim($feat)]);
            }

            return $vehicle;
        });

        return response()->json([
            'message' => 'Rental vehicle submitted for Admin approval.',
            'vehicle' => $vehicle->fresh(['images', 'documents', 'features']),
        ], 201);
    }

    public function updateVehicle(Request $request, int $id): JsonResponse
    {
        $vehicle = RentalVehicle::with('owner')->find($id);
        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        if (! $vehicle->owner || $vehicle->owner->user_id !== $request->user()->id) {
            return response()->json(['message' => 'You do not own this rental vehicle.'], 403);
        }

        $validated = $this->validateVehiclePayload($request, $vehicle->id);
        $vehicle->update([
            'brand' => trim($validated['brand']),
            'model' => trim($validated['model']),
            'year' => (int) $validated['year'],
            'fuel_type' => $validated['fuel_type'],
            'transmission' => $validated['transmission'],
            'color' => trim($validated['color']),
            'seats' => $validated['seats'] ?? $vehicle->seats,
            'ac' => $validated['ac'] ?? $vehicle->ac,
            'engine_cc' => $validated['engine_cc'] ?? $vehicle->engine_cc,
            'mileage' => $validated['mileage'] ?? $vehicle->mileage,
            'hourly_price' => $validated['hourly_price'] ?? null,
            'daily_price' => (float) $validated['daily_price'],
            'security_deposit' => (float) $validated['security_deposit'],
            'minimum_rental_hours' => (int) ($validated['minimum_rental_hours'] ?? $vehicle->minimum_rental_hours),
            'maximum_rental_days' => (int) ($validated['maximum_rental_days'] ?? $vehicle->maximum_rental_days),
            'late_fee_per_hour' => (float) ($validated['late_fee_per_hour'] ?? $vehicle->late_fee_per_hour),
            'city' => trim($validated['city']),
            'pickup_address' => trim($validated['pickup_address']),
            'latitude' => $validated['latitude'] ?? $vehicle->latitude,
            'longitude' => $validated['longitude'] ?? $vehicle->longitude,
            'description' => $validated['description'] ?? $vehicle->description,
            'is_active' => $validated['is_active'] ?? $vehicle->is_active,
        ]);

        return response()->json(['message' => 'Vehicle updated.', 'vehicle' => $vehicle->fresh(['images', 'documents', 'features'])]);
    }

    public function deleteVehicle(Request $request, int $id): JsonResponse
    {
        $vehicle = RentalVehicle::with('owner')->find($id);
        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        if (! $vehicle->owner || $vehicle->owner->user_id !== $request->user()->id) {
            return response()->json(['message' => 'You do not own this rental vehicle.'], 403);
        }

        $vehicle->delete();

        return response()->json(['message' => 'Vehicle removed.']);
    }

    public function addAvailabilityBlock(Request $request, int $id): JsonResponse
    {
        $vehicle = RentalVehicle::with('owner')->find($id);
        if (! $vehicle || $vehicle->owner?->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Vehicle not found or unauthorized.'], 403);
        }

        $validated = $request->validate([
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'block_type' => ['required', 'in:maintenance,manual'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $block = $vehicle->availabilityBlocks()->create($validated);

        return response()->json(['message' => 'Availability block added.', 'block' => $block], 201);
    }

    public function bookings(Request $request): JsonResponse
    {
        $owner = RentalOwner::query()->where('user_id', $request->user()->id)->first();
        if (! $owner) {
            return response()->json(['bookings' => []]);
        }

        $bookings = RentalBooking::query()
            ->where('owner_id', $owner->id)
            ->with(['customer:id,name,email,phone', 'vehicle.images', 'deposit', 'payments', 'inspections'])
            ->latest()
            ->get();

        return response()->json(['bookings' => $bookings]);
    }

    public function acceptBooking(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('owner')->find($id);
        if (! $booking || $booking->owner?->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Booking not found or unauthorized.'], 403);
        }

        $result = $this->bookingService->acceptByOwner($booking, $request->user());
        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Booking accepted.', 'booking' => $result['booking']]);
    }

    public function rejectBooking(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('owner')->find($id);
        if (! $booking || $booking->owner?->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Booking not found or unauthorized.'], 403);
        }

        $result = $this->bookingService->rejectByOwner($booking, $request->user(), $request->input('reason'));
        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Booking rejected.', 'booking' => $result['booking']]);
    }

    public function confirmCash(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('owner')->find($id);
        if (! $booking || $booking->owner?->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Booking not found or unauthorized.'], 403);
        }

        $result = $this->paymentService->confirmCashReceived($booking, $request->user());
        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Cash payment confirmed.', 'booking' => $result['booking']]);
    }

    public function generatePickupOtp(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('owner')->find($id);
        if (! $booking || ($booking->customer_id !== $request->user()->id && $booking->owner?->user_id !== $request->user()->id)) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $otp = $this->inspectionService->generatePickupOtp($booking);

        return response()->json(['message' => 'Pickup OTP generated.', 'otp' => $otp]);
    }

    public function pickup(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('owner')->find($id);
        if (! $booking || $booking->owner?->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Booking not found or unauthorized.'], 403);
        }

        $validated = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
            'odometer_reading' => ['required', 'integer', 'min:0'],
            'fuel_level' => ['required', 'string', 'max:40'],
            'damage_notes' => ['nullable', 'string', 'max:1000'],
            'image_paths' => ['nullable', 'array'],
        ]);

        $result = $this->inspectionService->verifyPickupAndHandover($booking, $request->user(), $validated);
        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Pickup verified. Rental is now active.', 'booking' => $result['booking']]);
    }

    public function generateReturnOtp(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('owner')->find($id);
        if (! $booking || ($booking->customer_id !== $request->user()->id && $booking->owner?->user_id !== $request->user()->id)) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $otp = $this->inspectionService->generateReturnOtp($booking);

        return response()->json(['message' => 'Return OTP generated.', 'otp' => $otp]);
    }

    public function returnVehicle(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with(['owner', 'vehicle', 'deposit'])->find($id);
        if (! $booking || $booking->owner?->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Booking not found or unauthorized.'], 403);
        }

        $validated = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
            'odometer_reading' => ['required', 'integer', 'min:0'],
            'fuel_level' => ['required', 'string', 'max:40'],
            'damage_notes' => ['nullable', 'string', 'max:1000'],
            'damage_charge' => ['nullable', 'numeric', 'min:0'],
            'image_paths' => ['nullable', 'array'],
        ]);

        $result = $this->inspectionService->verifyReturnAndSettle($booking, $request->user(), $validated);
        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Return verified and deposit settled.', 'booking' => $result['booking']]);
    }

    public function earnings(Request $request): JsonResponse
    {
        $owner = RentalOwner::query()->where('user_id', $request->user()->id)->with('payouts')->first();
        if (! $owner) {
            return response()->json(['balance' => ['total_earnings' => 0, 'paid_or_requested' => 0, 'available_balance' => 0], 'payouts' => []]);
        }

        return response()->json([
            'balance' => $this->payoutService->getOwnerBalanceSummary($owner),
            'payouts' => $owner->payouts()->latest()->get(),
        ]);
    }

    public function requestPayout(Request $request): JsonResponse
    {
        $owner = RentalOwner::query()->where('user_id', $request->user()->id)->first();
        if (! $owner) {
            return response()->json(['message' => 'Owner profile not found.'], 404);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $result = $this->payoutService->requestPayout($owner, (float) $validated['amount']);
        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Payout request submitted.', 'payout' => $result['payout']], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateVehiclePayload(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'vehicle_type' => ['required', 'in:bike,car'],
            'brand' => ['required', 'string', 'max:100'],
            'model' => ['required', 'string', 'max:100'],
            'year' => ['required', 'integer', 'min:1995', 'max:2030'],
            'registration_number' => [
                $ignoreId ? 'sometimes' : 'required',
                'string',
                'max:40',
                Rule::unique('rental_vehicles', 'registration_number')->ignore($ignoreId),
            ],
            'fuel_type' => ['required', 'string', 'max:40'],
            'transmission' => ['required', 'string', 'max:40'],
            'color' => ['required', 'string', 'max:50'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:12'],
            'ac' => ['nullable', 'boolean'],
            'engine_cc' => ['nullable', 'integer', 'min:50', 'max:5000'],
            'mileage' => ['nullable', 'string', 'max:40'],
            'hourly_price' => ['nullable', 'numeric', 'min:0'],
            'daily_price' => ['required', 'numeric', 'min:100'],
            'security_deposit' => ['required', 'numeric', 'min:0'],
            'minimum_rental_hours' => ['nullable', 'integer', 'min:1', 'max:72'],
            'minimum_rental_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'maximum_rental_days' => ['nullable', 'integer', 'min:1', 'max:180'],
            'late_fee_per_hour' => ['nullable', 'numeric', 'min:0'],
            'city' => ['required', 'string', 'max:120'],
            'pickup_address' => ['required', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'image_urls' => ['nullable', 'array'],
            'image_urls.*' => ['string', 'max:500'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:80'],
            'documents' => ['nullable', 'array'],
            'documents.*.document_type' => ['required_with:documents', 'string', 'in:rc,insurance,self_drive_permit,puc,fitness'],
            'documents.*.document_number' => ['nullable', 'string', 'max:120'],
            'documents.*.file_path' => ['nullable', 'string', 'max:500'],
            'documents.*.expiry_date' => ['nullable', 'date'],
        ]);
    }
}
