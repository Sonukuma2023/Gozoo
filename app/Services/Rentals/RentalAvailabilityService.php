<?php

namespace App\Services\Rentals;

use App\Models\RentalAvailabilityBlock;
use App\Models\RentalBooking;
use App\Models\RentalSetting;
use App\Models\RentalVehicle;
use Carbon\Carbon;

class RentalAvailabilityService
{
    public function validateDuration(RentalVehicle $vehicle, Carbon $pickupAt, Carbon $returnAt, ?RentalSetting $settings = null): ?string
    {
        $settings = $settings ?? RentalSetting::current();

        if ($returnAt->lessThanOrEqualTo($pickupAt)) {
            return 'Return date/time must be after pickup date/time.';
        }

        $hours = (int) ceil($pickupAt->diffInMinutes($returnAt) / 60);
        $minHours = max($settings->min_rental_hours, $vehicle->minimum_rental_hours);
        $maxDays = min($settings->max_rental_days, $vehicle->maximum_rental_days);

        if ($hours < $minHours) {
            return "Minimum rental duration for this vehicle is {$minHours} hours.";
        }

        if ($hours > ($maxDays * 24)) {
            return "Maximum rental duration for this vehicle is {$maxDays} days.";
        }

        return null;
    }

    public function isVehicleAvailable(
        RentalVehicle $vehicle,
        Carbon $pickupAt,
        Carbon $returnAt,
        ?int $ignoreBookingId = null,
        ?RentalSetting $settings = null
    ): bool {
        $settings = $settings ?? RentalSetting::current();
        $bufferMinutes = (int) $settings->pickup_buffer_minutes;

        $bufferedPickup = $pickupAt->copy()->subMinutes($bufferMinutes);
        $bufferedReturn = $returnAt->copy()->addMinutes($bufferMinutes);
        $now = now();

        // Overlap condition: existing.pickup_at < requested_return_at AND existing.return_at > requested_pickup_at
        $overlappingBooking = RentalBooking::query()
            ->where('vehicle_id', $vehicle->id)
            ->when($ignoreBookingId, fn ($q) => $q->where('id', '!=', $ignoreBookingId))
            ->where('pickup_at', '<', $bufferedReturn)
            ->where('return_at', '>', $bufferedPickup)
            ->where(function ($q) use ($now) {
                $q->whereIn('booking_status', [
                    RentalBooking::STATUS_ACCEPTED_PAYMENT_PENDING,
                    RentalBooking::STATUS_CONFIRMED,
                    RentalBooking::STATUS_ACTIVE_RENTAL,
                ])->orWhere(function ($pending) use ($now) {
                    $pending->where('booking_status', RentalBooking::STATUS_PENDING_OWNER)
                        ->where(function ($hold) use ($now) {
                            $hold->whereNull('hold_expires_at')
                                ->orWhere('hold_expires_at', '>', $now);
                        });
                });
            })
            ->exists();

        if ($overlappingBooking) {
            return false;
        }

        $overlappingBlock = RentalAvailabilityBlock::query()
            ->where('vehicle_id', $vehicle->id)
            ->when($ignoreBookingId, fn ($q) => $q->where(function ($sub) use ($ignoreBookingId) {
                $sub->whereNull('booking_id')->orWhere('booking_id', '!=', $ignoreBookingId);
            }))
            ->where('start_at', '<', $bufferedReturn)
            ->where('end_at', '>', $bufferedPickup)
            ->exists();

        return ! $overlappingBlock;
    }

    public function checkEligibilityAndAvailability(
        RentalVehicle $vehicle,
        Carbon $pickupAt,
        Carbon $returnAt,
        ?int $ignoreBookingId = null
    ): ?string {
        if ($vehicle->approval_status !== RentalVehicle::APPROVAL_APPROVED || ! $vehicle->is_active) {
            return 'This vehicle is not currently approved for rental.';
        }

        if (! $vehicle->owner || ! $vehicle->owner->isVerifiedAndActive()) {
            return 'Vehicle owner is not verified or active.';
        }

        if (! $vehicle->hasValidComplianceDocuments($returnAt->copy()->startOfDay())) {
            return 'Vehicle compliance documents (RC, Insurance, or Self-Drive Permit) are missing or expired.';
        }

        $durationError = $this->validateDuration($vehicle, $pickupAt, $returnAt);
        if ($durationError !== null) {
            return $durationError;
        }

        if (! $this->isVehicleAvailable($vehicle, $pickupAt, $returnAt, $ignoreBookingId)) {
            return 'This vehicle is already booked or blocked for the selected dates/times.';
        }

        return null;
    }
}
