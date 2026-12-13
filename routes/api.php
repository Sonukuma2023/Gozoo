<?php

use App\Http\Controllers\Api\AdminBookingCancellationController;
use App\Http\Controllers\Api\AdminDieselController;
use App\Http\Controllers\Api\AdminRideCancellationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DieselDeliveryController;
use App\Http\Controllers\Api\DieselDistributorController;
use App\Http\Controllers\Api\DieselDriverController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\RentalAdminController;
use App\Http\Controllers\Api\RentalBookingController;
use App\Http\Controllers\Api\RentalOwnerController;
use App\Http\Controllers\Api\RentalPaymentController;
use App\Http\Controllers\Api\RentalVehicleController;
use App\Http\Controllers\Api\RideController;
use App\Http\Controllers\Api\RideDriverController;
use App\Http\Controllers\Api\VehicleCatalogController;
use App\Http\Controllers\Api\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/test', function () {
    $apiUrl = rtrim((string) (config('services.apisathi.url') ?: env('DL_API_URL', 'https://apisathi.in/gw/v1/driving-license-v1')), '/') . '/';
    $apiKey = (string) (config('services.apisathi.key') ?: env('DL_API_KEY', ''));

    if ($apiKey === '') {
        return response()->json([
            'error' => [
                'code' => 'MISSING_API_KEY',
                'message' => 'DL_API_KEY is not set in .env (and run php artisan config:clear).',
            ],
        ], 500);
    }

    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'X-API-Key: ' . $apiKey,
            'Content-Type: application/json',
            'Idempotency-Key: ' . bin2hex(random_bytes(16)),
        ],
        CURLOPT_POSTFIELDS => '{"dl_number":"RJ1420190001234","dob":"15/01/1990"}',
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    return response($response ?: '{}', 200)->header('Content-Type', 'application/json');
});

