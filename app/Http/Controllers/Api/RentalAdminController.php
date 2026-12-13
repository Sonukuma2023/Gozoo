<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentalBooking;
use App\Models\RentalCommission;
use App\Models\RentalOwner;
use App\Models\RentalOwnerPayout;
use App\Models\RentalPayment;
use App\Models\RentalSetting;
use App\Models\RentalVehicle;
use App\Services\Rentals\RentalNotificationService;
use App\Services\Rentals\RentalPayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RentalAdminController extends Controller
{
    public function __construct(
        private readonly RentalNotificationService $notifications,
        private readonly RentalPayoutService $payoutService,
    ) {}

    public function dashboard(): JsonResponse
    {
        $settings = RentalSetting::current();
        $vehicles = RentalVehicle::query()->with(['owner', 'documents', 'images'])->latest()->get();
        $owners = RentalOwner::query()->with(['user:id,name,email', 'kycDocuments'])->latest()->get();
        $bookings = RentalBooking::query()->with(['customer:id,name,email', 'owner', 'vehicle', 'deposit'])->latest()->get();
        $payments = RentalPayment::query()->with(['booking:id,booking_number', 'user:id,name'])->latest()->get();
        $commissions = RentalCommission::query()->with(['booking:id,booking_number', 'owner:id,full_name'])->latest()->get();
        $payouts = RentalOwnerPayout::query()->with(['owner:id,full_name,bank_account_number,upi_id'])->latest()->get();

        return response()->json([
            'settings' => $settings,
            'summary' => [
                'total_vehicles' => $vehicles->count(),
                'total_bikes' => $vehicles->where('vehicle_type', 'bike')->count(),
                'total_cars' => $vehicles->where('vehicle_type', 'car')->count(),
                'total_owners' => $owners->count(),
                'total_customers' => $bookings->pluck('customer_id')->unique()->count(),
                'total_bookings' => $bookings->count(),
                'active_rentals' => $bookings->where('booking_status', RentalBooking::STATUS_ACTIVE_RENTAL)->count(),
                'completed_rentals' => $bookings->where('booking_status', RentalBooking::STATUS_COMPLETED)->count(),
                'total_rental_revenue' => round((float) $bookings->where('payment_status', RentalBooking::PAYMENT_PAID)->sum('rental_amount'), 2),
                'gozoo_commission' => round((float) $commissions->where('settlement_status', '!=', 'cancelled')->sum('commission_amount'), 2),
                'pending_approvals' => $vehicles->where('approval_status', 'pending')->count() + $owners->where('kyc_status', 'pending')->count(),
            ],
            'vehicles' => $vehicles,
            'owners' => $owners,
            'bookings' => $bookings,
            'payments' => $payments,
            'commissions' => $commissions,
            'payouts' => $payouts,
        ]);
    }

    public function vehicles(): JsonResponse
    {
        return response()->json([
            'vehicles' => RentalVehicle::query()->with(['owner', 'documents', 'images'])->latest()->get(),
        ]);
    }

    public function approveVehicle(Request $request, int $id): JsonResponse
    {
        $vehicle = RentalVehicle::with(['owner', 'documents'])->find($id);
        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        if (! $vehicle->owner || ! $vehicle->owner->isVerifiedAndActive()) {
            return response()->json(['message' => 'Owner KYC must be verified before approving their vehicle.'], 422);
        }

        $required = RentalSetting::current()->required_compliance_documents ?? ['rc', 'insurance', 'self_drive_permit'];
        $docTypes = $vehicle->documents->pluck('document_type')->all();
        $missing = array_diff($required, $docTypes);
        if (count($missing) > 0) {
            return response()->json([
                'message' => 'Cannot approve vehicle without required compliance documents: '.implode(', ', $missing).'.',
            ], 422);
        }

        DB::transaction(function () use ($vehicle, $request): void {
            $vehicle->documents()->update([
                'verification_status' => 'verified',
                'admin_note' => $request->input('admin_note'),
            ]);
            $vehicle->update([
                'approval_status' => RentalVehicle::APPROVAL_APPROVED,
                'admin_note' => $request->input('admin_note'),
                'is_active' => true,
            ]);
        });

        $this->notifications->notify(
            $vehicle->owner->user_id,
            'vehicle_approved',
            'Rental Vehicle Approved',
            "{$vehicle->brand} {$vehicle->model} ({$vehicle->registration_number}) is now live on GOZOO Rentals.",
            null,
            $request->user()->id
        );

        return response()->json(['message' => 'Vehicle approved and documents verified.', 'vehicle' => $vehicle->fresh(['documents', 'owner'])]);
    }

    public function rejectVehicle(Request $request, int $id): JsonResponse
    {
        $vehicle = RentalVehicle::with('owner')->find($id);
        if (! $vehicle) {
            return response()->json(['message' => 'Vehicle not found.'], 404);
        }

        $status = $request->input('status') === 'suspended'
            ? RentalVehicle::APPROVAL_SUSPENDED
            : RentalVehicle::APPROVAL_REJECTED;

        $vehicle->update([
            'approval_status' => $status,
            'admin_note' => $request->input('admin_note', 'Rejected by Admin.'),
        ]);

        if ($vehicle->owner) {
            $this->notifications->notify(
                $vehicle->owner->user_id,
                'vehicle_rejected',
                'Rental Vehicle '.ucfirst($status),
                "{$vehicle->brand} {$vehicle->model} was {$status}: {$vehicle->admin_note}",
                null,
                $request->user()->id
            );
        }

        return response()->json(['message' => "Vehicle {$status}.", 'vehicle' => $vehicle->fresh()]);
    }

    public function owners(): JsonResponse
    {
        return response()->json([
            'owners' => RentalOwner::query()->with(['user:id,name,email', 'kycDocuments', 'vehicles'])->latest()->get(),
        ]);
    }

    public function verifyOwner(Request $request, int $id): JsonResponse
    {
        $owner = RentalOwner::with('kycDocuments')->find($id);
        if (! $owner) {
            return response()->json(['message' => 'Owner not found.'], 404);
        }

        $validated = $request->validate([
            'kyc_status' => ['required', 'in:verified,rejected'],
            'status' => ['nullable', 'in:active,suspended'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $owner->update([
            'kyc_status' => $validated['kyc_status'],
            'status' => $validated['status'] ?? ($validated['kyc_status'] === 'verified' ? 'active' : $owner->status),
            'rejection_reason' => $validated['rejection_reason'] ?? null,
            'bank_verified' => $validated['kyc_status'] === 'verified',
            'verified_at' => $validated['kyc_status'] === 'verified' ? now() : null,
            'verified_by' => $request->user()->id,
        ]);

        $owner->kycDocuments()->update([
            'verification_status' => $validated['kyc_status'] === 'verified' ? 'verified' : 'rejected',
        ]);

        $this->notifications->notify(
            $owner->user_id,
            'kyc_'.$validated['kyc_status'],
            'Owner KYC '.ucfirst($validated['kyc_status']),
            $validated['kyc_status'] === 'verified'
                ? 'Your GOZOO Rental Owner KYC is verified. You can now publish vehicles.'
                : 'Your KYC was rejected: '.($validated['rejection_reason'] ?? 'Please resubmit valid documents.'),
            null,
            $request->user()->id
        );

        return response()->json(['message' => 'Owner KYC updated.', 'owner' => $owner->fresh(['kycDocuments'])]);
    }

    public function bookings(): JsonResponse
    {
        return response()->json([
            'bookings' => RentalBooking::query()->with(['customer:id,name,email', 'owner', 'vehicle', 'deposit', 'payments'])->latest()->get(),
        ]);
    }

    public function payments(): JsonResponse
    {
        return response()->json([
            'payments' => RentalPayment::query()->with(['booking:id,booking_number', 'user:id,name'])->latest()->get(),
        ]);
    }

    public function commissions(): JsonResponse
    {
        return response()->json([
            'commissions' => RentalCommission::query()->with(['booking:id,booking_number', 'owner:id,full_name'])->latest()->get(),
        ]);
    }

    public function payouts(): JsonResponse
    {
        return response()->json([
            'payouts' => RentalOwnerPayout::query()->with(['owner:id,full_name,bank_account_number,upi_id'])->latest()->get(),
        ]);
    }

    public function processPayout(Request $request, int $id): JsonResponse
    {
        $payout = RentalOwnerPayout::find($id);
        if (! $payout) {
            return response()->json(['message' => 'Payout request not found.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:approved,paid,rejected'],
            'payout_reference' => ['nullable', 'string', 'max:120'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->payoutService->processPayout(
            $payout,
            $request->user(),
            $validated['status'],
            $validated['payout_reference'] ?? null,
            $validated['admin_note'] ?? null
        );

        return response()->json(['message' => 'Payout updated.', 'payout' => $result['payout']]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $settings = RentalSetting::current();

        $validated = $request->validate([
            'commission_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'customer_platform_fee' => ['required', 'numeric', 'min:0', 'max:5000'],
            'default_security_deposit_bike' => ['required', 'numeric', 'min:0'],
            'default_security_deposit_car' => ['required', 'numeric', 'min:0'],
            'min_rental_hours' => ['required', 'integer', 'min:1', 'max:48'],
            'max_rental_days' => ['required', 'integer', 'min:1', 'max:180'],
            'booking_hold_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'pickup_buffer_minutes' => ['required', 'integer', 'min:0', 'max:360'],
            'default_late_fee_per_hour' => ['required', 'numeric', 'min:0'],
            'cancellation_policy' => ['nullable', 'string', 'max:2000'],
            'refund_policy' => ['nullable', 'string', 'max:2000'],
            'allow_online_payment' => ['required', 'boolean'],
            'allow_cash_on_pickup' => ['required', 'boolean'],
            'required_compliance_documents' => ['nullable', 'array'],
        ]);

        $settings->update($validated);

        return response()->json(['message' => 'Rental settings updated.', 'settings' => $settings->fresh()]);
    }
}
