<?php

namespace App\Services\Rentals;

use App\Models\RentalCommission;
use App\Models\RentalOwner;
use App\Models\RentalOwnerPayout;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RentalPayoutService
{
    public function __construct(
        private readonly RentalNotificationService $notifications,
    ) {}

    public function getOwnerBalanceSummary(RentalOwner $owner): array
    {
        $totalEarnings = round((float) RentalCommission::query()
            ->where('owner_id', $owner->id)
            ->where('settlement_status', 'settled')
            ->sum('owner_net_earning'), 2);

        $paidOrRequested = round((float) RentalOwnerPayout::query()
            ->where('owner_id', $owner->id)
            ->whereIn('status', ['requested', 'approved', 'paid'])
            ->sum('amount'), 2);

        return [
            'total_earnings' => $totalEarnings,
            'paid_or_requested' => $paidOrRequested,
            'available_balance' => max(0.0, round($totalEarnings - $paidOrRequested, 2)),
        ];
    }

    /**
     * @return array{payout?: RentalOwnerPayout, error?: string, status?: int}
     */
    public function requestPayout(RentalOwner $owner, float $amount): array
    {
        if (! $owner->bank_account_number && ! $owner->upi_id) {
            return ['error' => 'Please add bank account or UPI details before requesting a payout.', 'status' => 422];
        }

        $summary = $this->getOwnerBalanceSummary($owner);
        if ($amount <= 0 || $amount > $summary['available_balance']) {
            return ['error' => "Requested amount exceeds available settled balance (₹{$summary['available_balance']}).", 'status' => 422];
        }

        $payout = RentalOwnerPayout::create([
            'owner_id' => $owner->id,
            'amount' => round($amount, 2),
            'status' => 'requested',
        ]);

        return ['payout' => $payout, 'status' => 201];
    }

    /**
     * @return array{payout?: RentalOwnerPayout, error?: string, status?: int}
     */
    public function processPayout(RentalOwnerPayout $payout, User $admin, string $status, ?string $reference = null, ?string $note = null): array
    {
        return DB::transaction(function () use ($payout, $admin, $status, $reference, $note): array {
            $locked = RentalOwnerPayout::query()->with('owner')->lockForUpdate()->findOrFail($payout->id);
            $locked->update([
                'status' => $status,
                'payout_reference' => $reference,
                'admin_note' => $note,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

            if ($locked->owner) {
                $this->notifications->notify(
                    $locked->owner->user_id,
                    'payout_update',
                    'Payout Status Updated',
                    "Your payout request of ₹{$locked->amount} is now {$status}.",
                    null,
                    $admin->id
                );
            }

            return ['payout' => $locked->fresh(), 'status' => 200];
        });
    }
}
