<?php

namespace Tests\Feature;

use App\Models\DriverProfile;
use App\Models\Ride;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RideSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_search_rides_using_intermediate_pickup_points_and_ordered_stops(): void
    {
        $driver = User::factory()->create(['role' => 'passenger', 'name' => 'Alex Driver']);
        $token = $driver->createToken('google')->plainTextToken;

        $car = Vehicle::create([
            'user_id' => $driver->id,
            'vehicle_type' => 'car',
            'make' => 'Honda',
            'model' => 'City',
            'color' => 'Silver',
            'plate_number' => 'UK-07-AB-4321',
            'seats' => 4,
        ]);

        // Driver publishes: Saharanpur -> Chhutmalpur -> Biharigarh -> Dehradun
        $this->withToken($token)->postJson('/api/rides', [
            'vehicle_id' => $car->id,
            'origin_city' => 'Saharanpur',
            'destination_city' => 'Dehradun',
            'pickup_points' => ['Chhutmalpur', 'Biharigarh'],
            'journey_date' => now()->toDateString(),
            'departure_time' => '08:00',
            'available_seats' => 3,
            'price_per_seat' => 250,
        ])->assertCreated();

        // Confirm users table also stored destination_city and pickup_point
        $this->assertDatabaseHas('users', [
            'id' => $driver->id,
            'destination_city' => 'Dehradun',
            'pickup_point' => 'Chhutmalpur, Biharigarh',
        ]);

        // Scenario 1: Saharanpur -> Biharigarh matches!
        $this->getJson('/api/rides/search?origin=Saharanpur&destination=Biharigarh&passengers=1')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rides.0.origin_city', 'Saharanpur')
            ->assertJsonPath('rides.0.destination_city', 'Dehradun');

        // Scenario 2: Chhutmalpur -> Dehradun matches!
        $this->getJson('/api/rides/search?origin=Chhutmalpur&destination=Dehradun')
            ->assertOk()
            ->assertJsonPath('total', 1);

        // Scenario 3: Chhutmalpur -> Biharigarh matches!
        $this->getJson('/api/rides/search?origin=Chhutmalpur&destination=Biharigarh')
            ->assertOk()
            ->assertJsonPath('total', 1);

        // Scenario 4: Reverse direction Biharigarh -> Saharanpur must NOT match
        $this->getJson('/api/rides/search?origin=Biharigarh&destination=Saharanpur')
            ->assertOk()
            ->assertJsonPath('total', 0);

        // Scenario 5: Unrelated destination Saharanpur -> Mumbai must NOT match
        $this->getJson('/api/rides/search?origin=Saharanpur&destination=Mumbai')
            ->assertOk()
            ->assertJsonPath('total', 0);

        // Scenario 6: Previous date (yesterday) must be rejected
        $yesterday = now()->subDay()->toDateString();
        $this->getJson("/api/rides/search?origin=Saharanpur&destination=Dehradun&date={$yesterday}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);

        // Scenario 7: Blank origin or destination must be rejected (no Anywhere-to-Anywhere list)
        $this->getJson('/api/rides/search')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['origin', 'destination']);
    }

    public function test_can_match_rides_using_google_place_ids_and_nearby_coordinates(): void
    {
        $driver = User::factory()->create(['role' => 'passenger', 'name' => 'Gaurav Driver']);
        $token = $driver->createToken('google')->plainTextToken;

        $car = Vehicle::create([
            'user_id' => $driver->id,
            'vehicle_type' => 'car',
            'make' => 'Maruti',
            'model' => 'Dzire',
            'plate_number' => 'CH-01-AA-1234',
            'seats' => 4,
        ]);

        // Driver publishes Chandigarh -> Dehradun with Google Place IDs & coordinates
        $this->withToken($token)->postJson('/api/rides', [
            'vehicle_id' => $car->id,
            'origin_city' => 'Chandigarh',
            'destination_city' => 'Dehradun',
            'origin_address' => 'Chandigarh, India',
            'destination_address' => 'Dehradun, Uttarakhand, India',
            'origin_place_id' => 'place-chandigarh-1',
            'destination_place_id' => 'place-dehradun-1',
            'origin_lat' => 30.7333,
            'origin_lng' => 76.7794,
            'destination_lat' => 30.3165,
            'destination_lng' => 78.0322,
            'pickup_points' => ['Chhutmalpur', 'Biharigarh'],
            'journey_date' => now()->toDateString(),
            'departure_time' => '07:30',
            'available_seats' => 3,
            'price_per_seat' => 550,
        ])->assertCreated()
            ->assertJsonPath('ride.origin_place_id', 'place-chandigarh-1')
            ->assertJsonPath('ride.origin_address', 'Chandigarh, India');

        // Passenger picks Mohali (~8 km from Chandigarh) & ISBT Dehradun (~4 km from Dehradun) via coordinates
        $res = $this->getJson('/api/rides/search?' . http_build_query([
            'origin' => 'Mohali Bus Stand',
            'destination' => 'ISBT Clement Town',
            'origin_place_id' => 'place-mohali-1',
            'destination_place_id' => 'place-isbt-dehradun-1',
            'origin_lat' => 30.7046,
            'origin_lng' => 76.7179,
            'destination_lat' => 30.2890,
            'destination_lng' => 77.9980,
            'visitor_id' => 'coord-visitor',
            'save_history' => 1,
        ]));

        $res->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rides.0.origin_city', 'Chandigarh')
            ->assertJsonPath('rides.0.destination_city', 'Dehradun');

        // Confirm recent_searches saved place IDs and coordinates
        $this->getJson('/api/rides/recent-searches?visitor_id=coord-visitor')
            ->assertOk()
            ->assertJsonPath('recent_searches.0.origin_place_id', 'place-mohali-1')
            ->assertJsonPath('recent_searches.0.destination_place_id', 'place-isbt-dehradun-1');
    }

    public function test_can_search_rides_city_to_city_and_by_vehicle_type(): void
    {
        $carDriver = User::factory()->create(['role' => 'driver', 'name' => 'Alex Driver']);
        DriverProfile::create(['user_id' => $carDriver->id, 'license_verified' => true, 'rating_avg' => 4.9, 'total_trips' => 20]);
        $car = Vehicle::create([
            'user_id' => $carDriver->id,
            'vehicle_type' => 'car',
            'make' => 'Honda',
            'model' => 'City',
            'color' => 'Silver',
            'plate_number' => 'MH-02-AB-4321',
            'seats' => 4,
        ]);

        $truckDriver = User::factory()->create(['role' => 'driver', 'name' => 'Vikram Truck']);
        DriverProfile::create(['user_id' => $truckDriver->id, 'license_verified' => true, 'rating_avg' => 4.8, 'total_trips' => 45]);
        $miniTruck = Vehicle::create([
            'user_id' => $truckDriver->id,
            'vehicle_type' => 'minitruck',
            'make' => 'Tata',
            'model' => 'Ace',
            'color' => 'White',
            'plate_number' => 'MH-04-MT-1111',
            'seats' => 2,
        ]);

        Ride::create([
            'driver_id' => $carDriver->id,
            'vehicle_id' => $car->id,
            'origin_city' => 'Mumbai',
            'destination_city' => 'Pune',
            'pickup_point' => 'Lonavala',
            'pickup_points' => ['Lonavala'],
            'dropoff_point' => 'Shivajinagar',
            'journey_date' => now()->toDateString(),
            'departure_time' => '09:00',
            'arrival_time' => '12:15',
            'duration_label' => '3h 15m',
            'available_seats' => 3,
            'price_per_seat' => 450,
            'status' => 'scheduled',
        ]);

        Ride::create([
            'driver_id' => $truckDriver->id,
            'vehicle_id' => $miniTruck->id,
            'origin_city' => 'Mumbai',
            'destination_city' => 'Pune',
            'pickup_point' => 'Vashi',
            'pickup_points' => ['Vashi'],
            'dropoff_point' => 'Chakan',
            'journey_date' => now()->toDateString(),
            'departure_time' => '14:00',
            'arrival_time' => '17:30',
            'duration_label' => '3h 30m',
            'available_seats' => 2,
            'price_per_seat' => 1200,
            'status' => 'scheduled',
        ]);

        $response = $this->getJson('/api/rides/search?origin=Mumbai&destination=Pune&passengers=1&vehicle_type=minitruck&visitor_id=visitor-123&save_history=1');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rides.0.driver.name', 'Vikram Truck')
            ->assertJsonPath('rides.0.vehicle.vehicle_type', 'minitruck');

        $recentResponse = $this->getJson('/api/rides/recent-searches?visitor_id=visitor-123');
        $recentResponse->assertOk()
            ->assertJsonCount(1, 'recent_searches')
            ->assertJsonPath('recent_searches.0.origin_city', 'Mumbai')
            ->assertJsonPath('recent_searches.0.destination_city', 'Pune')
            ->assertJsonPath('recent_searches.0.vehicle_type', 'minitruck')
            ->assertJsonPath('recent_searches.0.results_count', 1);

        $searchId = $recentResponse->json('recent_searches.0.id');

        $this->deleteJson("/api/rides/recent-searches/{$searchId}?visitor_id=visitor-123")
            ->assertOk();

        $this->getJson('/api/rides/recent-searches?visitor_id=visitor-123')
            ->assertOk()
            ->assertJsonCount(0, 'recent_searches');
    }
}
