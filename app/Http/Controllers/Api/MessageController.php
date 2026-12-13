<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function index(Request $request, int $bookingId): JsonResponse
    {
        $booking = Booking::find($bookingId);
        $error = $this->authorizeChatAccess($request, $booking);
        if ($error) {
            return $error;
        }

        $afterId = (int) $request->query('after_id', 0);

        $messages = Message::query()
            ->where('booking_id', $booking->id)
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->with('sender:id,name,avatar_url')
            ->orderBy('id')
            ->get();

        return response()->json([
            'messages' => $messages,
            'booking_id' => $booking->id,
        ]);
    }

    public function store(Request $request, int $bookingId): JsonResponse
    {
        $booking = Booking::find($bookingId);
        $error = $this->authorizeChatAccess($request, $booking);
        if ($error) {
            return $error;
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $text = trim($validated['message']);
        if ($text === '') {
            return response()->json(['message' => 'Message cannot be empty.'], 422);
        }

        $message = Message::create([
            'booking_id' => $booking->id,
            'sender_id' => $request->user()->id,
            'message' => $text,
        ]);

        $message->load('sender:id,name,avatar_url');

        return response()->json([
            'message' => $message,
        ], 201);
    }

    private function authorizeChatAccess(Request $request, ?Booking $booking): ?JsonResponse
    {
        if (! $booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        $user = $request->user();
        if (! $user || ($booking->passenger_id !== $user->id && $booking->driver_id !== $user->id)) {
            return response()->json(['message' => 'You are not allowed to access this chat.'], 403);
        }

        if ($booking->status !== Booking::STATUS_ACCEPTED) {
            return response()->json([
                'message' => 'Chat is available only after the driver accepts the booking request.',
            ], 422);
        }

        return null;
    }
}
