<?php

namespace App\Services\Rentals;

use App\Models\RentalAgreement;
use App\Models\RentalAvailabilityBlock;
use App\Models\RentalBooking;
use App\Models\RentalCancellation;
use App\Models\RentalDeposit;
use App\Models\RentalPayment;
use App\Models\RentalSetting;
use App\Models\RentalVehicle;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RentalBookingService
{
    public function __construct(
        private readonly RentalAvailabilityService $availability,
        private readonly RentalPricingService $pricing,
        private readonly RentalNotificationService $notifications,
        private readonly RentalCommissionService $commissions,
    ) {}

    public function releaseExpiredHolds(): int
    {
        $expired = RentalBooking::query()
            ->where('booking_status', RentalBooking::STATUS_PENDING_OWNER)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->get();

        foreach ($expired as $booking) {
            DB::transaction(function () use ($booking): void {
                $booking->update(['booking_status' => RentalBooking::STATUS_EXPIRED]);
                RentalAvailabilityBlock::query()->where('booking_id', $booking->id)->delete();
            });
        }

        return $expired->count();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{booking?: RentalBooking, error?: string, status?: int}
     */
    public function createBooking(User $customer, array $data, ?string $ipAddress = null): array
    {
        $this->releaseExpiredHolds();

        if (empty($data['agreement_accepted'])) {
            return ['error' => 'Customer rental agreement acceptance is mandatory before booking.', 'status' => 422];
        }

        $pickupAt = Carbon::parse($data['pickup_at'])->utc();
        $returnAt = Carbon::parse($data['return_at'])->utc();

        if ($pickupAt->lt(now()->subMinutes(5))) {
            return ['error' => 'Pickup date/time cannot be in the past.', 'status' => 422];
        }

        $settings = RentalSetting::current();
        $paymentMethod = $data['payment_method'] ?? 'online';
        if (! in_array($paymentMethod, $settings->supportedPaymentMethods(), true)) {
            return ['error' => 'Selected payment method is not currently enabled.', 'status' => 422];
        }

        return DB::transaction(function () use ($customer, $data, $pickupAt, $returnAt, $settings, $paymentMethod, $ipAddress): array {
            $vehicle = RentalVehicle::query()
                ->with(['owner', 'documents'])
                ->lockForUpdate()
                ->find($data['vehicle_id']);

            if (! $vehicle) {
                return ['error' => 'Rental vehicle not found.', 'status' => 404];
            }

            if ($vehicle->owner && $vehicle->owner->user_id === $customer->id) {
                return ['error' => 'You cannot book your own rental vehicle.', 'status' => 422];
            }

            $eligibilityError = $this->availability->checkEligibilityAndAvailability($vehicle, $pickupAt, $returnAt);
            if ($eligibilityError !== null) {
                return ['error' => $eligibilityError, 'status' => 422];
            }

            $calc = $this->pricing->calculate($vehicle, $pickupAt, $returnAt, $settings);
            $bookingNumber = 'GZ-RNT-'.strtoupper(Str::random(7));

            $booking = RentalBooking::create([
                'booking_number' => $bookingNumber,
                'customer_id' => $customer->id,
                'owner_id' => $vehicle->owner_id,
                'vehicle_id' => $vehicle->id,
                'pickup_at' => $pickupAt,
                'return_at' => $returnAt,
                'pickup_address_snapshot' => $vehicle->pickup_address,
                'rental_duration' => $calc['rental_duration'],
                'rental_hours' => $calc['rental_hours'],
                'daily_price_snapshot' => $vehicle->daily_price,
                'hourly_price_snapshot' => $vehicle->hourly_price,
                'commission_percent_snapshot' => $calc['commission_percent'],
                'rental_amount' => $calc['rental_amount'],
                'platform_fee' => $calc['platform_fee'],
                'commission_amount' => $calc['commission_amount'],
                'owner_earning_amount' => $calc['owner_earning_amount'],
                'security_deposit' => $calc['security_deposit'],
                'discount_amount' => 0,
                'late_fee_amount' => 0,
                'total_amount' => $calc['total_amount'],
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentMethod === 'cash_on_pickup'
                    ? RentalBooking::PAYMENT_CASH_PENDING
                    : RentalBooking::PAYMENT_PENDING,
                'booking_status' => RentalBooking::STATUS_PENDING_OWNER,
                'agreement_accepted' => true,
                'customer_dl_number' => ! empty($data['customer_dl_number']) ? strtoupper(trim((string) $data['customer_dl_number'])) : null,
                'hold_expires_at' => now()->addMinutes($settings->booking_hold_minutes),
            ]);

            RentalAgreement::create([
                'booking_id' => $booking->id,
                'customer_id' => $customer->id,
                'agreement_version' => 'v1.0',
                'ip_address' => $ipAddress,
                'accepted_at' => now(),
            ]);

            RentalAvailabilityBlock::create([
                'vehicle_id' => $vehicle->id,
                'booking_id' => $booking->id,
                'start_at' => $pickupAt,
                'end_at' => $returnAt,
                'block_type' => 'booking',
                'reason' => "Hold for booking {$bookingNumber}",
            ]);

            RentalDeposit::create([
                'booking_id' => $booking->id,
                'amount' => $calc['security_deposit'],
                'payment_status' => 'pending',
            ]);

            if ($vehicle->owner) {
                $this->notifications->notify(
                    $vehicle->owner->user_id,
                    'new_booking',
                    'New Self-Drive Booking Request',
                    "{$customer->name} requested {$vehicle->brand} {$vehicle->model} ({$bookingNumber}).",
                    $booking->id,
                    $customer->id
                );
            }

            return ['booking' => $booking->load(['vehicle.images', 'owner', 'deposit']), 'status' => 201];
        });
    }

    /**
     * @return array{booking?: RentalBooking, error?: string, status?: int}
     */
    public function acceptByOwner(RentalBooking $booking, User $actor): array
    {
        return DB::transaction(function () use ($booking, $actor): array {
            $locked = RentalBooking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($locked->booking_status !== RentalBooking::STATUS_PENDING_OWNER) {
                return ['error' => 'Only pending booking requests can be accepted.', 'status' => 422];
            }

            if ($locked->hold_expires_at && $locked->hold_expires_at->isPast()) {
                $locked->update(['booking_status' => RentalBooking::STATUS_EXPIRED]);
                RentalAvailabilityBlock::query()->where('booking_id', $locked->id)->delete();
                return ['error' => 'Booking hold has expired.', 'status' => 422];
            }

            $nextStatus = $locked->payment_method === 'cash_on_pickup'
                ? RentalBooking::STATUS_CONFIRMED
                : RentalBooking::STATUS_ACCEPTED_PAYMENT_PENDING;

            $locked->update([
                'booking_status' => $nextStatus,
                'owner_accepted_at' => now(),
                'hold_expires_at' => null,
            ]);

            $this->commissions->recordForBooking($locked);

            $this->notifications->notify(
                $locked->customer_id,
                'booking_accepted',
                'Rental Booking Accepted',
                $locked->payment_method === 'cash_on_pickup'
                    ? "Your booking {$locked->booking_number} is confirmed (Cash on Pickup)."
                    : "Your booking {$locked->booking_number} was accepted. Please complete online payment.",
                $locked->id,
                $actor->id
            );

            return ['booking' => $locked->fresh(['vehicle', 'owner', 'deposit']), 'status' => 200];
        });
    }

    /**
     * @return array{booking?: RentalBooking, error?: string, status?: int}
     */
    public function rejectByOwner(RentalBooking $booking, User $actor, ?string $reason = null): array
    {
        return DB::transaction(function () use ($booking, $actor, $reason): array {
            $locked = RentalBooking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($locked->booking_status !== RentalBooking::STATUS_PENDING_OWNER) {
                return ['error' => 'Only pending booking requests can be rejected.', 'status' => 422];
            }

            $locked->update(['booking_status' => RentalBooking::STATUS_REJECTED]);
            RentalAvailabilityBlock::query()->where('booking_id', $locked->id)->delete();

            RentalCancellation::create([
                'booking_id' => $locked->id,
                'cancelled_by' => $actor->id,
                'cancelled_by_role' => 'owner',
                'reason' => $reason ?: 'Rejected by vehicle owner.',
                'refund_amount' => 0,
            ]);

            $this->notifications->notify(
                $locked->customer_id,
                'booking_rejected',
                'Rental Booking Rejected',
                "Your booking {$locked->booking_number} was rejected by the owner.",
                $locked->id,
                $actor->id
            );

            return ['booking' => $locked->fresh(), 'status' => 200];
        });
    }

    /**
     * @return array{booking?: RentalBooking, error?: string, status?: int}
     */
    public function cancelBooking(RentalBooking $booking, User $actor, string $role, string $reason): array
    {
        return DB::transaction(function () use ($booking, $actor, $role, $reason): array {
            $locked = RentalBooking::query()->with(['owner', 'payments', 'deposit'])->lockForUpdate()->findOrFail($booking->id);

            if (in_array($locked->booking_status, [
                RentalBooking::STATUS_ACTIVE_RENTAL,
                RentalBooking::STATUS_RETURNED,
                RentalBooking::STATUS_COMPLETED,
                RentalBooking::STATUS_CANCELLED,
            ], true)) {
                return ['error' => 'This booking cannot be cancelled in its current state.', 'status' => 422];
            }

            $refundAmount = 0.0;
            if ($locked->payment_status === RentalBooking::PAYMENT_PAID) {
                $hoursToPickup = now()->diffInHours($locked->pickup_at, false);
                $refundAmount = $hoursToPickup >= 12
                    ? (float) $locked->total_amount
                    : round((float) $locked->rental_amount + (float) $locked->security_deposit, 2);

                $locked->payment_status = RentalBooking::PAYMENT_REFUNDED;
                RentalPayment::query()->where('booking_id', $locked->id)->where('payment_status', 'paid')->update([
                    'payment_status' => 'refunded',
                ]);
                if ($locked->deposit) {
                    $locked->deposit->update([
                        'payment_status' => 'refunded',
                        'refund_amount' => $locked->security_deposit,
                        'refunded_at' => now(),
                    ]);
                }
            }

            $locked->booking_status = RentalBooking::STATUS_CANCELLED;
            $locked->save();

            RentalAvailabilityBlock::query()->where('booking_id', $locked->id)->delete();
            if ($locked->commission) {
                $locked->commission->update(['settlement_status' => 'cancelled']);
            }

            RentalCancellation::create([
                'booking_id' => $locked->id,
                'cancelled_by' => $actor->id,
                'cancelled_by_role' => $role,
                'reason' => $reason,
                'refund_amount' => $refundAmount,
            ]);

            $targetUserId = $role === 'customer' ? $locked->owner->user_id : $locked->customer_id;
            $this->notifications->notify(
                $targetUserId,
                'cancellation',
                'Rental Booking Cancelled',
                "Booking {$locked->booking_number} was cancelled ({$reason}).",
                $locked->id,
                $actor->id
            );

            return ['booking' => $locked->fresh(['cancellation', 'deposit']), 'status' => 200];
        });
    }
}
