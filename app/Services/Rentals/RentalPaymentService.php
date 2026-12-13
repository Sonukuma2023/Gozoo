<?php

namespace App\Services\Rentals;

use App\Models\RentalBooking;
use App\Models\RentalPayment;
use App\Models\RentalWebhookEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class RentalPaymentService
{
    public function __construct(
        private readonly RentalNotificationService $notifications,
        private readonly RentalCommissionService $commissions,
    ) {}

    /**
     * @return array{payment?: RentalPayment, razorpay_order?: array<string, mixed>, key_id?: string, error?: string, status?: int}
     */
    public function createRazorpayOrder(RentalBooking $booking, User $customer): array
    {
        if ($booking->customer_id !== $customer->id) {
            return ['error' => 'Not authorized for this booking.', 'status' => 403];
        }

        if ($booking->payment_method !== 'online') {
            return ['error' => 'This booking is configured for Cash on Pickup.', 'status' => 422];
        }

        if ($booking->payment_status === RentalBooking::PAYMENT_PAID) {
            return ['error' => 'Booking is already paid.', 'status' => 422];
        }

        if (! in_array($booking->booking_status, [
            RentalBooking::STATUS_ACCEPTED_PAYMENT_PENDING,
            RentalBooking::STATUS_PENDING_OWNER,
            RentalBooking::STATUS_CONFIRMED,
        ], true)) {
            return ['error' => 'Booking is not in a payable state.', 'status' => 422];
        }

        $keyId = (string) config('services.razorpay.key_id');
        $keySecret = (string) config('services.razorpay.key_secret');

        if ($keyId === '' || $keySecret === '') {
            return ['error' => 'Razorpay API credentials are not configured on the server.', 'status' => 503];
        }

        $amountPaise = (int) round($booking->total_amount * 100);
        $response = Http::withBasicAuth($keyId, $keySecret)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => $booking->booking_number,
                'notes' => [
                    'booking_id' => (string) $booking->id,
                    'booking_number' => $booking->booking_number,
                ],
            ]);

        if (! $response->successful()) {
            return ['error' => 'Unable to create Razorpay order.', 'status' => 502];
        }

        $orderData = $response->json();

        $payment = RentalPayment::create([
            'booking_id' => $booking->id,
            'user_id' => $customer->id,
            'gateway' => 'razorpay',
            'gateway_order_id' => $orderData['id'],
            'amount' => $booking->total_amount,
            'currency' => 'INR',
            'payment_method' => 'online',
            'payment_status' => 'pending',
            'gateway_response' => $orderData,
        ]);

        return [
            'payment' => $payment,
            'razorpay_order' => $orderData,
            'key_id' => $keyId,
            'status' => 201,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{booking?: RentalBooking, payment?: RentalPayment, error?: string, status?: int}
     */
    public function verifyRazorpaySignature(array $payload, User $customer): array
    {
        $orderId = (string) $payload['razorpay_order_id'];
        $paymentId = (string) $payload['razorpay_payment_id'];
        $signature = (string) $payload['razorpay_signature'];

        $secret = (string) config('services.razorpay.key_secret');
        if ($secret === '') {
            return ['error' => 'Razorpay secret is not configured.', 'status' => 503];
        }

        $expected = hash_hmac('sha256', "{$orderId}|{$paymentId}", $secret);
        if (! hash_equals($expected, $signature)) {
            $payment = RentalPayment::query()->where('gateway_order_id', $orderId)->first();
            if ($payment) {
                $payment->update(['payment_status' => 'failed']);
            }
            return ['error' => 'Invalid Razorpay payment signature.', 'status' => 422];
        }

        $payment = RentalPayment::query()->where('gateway_order_id', $orderId)->first();
        if (! $payment) {
            return ['error' => 'Payment order not found.', 'status' => 404];
        }

        if ($payment->user_id !== $customer->id) {
            return ['error' => 'Not authorized to verify this payment.', 'status' => 403];
        }

        return $this->markPaymentCaptured($payment, $paymentId, $payload);
    }

    /**
     * @param  array<string, mixed>  $gatewayPayload
     * @return array{booking: RentalBooking, payment: RentalPayment, status: int}
     */
    public function markPaymentCaptured(RentalPayment $payment, string $gatewayPaymentId, array $gatewayPayload = []): array
    {
        return DB::transaction(function () use ($payment, $gatewayPaymentId, $gatewayPayload): array {
            $lockedPayment = RentalPayment::query()->lockForUpdate()->findOrFail($payment->id);
            $booking = RentalBooking::query()->with(['owner', 'deposit'])->lockForUpdate()->findOrFail($lockedPayment->booking_id);

            if ($lockedPayment->payment_status !== 'paid') {
                $lockedPayment->update([
                    'gateway_payment_id' => $gatewayPaymentId,
                    'payment_status' => 'paid',
                    'gateway_response' => $gatewayPayload,
                    'paid_at' => now(),
                ]);
            }

            $booking->update([
                'payment_status' => RentalBooking::PAYMENT_PAID,
                'booking_status' => $booking->booking_status === RentalBooking::STATUS_ACCEPTED_PAYMENT_PENDING
                    || $booking->booking_status === RentalBooking::STATUS_PENDING_OWNER
                    ? RentalBooking::STATUS_CONFIRMED
                    : $booking->booking_status,
            ]);

            if ($booking->deposit) {
                $booking->deposit->update(['payment_status' => 'held']);
            }

            $this->commissions->recordForBooking($booking);

            $this->notifications->notify(
                $booking->customer_id,
                'payment_success',
                'Payment Successful',
                "Payment of ₹{$booking->total_amount} received for booking {$booking->booking_number}.",
                $booking->id,
                $booking->customer_id
            );

            return ['booking' => $booking->fresh(['deposit', 'payments']), 'payment' => $lockedPayment->fresh(), 'status' => 200];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{handled: bool, duplicate?: bool, error?: string, status: int}
     */
    public function handleWebhook(string $rawBody, string $signature, array $payload): array
    {
        $webhookSecret = (string) config('services.razorpay.webhook_secret');
        if ($webhookSecret === '') {
            return ['handled' => false, 'error' => 'Webhook secret not configured.', 'status' => 503];
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        if (! hash_equals($expected, $signature)) {
            return ['handled' => false, 'error' => 'Invalid webhook signature.', 'status' => 403];
        }

        $eventType = (string) ($payload['event'] ?? 'unknown');
        $entity = $payload['payload']['payment']['entity'] ?? $payload['payload']['order']['entity'] ?? [];
        $eventId = (string) ($payload['event_id'] ?? ($eventType.':'.($entity['id'] ?? sha1($rawBody))));

        return DB::transaction(function () use ($eventId, $eventType, $payload, $entity): array {
            if (RentalWebhookEvent::query()->where('event_id', $eventId)->exists()) {
                return ['handled' => true, 'duplicate' => true, 'status' => 200];
            }

            $event = RentalWebhookEvent::create([
                'gateway' => 'razorpay',
                'event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $payload,
            ]);

            $orderId = $entity['order_id'] ?? ($eventType === 'order.paid' ? ($entity['id'] ?? null) : null);
            $paymentId = $entity['id'] ?? null;

            if ($orderId) {
                $payment = RentalPayment::query()->where('gateway_order_id', $orderId)->first();
                if ($payment) {
                    if (in_array($eventType, ['payment.captured', 'order.paid'], true)) {
                        $this->markPaymentCaptured($payment, (string) $paymentId, $payload);
                    } elseif ($eventType === 'payment.failed' && $payment->payment_status !== 'paid') {
                        $payment->update([
                            'gateway_payment_id' => $paymentId,
                            'payment_status' => 'failed',
                            'gateway_response' => $payload,
                        ]);
                        $payment->booking?->update(['payment_status' => RentalBooking::PAYMENT_FAILED]);
                    }
                }
            }

            $event->update(['processed_at' => now()]);

            return ['handled' => true, 'duplicate' => false, 'status' => 200];
        });
    }

    /**
     * Owner confirms cash received at pickup (never auto-marked paid).
     *
     * @return array{booking?: RentalBooking, payment?: RentalPayment, error?: string, status?: int}
     */
    public function confirmCashReceived(RentalBooking $booking, User $ownerUser): array
    {
        if ($booking->payment_method !== 'cash_on_pickup') {
            return ['error' => 'Booking is not a Cash on Pickup booking.', 'status' => 422];
        }

        if ($booking->payment_status === RentalBooking::PAYMENT_PAID) {
            return ['error' => 'Cash payment has already been recorded.', 'status' => 422];
        }

        return DB::transaction(function () use ($booking, $ownerUser): array {
            $locked = RentalBooking::query()->with('deposit')->lockForUpdate()->findOrFail($booking->id);

            $payment = RentalPayment::create([
                'booking_id' => $locked->id,
                'user_id' => $locked->customer_id,
                'gateway' => 'cash',
                'amount' => $locked->total_amount,
                'currency' => 'INR',
                'payment_method' => 'cash_on_pickup',
                'payment_status' => 'paid',
                'gateway_response' => ['confirmed_by_owner_user_id' => $ownerUser->id],
                'paid_at' => now(),
            ]);

            $locked->update(['payment_status' => RentalBooking::PAYMENT_PAID]);
            if ($locked->deposit) {
                $locked->deposit->update(['payment_status' => 'held']);
            }
            $this->commissions->recordForBooking($locked);

            return ['booking' => $locked->fresh(['payments', 'deposit']), 'payment' => $payment, 'status' => 200];
        });
    }

    /**
     * @return array{payment?: RentalPayment, error?: string, status?: int}
     */
    public function refundPayment(RentalPayment $payment, float $amount): array
    {
        if ($payment->payment_status !== 'paid') {
            return ['error' => 'Only paid payments can be refunded.', 'status' => 422];
        }

        if ($payment->gateway === 'razorpay' && $payment->gateway_payment_id) {
            $keyId = (string) config('services.razorpay.key_id');
            $keySecret = (string) config('services.razorpay.key_secret');
            if ($keyId !== '' && $keySecret !== '') {
                $res = Http::withBasicAuth($keyId, $keySecret)
                    ->post("https://api.razorpay.com/v1/payments/{$payment->gateway_payment_id}/refund", [
                        'amount' => (int) round($amount * 100),
                    ]);
                if (! $res->successful()) {
                    return ['error' => 'Razorpay refund API call failed.', 'status' => 502];
                }
            }
        }

        $payment->update(['payment_status' => 'refunded']);
        $payment->booking?->update(['payment_status' => RentalBooking::PAYMENT_REFUNDED]);

        return ['payment' => $payment->fresh(), 'status' => 200];
    }
}
