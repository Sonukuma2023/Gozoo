<?php

namespace App\Services\Rentals;

use App\Models\RentalBooking;
use App\Models\RentalInspection;
use App\Models\RentalInspectionImage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RentalInspectionService
{
    public function __construct(
        private readonly RentalNotificationService $notifications,
        private readonly RentalCommissionService $commissions,
    ) {}

    public function generatePickupOtp(RentalBooking $booking): string
    {
        $otp = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $booking->update([
            'pickup_otp_hash' => Hash::make($otp),
            'pickup_otp_expires_at' => now()->addHours(2),
            'pickup_otp_attempts' => 0,
        ]);

        return $otp;
    }

    public function generateReturnOtp(RentalBooking $booking): string
    {
        $otp = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $booking->update([
            'return_otp_hash' => Hash::make($otp),
            'return_otp_expires_at' => now()->addHours(2),
            'return_otp_attempts' => 0,
        ]);

        return $otp;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{booking?: RentalBooking, error?: string, status?: int}
     */
    public function verifyPickupAndHandover(RentalBooking $booking, User $ownerUser, array $data): array
    {
        if ($booking->booking_status !== RentalBooking::STATUS_CONFIRMED) {
            return ['error' => 'Booking must be confirmed before pickup handover.', 'status' => 422];
        }

        if ($booking->payment_status !== RentalBooking::PAYMENT_PAID) {
            return ['error' => 'Payment must be completed (or cash received) before vehicle handover.', 'status' => 422];
        }

        if (! $booking->pickup_otp_hash || ($booking->pickup_otp_expires_at && $booking->pickup_otp_expires_at->isPast())) {
            return ['error' => 'Pickup OTP is missing or expired. Please generate a new OTP.', 'status' => 422];
        }

        if ($booking->pickup_otp_attempts >= 5) {
            return ['error' => 'Maximum pickup OTP verification attempts exceeded.', 'status' => 429];
        }

        if (! Hash::check((string) $data['otp'], $booking->pickup_otp_hash)) {
            $booking->increment('pickup_otp_attempts');
            return ['error' => 'Invalid pickup OTP.', 'status' => 422];
        }

        return DB::transaction(function () use ($booking, $ownerUser, $data): array {
            $inspection = RentalInspection::create([
                'booking_id' => $booking->id,
                'inspection_type' => 'pickup',
                'odometer_reading' => (int) $data['odometer_reading'],
                'fuel_level' => (string) $data['fuel_level'],
                'damage_notes' => $data['damage_notes'] ?? null,
                'damage_charge' => 0,
                'inspected_by' => $ownerUser->id,
                'inspected_at' => now(),
            ]);

            foreach ($data['image_paths'] ?? [] as $path) {
                RentalInspectionImage::create([
                    'inspection_id' => $inspection->id,
                    'image_path' => $path,
                ]);
            }

            $booking->update([
                'booking_status' => RentalBooking::STATUS_ACTIVE_RENTAL,
                'actual_pickup_at' => now(),
                'pickup_otp_hash' => null,
            ]);

            $this->notifications->notify(
                $booking->customer_id,
                'pickup_completed',
                'Vehicle Handover Completed',
                "Your self-drive rental {$booking->booking_number} is now active.",
                $booking->id,
                $ownerUser->id
            );

            return ['booking' => $booking->fresh(['inspections.images', 'deposit']), 'status' => 200];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{booking?: RentalBooking, error?: string, status?: int}
     */
    public function verifyReturnAndSettle(RentalBooking $booking, User $actor, array $data): array
    {
        if ($booking->booking_status !== RentalBooking::STATUS_ACTIVE_RENTAL) {
            return ['error' => 'Booking must be Active Rental before return verification.', 'status' => 422];
        }

        if (! $booking->return_otp_hash || ($booking->return_otp_expires_at && $booking->return_otp_expires_at->isPast())) {
            return ['error' => 'Return OTP is missing or expired. Please generate a new return OTP.', 'status' => 422];
        }

        if ($booking->return_otp_attempts >= 5) {
            return ['error' => 'Maximum return OTP verification attempts exceeded.', 'status' => 429];
        }

        if (! Hash::check((string) $data['otp'], $booking->return_otp_hash)) {
            $booking->increment('return_otp_attempts');
            return ['error' => 'Invalid return OTP.', 'status' => 422];
        }

        return DB::transaction(function () use ($booking, $actor, $data): array {
            $returnedAt = now();
            $lateHours = 0;
            if ($returnedAt->greaterThan($booking->return_at)) {
                $lateHours = (int) ceil($booking->return_at->diffInMinutes($returnedAt) / 60);
            }

            $lateFeePerHour = (float) ($booking->vehicle?->late_fee_per_hour ?? 150);
            $lateFee = round($lateHours * $lateFeePerHour, 2);
            $damageCharge = round((float) ($data['damage_charge'] ?? 0), 2);
            $totalDeduction = min((float) $booking->security_deposit, $lateFee + $damageCharge);
            $refundAmount = max(0.0, round((float) $booking->security_deposit - $totalDeduction, 2));

            $inspection = RentalInspection::create([
                'booking_id' => $booking->id,
                'inspection_type' => 'return',
                'odometer_reading' => (int) $data['odometer_reading'],
                'fuel_level' => (string) $data['fuel_level'],
                'damage_notes' => $data['damage_notes'] ?? null,
                'damage_charge' => $damageCharge,
                'inspected_by' => $actor->id,
                'inspected_at' => $returnedAt,
            ]);

            foreach ($data['image_paths'] ?? [] as $path) {
                RentalInspectionImage::create([
                    'inspection_id' => $inspection->id,
                    'image_path' => $path,
                ]);
            }

            if ($booking->deposit) {
                $booking->deposit->update([
                    'payment_status' => $totalDeduction > 0 ? 'partially_refunded' : 'refunded',
                    'deduction_amount' => $totalDeduction,
                    'refund_amount' => $refundAmount,
                    'deduction_reason' => $totalDeduction > 0
                        ? trim("Late fee: ₹{$lateFee}; Damage: ₹{$damageCharge}. ".($data['damage_notes'] ?? ''))
                        : null,
                    'refunded_at' => now(),
                ]);
            }

            $booking->update([
                'booking_status' => RentalBooking::STATUS_COMPLETED,
                'late_fee_amount' => $lateFee,
                'actual_return_at' => $returnedAt,
                'return_otp_hash' => null,
            ]);

            $this->commissions->recordForBooking($booking, 'settled');

            $this->notifications->notify(
                $booking->customer_id,
                'booking_completed',
                'Rental Completed & Deposit Settled',
                "Booking {$booking->booking_number} completed. Deposit refund: ₹{$refundAmount}.",
                $booking->id,
                $actor->id
            );

            return ['booking' => $booking->fresh(['inspections.images', 'deposit', 'commission']), 'status' => 200];
        });
    }
}
