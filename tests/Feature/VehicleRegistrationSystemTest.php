<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehicleRegistrationSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_vehicle_catalog_endpoints_return_filtered_active_makes_and_models(): void
    {
        $this->getJson('/api/vehicle-types')
            ->assertOk()
            ->assertJsonCount(4, 'vehicle_types')
            ->assertJsonPath('vehicle_types.0.value', 'car')
            ->assertJsonPath('vehicle_types.1.value', 'bike')
            ->assertJsonPath('vehicle_types.2.value', 'minitruck')
            ->assertJsonPath('vehicle_types.3.value', 'bigtruck');

        // Car makes should include Maruti Suzuki and NOT Hero/BharatBenz
        $carMakesRes = $this->getJson('/api/vehicle-makes?vehicle_type=car')->assertOk();
        $carMakeNames = collect($carMakesRes->json('makes'))->pluck('name')->all();
        $this->assertContains('Maruti Suzuki', $carMakeNames);
        $this->assertNotContains('Royal Enfield', $carMakeNames);
        $this->assertNotContains('BharatBenz', $carMakeNames);

        $marutiId = collect($carMakesRes->json('makes'))->firstWhere('name', 'Maruti Suzuki')['id'];

        $marutiModelsRes = $this->getJson("/api/vehicle-models?vehicle_type=car&vehicle_make_id={$marutiId}")
            ->assertOk();
        $marutiModelNames = collect($marutiModelsRes->json('models'))->pluck('name')->all();
        $this->assertContains('Swift', $marutiModelNames);
        $this->assertContains('Ertiga', $marutiModelNames);
        $this->assertNotContains('Creta', $marutiModelNames);

        // Cross-type mismatch rejected (Maruti Car ID queried under bike)
        $this->getJson("/api/vehicle-models?vehicle_type=bike&vehicle_make_id={$marutiId}")
            ->assertUnprocessable();

        // Bike brands & models
        $bikeMakesRes = $this->getJson('/api/vehicle-makes?vehicle_type=bike')->assertOk();
        $bikeMakeNames = collect($bikeMakesRes->json('makes'))->pluck('name')->all();
        $this->assertContains('Hero', $bikeMakeNames);
        $this->assertContains('Royal Enfield', $bikeMakeNames);
        $this->assertContains('Ather', $bikeMakeNames);
        $this->assertContains('Ola Electric', $bikeMakeNames);

        // Inactive makes/models are excluded
        $inactiveMake = VehicleMake::create([
            'vehicle_type' => 'car',
            'name' => 'Archived Brand',
            'status' => VehicleMake::STATUS_INACTIVE,
        ]);
        VehicleModel::create([
            'vehicle_make_id' => $marutiId,
            'vehicle_type' => 'car',
            'name' => 'Archived Model',
            'status' => VehicleModel::STATUS_INACTIVE,
        ]);

        $carMakesAfter = collect($this->getJson('/api/vehicle-makes?vehicle_type=car')->json('makes'))
            ->pluck('name')
            ->all();
        $this->assertNotContains($inactiveMake->name, $carMakesAfter);

        $marutiModelsAfter = collect($this->getJson("/api/vehicle-models?vehicle_type=car&vehicle_make_id={$marutiId}")->json('models'))
            ->pluck('name')
            ->all();
        $this->assertNotContains('Archived Model', $marutiModelsAfter);
    }

    public function test_driver_can_register_edit_delete_all_four_vehicle_types_with_uploads_and_ownership_protection(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $driver = User::factory()->create(['role' => 'passenger', 'name' => 'Vikram', 'is_active' => true]);
        $otherDriver = User::factory()->create(['role' => 'passenger', 'name' => 'Suresh', 'is_active' => true]);

        $token = $driver->createToken('driver-token')->plainTextToken;
        $otherToken = $otherDriver->createToken('other-token')->plainTextToken;

        $maruti = VehicleMake::where('vehicle_type', 'car')->where('name', 'Maruti Suzuki')->firstOrFail();
        $swift = VehicleModel::where('vehicle_make_id', $maruti->id)->where('name', 'Swift')->firstOrFail();

        // Validation: available_passenger_seats > total_seats rejected
        $this->withToken($token)->postJson('/api/vehicles', [
            'vehicle_type' => 'car',
            'vehicle_make_id' => $maruti->id,
            'vehicle_model_id' => $swift->id,
            'manufacturing_year' => 2024,
            'vehicle_color' => 'White',
            'registration_number' => 'MH-02-AB-1001',
            'fuel_type' => 'Petrol',
            'total_seats' => 4,
            'available_passenger_seats' => 5,
        ])->assertUnprocessable();

        // 1. Register Car with RC document & Vehicle image
        $carRes = $this->withToken($token)->post('/api/vehicles', [
            'vehicle_type' => 'car',
            'vehicle_make_id' => $maruti->id,
            'vehicle_model_id' => $swift->id,
            'manufacturing_year' => 2024,
            'vehicle_color' => 'White',
            'registration_number' => 'mh-02-ab-1001',
            'fuel_type' => 'Petrol',
            'total_seats' => 5,
            'available_passenger_seats' => 4,
            'rc_document' => UploadedFile::fake()->create('rc.pdf', 200, 'application/pdf'),
            'vehicle_image' => UploadedFile::fake()->image('swift.jpg'),
        ], ['Accept' => 'application/json']);

        $carRes->assertCreated()
            ->assertJsonPath('vehicle.make', 'Maruti Suzuki')
            ->assertJsonPath('vehicle.model', 'Swift')
            ->assertJsonPath('vehicle.plate_number', 'MH-02-AB-1001')
            ->assertJsonPath('vehicle.has_rc_document', true);

        $carId = $carRes->json('vehicle.id');

        // 2. Register Bike with Custom Model ("Other")
        $re = VehicleMake::where('vehicle_type', 'bike')->where('name', 'Royal Enfield')->firstOrFail();
        $bikeRes = $this->withToken($token)->postJson('/api/vehicles', [
            'vehicle_type' => 'bike',
            'vehicle_make_id' => $re->id,
            'vehicle_model_id' => 'other',
            'custom_model' => 'Classic 350 Signals',
            'manufacturing_year' => 2025,
            'vehicle_color' => 'Green',
            'registration_number' => 'DL-08-BK-2002',
            'fuel_type' => 'Petrol',
            'bike_type' => 'Cruiser',
            'engine_capacity' => 349,
        ])->assertCreated();

        $bikeRes->assertJsonPath('vehicle.make', 'Royal Enfield')
            ->assertJsonPath('vehicle.custom_model', 'Classic 350 Signals')
            ->assertJsonPath('vehicle.model', 'Classic 350 Signals');

        // 3. Register Mini Truck with Custom Make & Model ("Other")
        $miniRes = $this->withToken($token)->postJson('/api/vehicles', [
            'vehicle_type' => 'minitruck',
            'vehicle_make_id' => 'other',
            'custom_make' => 'Force Motors',
            'vehicle_model_id' => 'other',
            'custom_model' => 'Trump 40',
            'manufacturing_year' => 2023,
            'vehicle_color' => 'Yellow',
            'registration_number' => 'KA-01-MT-3003',
            'fuel_type' => 'Diesel',
            'body_type' => 'Open',
            'load_capacity' => 1250,
            'number_of_wheels' => 4,
        ])->assertCreated();

        $miniRes->assertJsonPath('vehicle.custom_make', 'Force Motors')
            ->assertJsonPath('vehicle.body_type', 'Open')
            ->assertJsonPath('vehicle.load_capacity', 1250);

        // 4. Register Big Truck (BharatBenz) + validate GVW > 0
        $bb = VehicleMake::where('vehicle_type', 'bigtruck')->where('name', 'BharatBenz')->firstOrFail();
        $bbModel = VehicleModel::where('vehicle_make_id', $bb->id)->where('name', '2823C')->firstOrFail();

        $this->withToken($token)->postJson('/api/vehicles', [
            'vehicle_type' => 'bigtruck',
            'vehicle_make_id' => $bb->id,
            'vehicle_model_id' => $bbModel->id,
            'manufacturing_year' => 2024,
            'vehicle_color' => 'White',
            'registration_number' => 'GJ-05-BT-4004',
            'fuel_type' => 'Diesel',
            'body_type' => 'Container',
            'number_of_wheels' => 10,
            'axle_count' => 3,
            'gross_vehicle_weight' => 0,
            'load_capacity' => 18000,
        ])->assertUnprocessable();

        $bigRes = $this->withToken($token)->postJson('/api/vehicles', [
            'vehicle_type' => 'bigtruck',
            'vehicle_make_id' => $bb->id,
            'vehicle_model_id' => $bbModel->id,
            'manufacturing_year' => 2024,
            'vehicle_color' => 'White',
            'registration_number' => 'GJ-05-BT-4004',
            'fuel_type' => 'Diesel',
            'body_type' => 'Container',
            'number_of_wheels' => 10,
            'axle_count' => 3,
            'gross_vehicle_weight' => 28000,
            'load_capacity' => 18000,
        ])->assertCreated();

        $bigId = $bigRes->json('vehicle.id');

        // Multiple vehicles listed
        $this->withToken($token)->getJson('/api/vehicles')
            ->assertOk()
            ->assertJsonCount(4, 'vehicles');

        // Ownership protection: another driver gets 403 on show, edit, rc-document, delete
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson("/api/vehicles/{$carId}")->assertForbidden();
        $this->withToken($otherToken)->get("/api/vehicles/{$carId}/rc-document", ['Accept' => 'application/json'])->assertForbidden();
        $this->withToken($otherToken)->putJson("/api/vehicles/{$carId}", [
            'vehicle_type' => 'car',
            'vehicle_make_id' => $maruti->id,
            'vehicle_model_id' => $swift->id,
            'manufacturing_year' => 2024,
            'vehicle_color' => 'Black',
            'registration_number' => 'MH-02-AB-1001',
            'fuel_type' => 'Petrol',
            'total_seats' => 5,
            'available_passenger_seats' => 4,
        ])->assertForbidden();
        $this->withToken($otherToken)->deleteJson("/api/vehicles/{$carId}")->assertForbidden();

        // Owner edits vehicle
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson("/api/vehicles/{$carId}", [
            'vehicle_type' => 'car',
            'vehicle_make_id' => $maruti->id,
            'vehicle_model_id' => $swift->id,
            'manufacturing_year' => 2024,
            'vehicle_color' => 'Silver',
            'registration_number' => 'MH-02-AB-1001',
            'fuel_type' => 'CNG',
            'total_seats' => 5,
            'available_passenger_seats' => 3,
        ])->assertOk()
            ->assertJsonPath('vehicle.color', 'Silver')
            ->assertJsonPath('vehicle.fuel_type', 'CNG')
            ->assertJsonPath('vehicle.available_passenger_seats', 3);

        // Publish ride with registered vehicle (capacity respected)
        $this->withToken($token)->postJson('/api/rides', [
            'vehicle_id' => $carId,
            'origin_city' => 'Mumbai',
            'destination_city' => 'Pune',
            'journey_date' => now()->addDay()->toDateString(),
            'departure_time' => '09:00',
            'available_seats' => 4, // > 3 available passenger seats
            'price_per_seat' => 450,
        ])->assertUnprocessable();

        $this->withToken($token)->postJson('/api/rides', [
            'vehicle_id' => $carId,
            'origin_city' => 'Mumbai',
            'destination_city' => 'Pune',
            'journey_date' => now()->addDay()->toDateString(),
            'departure_time' => '09:00',
            'available_seats' => 3,
            'price_per_seat' => 450,
        ])->assertCreated();

        // Owner deletes unused Big Truck
        $this->withToken($token)->deleteJson("/api/vehicles/{$bigId}")->assertOk();
    }
}
