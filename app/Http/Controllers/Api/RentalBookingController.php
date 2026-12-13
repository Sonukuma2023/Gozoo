<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentalBooking;
use App\Models\RentalReview;
use App\Services\Rentals\RentalBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RentalBookingController extends Controller
{
    public function __construct(
        private readonly RentalBookingService $bookingService,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vehicle_id' => ['required', 'integer', 'exists:rental_vehicles,id'],
            'pickup_at' => ['required', 'date'],
            'return_at' => ['required', 'date', 'after:pickup_at'],
            'payment_method' => ['required', 'string', 'in:online,cash_on_pickup'],
            'customer_dl_number' => ['nullable', 'string', 'max:80'],
            'agreement_accepted' => ['required', 'accepted'],
        ]);

        $result = $this->bookingService->createBooking($request->user(), $validated, $request->ip());

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Rental booking request submitted.',
            'booking' => $result['booking'],
        ], 201);
    }

    public function myBookings(Request $request): JsonResponse
    {
        $this->bookingService->releaseExpiredHolds();

        $bookings = RentalBooking::query()
            ->where('customer_id', $request->user()->id)
            ->with([
                'vehicle.images',
                'owner:id,full_name,city,state,kyc_status',
                'deposit',
                'payments',
                'inspections.images',
                'cancellation',
                'review',
            ])
            ->latest()
            ->get();

        return response()->json(['bookings' => $bookings]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::query()
            ->with([
                'vehicle.images',
                'owner:id,user_id,full_name,phone,address,city,state,kyc_status',
                'deposit',
                'payments',
                'inspections.images',
                'agreement',
                'cancellation',
                'review',
            ])
            ->find($id);

        if (! $booking) {
            return response()->json(['message' => 'Rental booking not found.'], 404);
        }

        $user = $request->user();
        $isOwner = $booking->owner && $booking->owner->user_id === $user->id;
        if (! $user->isAdmin() && $booking->customer_id !== $user->id && ! $isOwner) {
            return response()->json(['message' => 'You do not have access to this booking.'], 403);
        }

        $data = $booking->toArray();
        // Only reveal owner's phone/exact pickup details once confirmed/active
        if ($booking->customer_id === $user->id && ! in_array($booking->booking_status, [
            RentalBooking::STATUS_CONFIRMED,
            RentalBooking::STATUS_ACTIVE_RENTAL,
            RentalBooking::STATUS_RETURNED,
            RentalBooking::STATUS_COMPLETED,
        ], true)) {
            if (isset($data['owner']['phone'])) {
                $data['owner']['phone'] = null;
            }
        }

        return response()->json(['booking' => $data]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('owner')->find($id);
        if (! $booking) {
            return response()->json(['message' => 'Rental booking not found.'], 404);
        }

        $user = $request->user();
        if ($booking->customer_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'Not authorized to cancel this booking.'], 403);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $role = $user->isAdmin() && $booking->customer_id !== $user->id ? 'admin' : 'customer';
        $result = $this->bookingService->cancelBooking($booking, $user, $role, trim($validated['reason']));

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Rental booking cancelled.',
            'booking' => $result['booking'],
        ]);
    }

    public function storeReview(Request $request, int $id): JsonResponse
    {
        $booking = RentalBooking::with('vehicle')->find($id);
        if (! $booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        if ($booking->customer_id !== $request->user()->id) {
            return response()->json(['message' => 'Only the customer can review this booking.'], 403);
        }

        if ($booking->booking_status !== RentalBooking::STATUS_COMPLETED) {
            return response()->json(['message' => 'You can review a vehicle after completing the rental.'], 422);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $review = RentalReview::updateOrCreate(
            ['booking_id' => $booking->id],
            [
                'vehicle_id' => $booking->vehicle_id,
                'customer_id' => $request->user()->id,
                'rating' => (int) $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]
        );

        $avg = round((float) RentalReview::query()->where('vehicle_id', $booking->vehicle_id)->avg('rating'), 2);
        $count = RentalReview::query()->where('vehicle_id', $booking->vehicle_id)->count();
        $booking->vehicle?->update(['rating_avg' => $avg, 'total_reviews' => $count]);

        return response()->json(['message' => 'Review submitted.', 'review' => $review], 201);
    }
}
