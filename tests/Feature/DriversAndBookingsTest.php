<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DriversAndBookingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_passenger_cannot_publish_ride_without_car_then_adds_car_publishes_ride_and_books_other_ride(): void
    {
        // Both users start as default Passenger role (Google OAuth style)
        $alice = User::factory()->create(['role' => 'passenger', 'name' => 'Alice', 'is_active' => true]);
        $bob = User::factory()->create(['role' => 'passenger', 'name' => 'Bob', 'is_active' => true]);

        $aliceToken = $alice->createToken('alice-google')->plainTextToken;
        $bobToken = $bob->createToken('bob-google')->plainTextToken;

        // 1. Alice cannot publish a ride before adding a car
        $this->withToken($aliceToken)->postJson('/api/rides', [
            'origin_city' => 'Mumbai',
            'destination_city' => 'Pune',
            'journey_date' => now()->toDateString(),
            'departure_time' => '09:00',
            'available_seats' => 3,
            'price_per_seat' => 450,
        ])->assertUnprocessable();

        // 2. Alice adds her own car
        $carRes = $this->withToken($aliceToken)->postJson('/api/vehicles', [
            'vehicle_type' => 'car',
            'make' => 'Honda',
            'model' => 'City',
            'year' => 2024,
            'color' => 'Silver',
            'plate_number' => 'mh-02-zz-1122',
            'seats' => 4,
        ]);
        $carRes->assertCreated()
            ->assertJsonPath('vehicle.plate_number', 'MH-02-ZZ-1122');

        $aliceCarId = $carRes->json('vehicle.id');

        // 3. Alice publishes a ride and acts as Driver for that ride
        $rideRes = $this->withToken($aliceToken)->postJson('/api/rides', [
            'vehicle_id' => $aliceCarId,
            'origin_city' => 'Mumbai',
            'destination_city' => 'Pune',
            'origin_lat' => 19.0760,
            'origin_lng' => 72.8777,
            'destination_lat' => 18.5204,
            'destination_lng' => 73.8567,
            'distance_km' => 148.5,
            'duration_label' => '3h 10m',
            'journey_date' => now()->toDateString(),
            'departure_time' => '09:00',
            'available_seats' => 3,
            'price_per_seat' => 450,
        ]);
        $rideRes->assertCreated()
            ->assertJsonPath('ride.driver_id', $alice->id);

        $aliceRideId = $rideRes->json('ride.id');

        // 4. Alice cannot book her own ride
        $this->withToken($aliceToken)->postJson('/api/bookings', [
            'ride_id' => $aliceRideId,
            'seats_requested' => 1,
        ])->assertUnprocessable();

        // 5. Bob searches and books Alice's ride as a Passenger
        $this->getJson('/api/rides/search?origin=Mumbai&destination=Pune&passengers=2')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->app['auth']->forgetGuards();
        $bookingRes = $this->withToken($bobToken)->postJson('/api/bookings', [
            'ride_id' => $aliceRideId,
            'seats_requested' => 2,
            'pickup_note' => 'Picking up near Dadar',
        ]);
        $bookingRes->assertCreated()
            ->assertJsonPath('booking.status', Booking::STATUS_PENDING)
            ->assertJsonPath('booking.total_price', 900);

        $bookingId = $bookingRes->json('booking.id');

        // 5b. Same passenger CANNOT book the same ride again (422)
        $this->withToken($bobToken)->postJson('/api/bookings', [
            'ride_id' => $aliceRideId,
            'seats_requested' => 1,
        ])->assertUnprocessable();

        // 5c. Same passenger CANNOT book another ride on the SAME journey_date (422)
        $this->app['auth']->forgetGuards();
        $charlie = User::factory()->create(['role' => 'passenger', 'name' => 'Charlie', 'is_active' => true]);
        $charlieToken = $charlie->createToken('charlie-google')->plainTextToken;
        $charlieCarId = $this->withToken($charlieToken)->postJson('/api/vehicles', [
            'make' => 'Tata',
            'model' => 'Tiago',
            'plate_number' => 'MH-14-CC-3333',
            'seats' => 4,
        ])->json('vehicle.id');

        $sameDateRideId = $this->withToken($charlieToken)->postJson('/api/rides', [
            'vehicle_id' => $charlieCarId,
            'origin_city' => 'Mumbai',
            'destination_city' => 'Nashik',
            'journey_date' => now()->toDateString(),
            'departure_time' => '15:00',
            'available_seats' => 2,
            'price_per_seat' => 400,
        ])->json('ride.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($bobToken)->postJson('/api/bookings', [
            'ride_id' => $sameDateRideId,
            'seats_requested' => 1,
        ])->assertUnprocessable();

        // 5d. Chat is blocked while booking is still pending (422)
        $this->withToken($bobToken)->getJson("/api/bookings/{$bookingId}/messages")
            ->assertUnprocessable();

        // 6. Bob cannot accept his own booking request (only Alice, the ride's driver, can)
        $this->withToken($bobToken)->patchJson("/api/bookings/{$bookingId}/status", [
            'status' => Booking::STATUS_ACCEPTED,
        ])->assertForbidden();

        // 7. Alice accepts Bob's request -> seats drop from 3 to 1
        $this->app['auth']->forgetGuards();
        $this->withToken($aliceToken)->patchJson("/api/bookings/{$bookingId}/status", [
            'status' => Booking::STATUS_ACCEPTED,
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', Booking::STATUS_ACCEPTED)
            ->assertJsonPath('ride.available_seats', 1);

        // 7b. Now that booking is accepted, Driver (Alice) and Passenger (Bob) can chat in real time!
        $this->withToken($aliceToken)->postJson("/api/bookings/{$bookingId}/messages", [
            'message' => 'Hi Bob, please reach Dadar gate by 8:50 AM.',
        ])->assertCreated()
            ->assertJsonPath('message.sender_id', $alice->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($bobToken)->postJson("/api/bookings/{$bookingId}/messages", [
            'message' => 'Sure Alice, I will be there!',
        ])->assertCreated()
            ->assertJsonPath('message.sender_id', $bob->id);

        $this->withToken($bobToken)->getJson("/api/bookings/{$bookingId}/messages")
            ->assertOk()
            ->assertJsonCount(2, 'messages');

        // Unauthorized third user (Charlie) cannot read chat (403)
        $this->app['auth']->forgetGuards();
        $this->withToken($charlieToken)->getJson("/api/bookings/{$bookingId}/messages")
            ->assertForbidden();

        // 8. Bob also adds a car and publishes a ride, and Alice (a driver on her own ride) books Bob's ride as a Passenger!
        $this->app['auth']->forgetGuards();
        $bobCarId = $this->withToken($bobToken)->postJson('/api/vehicles', [
            'make' => 'Maruti',
            'model' => 'Swift',
            'plate_number' => 'MH-12-AA-9999',
            'seats' => 4,
        ])->json('vehicle.id');

        $bobRideId = $this->withToken($bobToken)->postJson('/api/rides', [
            'vehicle_id' => $bobCarId,
            'origin_city' => 'Pune',
            'destination_city' => 'Mumbai',
            'journey_date' => now()->addDay()->toDateString(),
            'departure_time' => '17:00',
            'available_seats' => 2,
            'price_per_seat' => 500,
        ])->json('ride.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($aliceToken)->postJson('/api/bookings', [
            'ride_id' => $bobRideId,
            'seats_requested' => 1,
        ])->assertCreated();
    }

    public function test_accepted_booking_cancellation_ride_cancellation_notifications_and_ride_driver_management(): void
    {
        $driverOwner = User::factory()->create(['role' => 'passenger', 'name' => 'Rahul', 'phone' => '+91 90000 11111', 'is_active' => true]);
        $passenger = User::factory()->create(['role' => 'passenger', 'name' => 'Priya', 'is_active' => true]);

        $ownerToken = $driverOwner->createToken('owner-google')->plainTextToken;
        $passengerToken = $passenger->createToken('passenger-google')->plainTextToken;

        $carId = $this->withToken($ownerToken)->postJson('/api/vehicles', [
            'vehicle_type' => 'car',
            'make' => 'Hyundai',
            'model' => 'Creta',
            'plate_number' => 'DL-01-XY-7788',
            'seats' => 4,
        ])->json('vehicle.id');

        // 1. Add a new driver ("Who's Driving"), edit same driver, and activate
        $addDriverRes = $this->withToken($ownerToken)->postJson('/api/ride-drivers', [
            'name' => 'Amit Kumar',
            'phone' => '+91 98111 22222',
            'license_number' => 'DL-14-2021-1001',
            'is_active' => true,
        ]);
        $addDriverRes->assertCreated()
            ->assertJsonPath('ride_driver.name', 'Amit Kumar')
            ->assertJsonPath('ride_driver.is_active', true);

        $rideDriverId = $addDriverRes->json('ride_driver.id');

        // Publish ride with Amit Kumar as who's driving
        $rideRes = $this->withToken($ownerToken)->postJson('/api/rides', [
            'vehicle_id' => $carId,
            'ride_driver_id' => $rideDriverId,
            'origin_city' => 'Delhi',
            'destination_city' => 'Jaipur',
            'journey_date' => now()->addDays(2)->toDateString(),
            'departure_time' => '08:00',
            'available_seats' => 3,
            'price_per_seat' => 600,
        ]);
        $rideRes->assertCreated()
            ->assertJsonPath('ride.driving_driver_name', 'Amit Kumar')
            ->assertJsonPath('ride.ride_driver_id', $rideDriverId);

        $rideId = $rideRes->json('ride.id');

        // Edit the same driver -> scheduled ride updates too
        $this->withToken($ownerToken)->putJson("/api/ride-drivers/{$rideDriverId}", [
            'name' => 'Amit Verma',
            'phone' => '+91 98111 33333',
            'license_number' => 'DL-14-2021-1001',
            'is_active' => true,
        ])->assertOk()
            ->assertJsonPath('ride_driver.name', 'Amit Verma');

        $this->assertDatabaseHas('rides', [
            'id' => $rideId,
            'driving_driver_name' => 'Amit Verma',
        ]);

        // Edit the ride details & switch back to Self (ride_driver_id = null)
        $this->withToken($ownerToken)->putJson("/api/rides/{$rideId}", [
            'vehicle_id' => $carId,
            'ride_driver_id' => null,
            'origin_city' => 'Delhi',
            'destination_city' => 'Jaipur',
            'journey_date' => now()->addDays(2)->toDateString(),
            'departure_time' => '09:30',
            'available_seats' => 4,
            'price_per_seat' => 650,
        ])->assertOk()
            ->assertJsonPath('ride.driving_driver_name', 'Rahul')
            ->assertJsonPath('ride.available_seats', 4);

        // 2. Passenger books 2 seats, Driver accepts -> seats drop 4 -> 2
        $this->app['auth']->forgetGuards();
        $bookingId = $this->withToken($passengerToken)->postJson('/api/bookings', [
            'ride_id' => $rideId,
            'seats_requested' => 2,
        ])->assertCreated()->json('booking.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->patchJson("/api/bookings/{$bookingId}/status", [
            'status' => Booking::STATUS_ACCEPTED,
        ])->assertOk()
            ->assertJsonPath('ride.available_seats', 2);

        // 3. Passenger cancels directly AFTER booking was accepted with reason (no admin approval) -> seats restored (2 -> 4) & both sides notified
        $this->app['auth']->forgetGuards();
        $this->withToken($passengerToken)->postJson("/api/bookings/{$bookingId}/cancel", [
            'reason' => 'Change of travel plans',
            'note' => 'Postponing trip to next week',
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', Booking::STATUS_CANCELLED)
            ->assertJsonPath('booking.cancelled_by', 'passenger')
            ->assertJsonPath('booking.cancellation_reason', 'Change of travel plans')
            ->assertJsonPath('ride.available_seats', 4);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $driverOwner->id,
            'type' => UserNotification::TYPE_BOOKING_CANCELLED_BY_PASSENGER,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $passenger->id,
            'type' => UserNotification::TYPE_BOOKING_CANCELLED_SELF,
        ]);

        // 4. Passenger books again -> Driver accepts -> Driver requests cancellation for individual passenger -> Admin approves
        $this->app['auth']->forgetGuards();
        $secondBookingId = $this->withToken($passengerToken)->postJson('/api/bookings', [
            'ride_id' => $rideId,
            'seats_requested' => 1,
        ])->assertCreated()->json('booking.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->patchJson("/api/bookings/{$secondBookingId}/status", [
            'status' => Booking::STATUS_ACCEPTED,
        ])->assertOk()
            ->assertJsonPath('ride.available_seats', 3);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Admin User', 'is_active' => true]);
        $adminToken = $admin->createToken('admin-google')->plainTextToken;

        // Driver cannot directly cancel an individual passenger
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->deleteJson("/api/bookings/{$secondBookingId}", [
            'reason' => 'Passenger unreachable / no-show',
        ])->assertForbidden();

        // Driver submits individual passenger cancellation request to Admin
        $this->withToken($ownerToken)->postJson("/api/bookings/{$secondBookingId}/driver-cancel-request", [
            'reason' => 'Passenger unreachable / no-show',
            'note' => 'Did not answer phone calls',
        ])->assertOk()
            ->assertJsonPath('booking.status', Booking::STATUS_ACCEPTED)
            ->assertJsonPath('booking.cancellation_status', Booking::CANCELLATION_PENDING_ADMIN);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $admin->id,
            'type' => UserNotification::TYPE_BOOKING_CANCEL_REQUESTED,
        ]);

        // Non-admin cannot approve individual passenger cancellation
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->postJson("/api/admin/booking-cancellations/{$secondBookingId}/approve")->assertForbidden();

        // Admin approves individual passenger cancellation -> booking cancelled & seat restored (3 -> 4)
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->postJson("/api/admin/booking-cancellations/{$secondBookingId}/approve", [
            'admin_note' => 'Approved removal',
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', Booking::STATUS_CANCELLED)
            ->assertJsonPath('booking.cancelled_by', 'driver')
            ->assertJsonPath('ride.available_seats', 4);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $passenger->id,
            'type' => UserNotification::TYPE_BOOKING_CANCELLED_BY_DRIVER,
        ]);

        // 5. Driver directly cancels their own ride with a reason (NO admin approval required) -> passengers notified
        $this->app['auth']->forgetGuards();
        $thirdBookingId = $this->withToken($passengerToken)->postJson('/api/bookings', [
            'ride_id' => $rideId,
            'seats_requested' => 1,
        ])->assertCreated()->json('booking.id');

        $this->app['auth']->forgetGuards();
        // Reason is required
        $this->withToken($ownerToken)->postJson("/api/rides/{$rideId}/cancel", [])->assertUnprocessable();

        $this->withToken($ownerToken)->postJson("/api/rides/{$rideId}/cancel", [
            'reason' => 'Vehicle breakdown / mechanical issue',
            'note' => 'Alternator issue before departure',
        ])
            ->assertOk()
            ->assertJsonPath('ride.status', 'cancelled')
            ->assertJsonPath('notified_passengers_count', 1);

        $this->assertDatabaseHas('bookings', [
            'id' => $thirdBookingId,
            'status' => Booking::STATUS_CANCELLED,
            'cancelled_by' => 'driver',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $passenger->id,
            'type' => UserNotification::TYPE_RIDE_CANCELLED_BY_DRIVER,
        ]);

        // 5. Notification fetch & mark read
        $this->app['auth']->forgetGuards();
        $this->withToken($passengerToken)->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonStructure(['notifications', 'unread_count']);

        $this->withToken($passengerToken)->postJson('/api/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }
}