// Public Google OAuth endpoints (only auth option)

 
Route::prefix('auth')->group(function () {
    Route::get('/google/status', [AuthController::class, 'googleStatus']);
    Route::get('/google/redirect', [AuthController::class, 'googleRedirect']);
    Route::get('/google/callback', [AuthController::class, 'googleCallback']);
    Route::post('/google/token', [AuthController::class, 'googleToken']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Public Vehicle Catalog (Types, Makes, Models) & Public Vehicle Images
Route::get('/vehicle-types', [VehicleCatalogController::class, 'types']);
Route::get('/vehicle-makes', [VehicleCatalogController::class, 'makes']);
Route::get('/vehicle-models', [VehicleCatalogController::class, 'models']);
Route::get('/vehicles/{id}/image', [VehicleController::class, 'image']);

// Public Ride Search & Driver Directory
Route::prefix('rides')->group(function () {
    Route::get('/search', [RideController::class, 'search']);
    Route::get('/recent-searches', [RideController::class, 'recentSearches']);
    Route::delete('/recent-searches/{id}', [RideController::class, 'deleteRecentSearch']);
    Route::post('/calculate-price', [RideController::class, 'calculatePrice']);
    Route::get('/{id}', [RideController::class, 'show']);
});

Route::prefix('drivers')->group(function () {
    Route::get('/', [DriverController::class, 'index']);
    Route::get('/{id}', [DriverController::class, 'show']);
});

Route::get('/diesel-delivery', [DieselDeliveryController::class, 'index']);

// Public Self-Drive Rental Listings & Razorpay Webhook
Route::prefix('rentals')->group(function () {
    Route::get('/vehicles', [RentalVehicleController::class, 'index']);
    Route::get('/vehicles/{id}', [RentalVehicleController::class, 'show']);
    Route::get('/vehicles/{id}/availability', [RentalVehicleController::class, 'availability']);
});
Route::post('/webhooks/razorpay', [RentalPaymentController::class, 'webhook']);

// Authenticated BlaBlaCar User Workflow (Default Passenger + Add Car + Publish Ride as Driver + Book Rides)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);

    Route::get('/vehicles', [VehicleController::class, 'index']);
    Route::get('/vehicles/{id}', [VehicleController::class, 'show']);
    Route::get('/vehicles/{id}/rc-document', [VehicleController::class, 'rcDocument']);
    Route::post('/vehicles', [VehicleController::class, 'store']);
    Route::put('/vehicles/{id}', [VehicleController::class, 'update']);
    Route::patch('/vehicles/{id}', [VehicleController::class, 'update']);
    Route::post('/vehicles/{id}', [VehicleController::class, 'update']);
    Route::delete('/vehicles/{id}', [VehicleController::class, 'destroy']);

    Route::get('/ride-drivers', [RideDriverController::class, 'index']);
    Route::post('/ride-drivers', [RideDriverController::class, 'store']);
    Route::put('/ride-drivers/{id}', [RideDriverController::class, 'update']);
    Route::post('/ride-drivers/{id}/activate', [RideDriverController::class, 'activate']);
    Route::delete('/ride-drivers/{id}', [RideDriverController::class, 'destroy']);

    Route::get('/driver/rides', [RideController::class, 'driverRides']);
    Route::get('/passenger/bookings', [BookingController::class, 'passengerBookings']);

    Route::post('/rides', [RideController::class, 'store']);
    Route::put('/rides/{id}', [RideController::class, 'update']);
    Route::patch('/rides/{id}/driver', [RideController::class, 'updateDriver']);
    Route::post('/rides/{id}/start', [RideController::class, 'startRide']);
    Route::post('/rides/{id}/stops/{stopId}/arrive', [RideController::class, 'arriveStop']);
    Route::post('/rides/{id}/stops/{stopId}/depart', [RideController::class, 'departStop']);
    Route::post('/rides/{id}/complete', [RideController::class, 'completeRide']);
    Route::post('/rides/{id}/location', [RideController::class, 'updateLocation'])->middleware('throttle:60,1');
    Route::post('/rides/{id}/book', [BookingController::class, 'bookOnRide'])->middleware('throttle:20,1');
    Route::post('/rides/{id}/cancel-request', [RideController::class, 'requestCancel']);
    Route::post('/rides/{id}/cancel', [RideController::class, 'destroy']);
    Route::delete('/rides/{id}', [RideController::class, 'destroy']);

    Route::post('/bookings', [BookingController::class, 'store']);
    Route::patch('/bookings/{id}/status', [BookingController::class, 'updateStatus']);
    Route::post('/bookings/{id}/driver-cancel-request', [BookingController::class, 'driverCancelRequest']);
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'destroy']);
    Route::delete('/bookings/{id}', [BookingController::class, 'destroy']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    Route::get('/bookings/{id}/messages', [MessageController::class, 'index']);
    Route::post('/bookings/{id}/messages', [MessageController::class, 'store']);

    Route::post('/diesel-delivery/orders', [DieselDeliveryController::class, 'storeOrder']);
    Route::post('/diesel-delivery/orders/{id}/cancel', [DieselDeliveryController::class, 'cancelOrder']);
    Route::get('/diesel-delivery/orders/{id}/tracking', [DieselDeliveryController::class, 'trackOrder']);

    Route::prefix('diesel-distributor')->group(function () {
        Route::get('/dashboard', [DieselDistributorController::class, 'dashboard']);
        Route::post('/register', [DieselDistributorController::class, 'register']);
        Route::put('/stock-price', [DieselDistributorController::class, 'updateStockAndPrice']);
        Route::post('/vehicles', [DieselDistributorController::class, 'storeVehicle']);
        Route::post('/drivers', [DieselDistributorController::class, 'storeDriver']);
        Route::post('/orders/{id}/decision', [DieselDistributorController::class, 'decideOrder']);
        Route::post('/orders/{id}/assign-driver', [DieselDistributorController::class, 'assignDriver']);
    });

    Route::prefix('diesel-driver')->group(function () {
        Route::get('/orders', [DieselDriverController::class, 'orders']);
        Route::patch('/orders/{id}/status', [DieselDriverController::class, 'updateStatus']);
        Route::post('/orders/{id}/gps', [DieselDriverController::class, 'updateGps']);
    });

    // Self-Drive Rental Customer, Owner & Payment Routes
    Route::prefix('rentals')->group(function () {
        Route::post('/bookings', [RentalBookingController::class, 'store']);
        Route::get('/my-bookings', [RentalBookingController::class, 'myBookings']);
        Route::get('/bookings/{id}', [RentalBookingController::class, 'show']);
        Route::post('/bookings/{id}/cancel', [RentalBookingController::class, 'cancel']);
        Route::post('/bookings/{id}/review', [RentalBookingController::class, 'storeReview']);

        Route::prefix('owner')->group(function () {
            Route::get('/dashboard', [RentalOwnerController::class, 'dashboard']);
            Route::post('/kyc', [RentalOwnerController::class, 'submitKyc']);
            Route::post('/vehicles', [RentalOwnerController::class, 'storeVehicle']);
            Route::put('/vehicles/{id}', [RentalOwnerController::class, 'updateVehicle']);
            Route::delete('/vehicles/{id}', [RentalOwnerController::class, 'deleteVehicle']);
            Route::post('/vehicles/{id}/blocks', [RentalOwnerController::class, 'addAvailabilityBlock']);
            Route::get('/bookings', [RentalOwnerController::class, 'bookings']);
            Route::post('/bookings/{id}/accept', [RentalOwnerController::class, 'acceptBooking']);
            Route::post('/bookings/{id}/reject', [RentalOwnerController::class, 'rejectBooking']);
            Route::post('/bookings/{id}/confirm-cash', [RentalOwnerController::class, 'confirmCash']);
            Route::post('/bookings/{id}/pickup-otp', [RentalOwnerController::class, 'generatePickupOtp']);
            Route::post('/bookings/{id}/pickup', [RentalOwnerController::class, 'pickup']);
            Route::post('/bookings/{id}/return-otp', [RentalOwnerController::class, 'generateReturnOtp']);
            Route::post('/bookings/{id}/return', [RentalOwnerController::class, 'returnVehicle']);
            Route::get('/earnings', [RentalOwnerController::class, 'earnings']);
            Route::post('/payouts', [RentalOwnerController::class, 'requestPayout']);
        });

        Route::prefix('payments')->group(function () {
            Route::post('/create-order', [RentalPaymentController::class, 'createOrder']);
            Route::post('/verify', [RentalPaymentController::class, 'verify']);
            Route::get('/{id}', [RentalPaymentController::class, 'show']);
            Route::post('/{id}/refund', [RentalPaymentController::class, 'refund']);
        });
    });
});

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'admin']);
    Route::post('/ride-cancellations/{id}/approve', [AdminRideCancellationController::class, 'approve']);
    Route::post('/ride-cancellations/{id}/reject', [AdminRideCancellationController::class, 'reject']);
    Route::post('/booking-cancellations/{id}/approve', [AdminBookingCancellationController::class, 'approve']);
    Route::post('/booking-cancellations/{id}/reject', [AdminBookingCancellationController::class, 'reject']);
    Route::post('/rides/{id}/cancel', [RideController::class, 'destroy']);
    Route::post('/vehicle-makes', [VehicleCatalogController::class, 'storeMake']);
    Route::post('/vehicle-models', [VehicleCatalogController::class, 'storeModel']);

    Route::get('/diesel', [AdminDieselController::class, 'index']);
    Route::put('/diesel/settings', [AdminDieselController::class, 'updateSettings']);
    Route::post('/diesel/distributors/{id}/verify', [AdminDieselController::class, 'verifyDistributor']);
    Route::post('/diesel/orders/{id}/assign-driver', [AdminDieselController::class, 'assignDriver']);
    Route::patch('/diesel/payments/{id}', [AdminDieselController::class, 'updatePaymentStatus']);

    Route::prefix('rentals')->group(function () {
        Route::get('/dashboard', [RentalAdminController::class, 'dashboard']);
        Route::get('/vehicles', [RentalAdminController::class, 'vehicles']);
        Route::post('/vehicles/{id}/approve', [RentalAdminController::class, 'approveVehicle']);
        Route::post('/vehicles/{id}/reject', [RentalAdminController::class, 'rejectVehicle']);
        Route::get('/owners', [RentalAdminController::class, 'owners']);
        Route::post('/owners/{id}/verify', [RentalAdminController::class, 'verifyOwner']);
        Route::get('/bookings', [RentalAdminController::class, 'bookings']);
        Route::get('/payments', [RentalAdminController::class, 'payments']);
        Route::get('/commissions', [RentalAdminController::class, 'commissions']);
        Route::get('/payouts', [RentalAdminController::class, 'payouts']);
        Route::post('/payouts/{id}/process', [RentalAdminController::class, 'processPayout']);
        Route::put('/settings', [RentalAdminController::class, 'updateSettings']);
    });
});
