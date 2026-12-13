<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentalBooking;
use App\Models\RentalPayment;
use App\Services\Rentals\RentalPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RentalPaymentController extends Controller
{
    public function __construct(
        private readonly RentalPaymentService $paymentService,
    ) {}

    public function createOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:rental_bookings,id'],
        ]);

        $booking = RentalBooking::findOrFail($validated['booking_id']);
        $result = $this->paymentService->createRazorpayOrder($booking, $request->user());

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Razorpay order created.',
            'payment' => $result['payment'],
            'razorpay_order' => $result['razorpay_order'],
            'key_id' => $result['key_id'],
        ], 201);
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        $result = $this->paymentService->verifyRazorpaySignature($validated, $request->user());

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Payment verified successfully.',
            'booking' => $result['booking'],
            'payment' => $result['payment'],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $payment = RentalPayment::with('booking.owner')->find($id);
        if (! $payment) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        $user = $request->user();
        $isOwner = $payment->booking?->owner?->user_id === $user->id;
        if (! $user->isAdmin() && $payment->user_id !== $user->id && ! $isOwner) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        return response()->json(['payment' => $payment]);
    }

    public function refund(Request $request, int $id): JsonResponse
    {
        $payment = RentalPayment::with('booking')->find($id);
        if (! $payment) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Only admins can initiate refunds.'], 403);
        }

        $amount = (float) ($request->input('amount') ?? $payment->amount);
        $result = $this->paymentService->refundPayment($payment, $amount);

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Refund processed.', 'payment' => $result['payment']]);
    }

    public function webhook(Request $request): JsonResponse
    {
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $rawBody = $request->getContent();
        $payload = $request->all();

        $result = $this->paymentService->handleWebhook($rawBody, $signature, $payload);

        if (! $result['handled']) {
            return response()->json(['message' => $result['error'] ?? 'Webhook rejected.'], $result['status']);
        }

        return response()->json([
            'status' => 'ok',
            'duplicate' => $result['duplicate'] ?? false,
        ]);
    }
}
