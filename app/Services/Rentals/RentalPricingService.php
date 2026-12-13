<?php

namespace App\Services\Rentals;

use App\Models\RentalSetting;
use App\Models\RentalVehicle;
use Carbon\Carbon;

class RentalPricingService
{
    /**
     * @return array{
     *   rental_hours: int,
     *   rental_duration: string,
     *   rental_amount: float,
     *   platform_fee: float,
     *   commission_percent: float,
     *   commission_amount: float,
     *   owner_earning_amount: float,
     *   security_deposit: float,
     *   total_amount: float,
     *   gozoo_total_revenue: float
     * }
     */
    public function calculate(RentalVehicle $vehicle, Carbon $pickupAt, Carbon $returnAt, ?RentalSetting $settings = null): array
    {
        $settings = $settings ?? RentalSetting::current();
        $totalMinutes = max(60, (int) $pickupAt->diffInMinutes($returnAt));
        $rentalHours = (int) ceil($totalMinutes / 60);

        $days = intdiv($rentalHours, 24);
        $remHours = $rentalHours % 24;

        if ($rentalHours < 24 && $vehicle->hourly_price !== null && $vehicle->hourly_price > 0) {
            $rentalAmount = round($rentalHours * $vehicle->hourly_price, 2);
            if ($rentalAmount > $vehicle->daily_price) {
                $rentalAmount = round($vehicle->daily_price, 2);
            }
            $durationLabel = "{$rentalHours} hr(s)";
        } else {
            $billableDays = max(1, (int) ceil($rentalHours / 24));
            if ($remHours > 0 && $days >= 1 && $vehicle->hourly_price !== null && $vehicle->hourly_price > 0) {
                $extraHoursCost = min($vehicle->daily_price, $remHours * $vehicle->hourly_price);
                $rentalAmount = round(($days * $vehicle->daily_price) + $extraHoursCost, 2);
                $durationLabel = "{$days} day(s) {$remHours} hr(s)";
            } else {
                $rentalAmount = round($billableDays * $vehicle->daily_price, 2);
                $durationLabel = "{$billableDays} day(s)";
            }
        }

        $platformFee = round((float) $settings->customer_platform_fee, 2);
        $commissionPercent = round((float) $settings->commission_percent, 2);
        $commissionAmount = round(($rentalAmount * $commissionPercent) / 100, 2);
        $ownerEarningAmount = round($rentalAmount - $commissionAmount, 2);
        $securityDeposit = round((float) $vehicle->security_deposit, 2);
        $totalAmount = round($rentalAmount + $platformFee + $securityDeposit, 2);

        return [
            'rental_hours' => $rentalHours,
            'rental_duration' => $durationLabel,
            'rental_amount' => $rentalAmount,
            'platform_fee' => $platformFee,
            'commission_percent' => $commissionPercent,
            'commission_amount' => $commissionAmount,
            'owner_earning_amount' => $ownerEarningAmount,
            'security_deposit' => $securityDeposit,
            'total_amount' => $totalAmount,
            'gozoo_total_revenue' => round($commissionAmount + $platformFee, 2),
        ];
    }
}
