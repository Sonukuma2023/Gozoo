<?php

namespace Database\Seeders;

use App\Models\DriverProfile;
use App\Models\Ride;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with starter users, vehicles, and multi-stop carpool rides.
     */
    public function run(): void
    {
        $this->call(VehicleCatalogSeeder::class);

        $driver1 = User::updateOrCreate(
            ['email' => 'driver@rideshare.test'],
            [
                'name' => 'Alex Driver',
                'phone' => '+91 98200 11223',
                'role' => User::ROLE_DRIVER,
                'destination_city' => 'Dehradun',
                'pickup_point' => 'Chhutmalpur, Biharigarh',
                'password' => 'password123',
                'is_active' => true,
            ]
        );

        DriverProfile::updateOrCreate(
            ['user_id' => $driver1->id],
            ['license_verified' => true, 'years_experience' => 4, 'rating_avg' => 4.9, 'total_trips' => 42]
        );

        $driver2 = User::updateOrCreate(
            ['email' => 'priya.driver@rideshare.test'],
            [
                'name' => 'Priya Sharma',
                'phone' => '+91 98111 44556',
                'role' => User::ROLE_DRIVER,
                'destination_city' => 'Jaipur',
                'pickup_point' => 'Gurugram, Neemrana, Behror',
                'password' => 'password123',
                'is_active' => true,
            ]
        );

        DriverProfile::updateOrCreate(
            ['user_id' => $driver2->id],
            ['license_verified' => true, 'years_experience' => 6, 'rating_avg' => 4.8, 'total_trips' => 67]
        );

        User::updateOrCreate(
            ['email' => 'passenger@rideshare.test'],
            [
                'name' => 'Sam Passenger',
                'phone' => '+91 98200 99887',
                'role' => User::ROLE_PASSENGER,
                'password' => 'password123',
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@rideshare.test'],
            [
                'name' => 'Platform Admin',
                'phone' => '+91 98000 00001',
                'role' => User::ROLE_ADMIN,
                'password' => 'password123',
                'is_active' => true,
            ]
        );

        $car1 = Vehicle::updateOrCreate(
            ['plate_number' => 'UK-07-AB-4321'],
            [
                'user_id' => $driver1->id,
                'vehicle_type' => 'car',
                'make' => 'Honda',
                'model' => 'City',
                'year' => 2023,
                'color' => 'Silver',
                'seats' => 4,
                'is_primary' => true,
            ]
        );

        $car2 = Vehicle::updateOrCreate(
            ['plate_number' => 'DL-04-CD-8890'],
            [
                'user_id' => $driver2->id,
                'vehicle_type' => 'car',
                'make' => 'Hyundai',
                'model' => 'Creta',
                'year' => 2024,
                'color' => 'White',
                'seats' => 4,
                'is_primary' => true,
            ]
        );

        $miniTruck = Vehicle::updateOrCreate(
            ['plate_number' => 'MH-04-MT-7711'],
            [
                'user_id' => $driver1->id,
                'vehicle_type' => 'minitruck',
                'make' => 'Tata',
                'model' => 'Ace Gold',
                'year' => 2024,
                'color' => 'White',
                'seats' => 2,
                'is_primary' => false,
            ]
        );

        $bigTruck = Vehicle::updateOrCreate(
            ['plate_number' => 'DL-09-BT-9901'],
            [
                'user_id' => $driver2->id,
                'vehicle_type' => 'bigtruck',
                'make' => 'Ashok Leyland',
                'model' => 'Ecomet 1615',
                'year' => 2023,
                'color' => 'Yellow',
                'seats' => 2,
                'is_primary' => false,
            ]
        );

        $bike = Vehicle::updateOrCreate(
            ['plate_number' => 'UK-07-BK-1040'],
            [
                'user_id' => $driver1->id,
                'vehicle_type' => 'bike',
                'make' => 'Royal Enfield',
                'model' => 'Classic 350',
                'year' => 2025,
                'color' => 'Black',
                'fuel_type' => 'Petrol',
                'bike_type' => 'Cruiser',
                'engine_capacity' => 349,
                'seats' => 1,
                'total_seats' => 2,
                'available_passenger_seats' => 1,
                'is_primary' => false,
            ]
        );

        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        $sampleRides = [
            [
                'driver_id' => $driver1->id,
                'vehicle_id' => $car1->id,
                'origin_city' => 'Saharanpur',
                'destination_city' => 'Dehradun',
                'pickup_point' => 'Chhutmalpur, Biharigarh',
                'pickup_points' => ['Chhutmalpur', 'Biharigarh'],
                'dropoff_point' => 'ISBT Dehradun',
                'journey_date' => $today,
                'departure_time' => '08:00',
                'arrival_time' => '10:15',
                'duration_label' => '2h 15m',
                'distance_km' => 68,
                'available_seats' => 3,
                'price_per_seat' => 250,
            ],
            [
                'driver_id' => $driver1->id,
                'vehicle_id' => $car1->id,
                'origin_city' => 'Mumbai',
                'destination_city' => 'Pune',
                'pickup_point' => 'Vashi, Lonavala',
                'pickup_points' => ['Vashi', 'Lonavala'],
                'dropoff_point' => 'Shivajinagar Station',
                'journey_date' => $today,
                'departure_time' => '14:00',
                'arrival_time' => '17:15',
                'duration_label' => '3h 15m',
                'distance_km' => 149,
                'available_seats' => 3,
                'price_per_seat' => 450,
            ],
            [
                'driver_id' => $driver2->id,
                'vehicle_id' => $car2->id,
                'origin_city' => 'Delhi',
                'destination_city' => 'Jaipur',
                'pickup_point' => 'Gurugram, Neemrana, Behror',
                'pickup_points' => ['Gurugram', 'Neemrana', 'Behror'],
                'dropoff_point' => 'Sindhi Camp',
                'journey_date' => $tomorrow,
                'departure_time' => '07:00',
                'arrival_time' => '11:30',
                'duration_label' => '4h 30m',
                'distance_km' => 270,
                'available_seats' => 3,
                'price_per_seat' => 650,
            ],
            [
                'driver_id' => $driver1->id,
                'vehicle_id' => $miniTruck->id,
                'origin_city' => 'Mumbai',
                'destination_city' => 'Pune',
                'pickup_point' => 'Vashi APMC, Lonavala',
                'pickup_points' => ['Vashi APMC', 'Lonavala'],
                'dropoff_point' => 'Chakan MIDC',
                'journey_date' => $today,
                'departure_time' => '15:00',
                'arrival_time' => '18:30',
                'duration_label' => '3h 30m',
                'distance_km' => 149,
                'available_seats' => 2,
                'price_per_seat' => 1200,
            ],
            [
                'driver_id' => $driver2->id,
                'vehicle_id' => $bigTruck->id,
                'origin_city' => 'Delhi',
                'destination_city' => 'Jaipur',
                'pickup_point' => 'Gurugram, Neemrana',
                'pickup_points' => ['Gurugram', 'Neemrana'],
                'dropoff_point' => 'Vishwakarma Industrial Area',
                'journey_date' => $today,
                'departure_time' => '18:00',
                'arrival_time' => '23:00',
                'duration_label' => '5h 00m',
                'distance_km' => 270,
                'available_seats' => 2,
                'price_per_seat' => 2400,
            ],
            [
                'driver_id' => $driver1->id,
                'vehicle_id' => $bike->id,
                'origin_city' => 'Saharanpur',
                'destination_city' => 'Chhutmalpur',
                'pickup_point' => 'Clock Tower',
                'pickup_points' => ['Clock Tower'],
                'dropoff_point' => 'Chhutmalpur Chowk',
                'journey_date' => $today,
                'departure_time' => '06:30',
                'arrival_time' => '08:00',
                'duration_label' => '1h 30m',
                'distance_km' => 22,
                'available_seats' => 1,
                'price_per_seat' => 100,
            ],
        ];

        foreach ($sampleRides as $ride) {
            Ride::updateOrCreate(
                [
                    'driver_id' => $ride['driver_id'],
                    'origin_city' => $ride['origin_city'],
                    'destination_city' => $ride['destination_city'],
                    'journey_date' => $ride['journey_date'],
                    'departure_time' => $ride['departure_time'],
                ],
                array_merge($ride, ['status' => 'scheduled'])
            );
        }
    }
}
