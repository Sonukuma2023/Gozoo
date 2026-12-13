<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diesel_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('standard_price_per_liter', 10, 2)->default(92.50);
            $table->decimal('bulk_price_per_liter', 10, 2)->default(89.00);
            $table->decimal('delivery_charge_standard', 10, 2)->default(150.00);
            $table->decimal('delivery_charge_bulk', 10, 2)->default(500.00);
            $table->decimal('tax_percent', 5, 2)->default(5.00);
            $table->decimal('commission_percent', 5, 2)->default(2.50);
            $table->boolean('allow_upi')->default(true);
            $table->boolean('allow_online')->default(true);
            $table->boolean('allow_cash')->default(true);
            $table->timestamps();
        });

        Schema::create('diesel_products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 60)->unique();
            $table->string('service_type', 30); // delivery | bulk
            $table->decimal('min_quantity_liters', 10, 2)->default(10);
            $table->decimal('price_per_liter', 10, 2);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('diesel_distributors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('company_name', 180);
            $table->string('owner_name', 150);
            $table->string('distributor_name', 150);
            $table->string('mobile_number', 30);
            $table->string('email', 180);
            $table->string('gst_number', 40);
            $table->string('petroleum_licence_number', 100);
            $table->string('petroleum_licence_details', 500)->nullable();
            $table->string('business_address', 255);
            $table->string('service_areas', 500);
            $table->text('authorized_supply_details')->nullable();
            $table->unsignedInteger('tank_capacity_liters')->default(5000);
            $table->decimal('available_stock_liters', 12, 2)->default(5000);
            $table->decimal('per_liter_price', 10, 2)->default(92.50);
            $table->decimal('bulk_per_liter_price', 10, 2)->default(89.00);
            $table->string('delivery_vehicles_summary', 255)->nullable();
            $table->string('bank_account_holder', 150)->nullable();
            $table->string('bank_name', 150)->nullable();
            $table->string('bank_account_number', 60)->nullable();
            $table->string('bank_ifsc', 30)->nullable();
            $table->string('upi_id', 120)->nullable();
            $table->string('driving_license', 80)->nullable();
            $table->string('location', 255);
            $table->decimal('location_lat', 10, 7)->nullable();
            $table->decimal('location_lng', 10, 7)->nullable();
            $table->string('verification_status', 30)->default('pending'); // pending | approved | rejected
            $table->text('admin_verification_note')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('diesel_distributor_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distributor_id')->constrained('diesel_distributors')->cascadeOnDelete();
            $table->string('document_type', 80); // petroleum_licence | gst_certificate | explosive_licence | weights_measures
            $table->string('document_number', 120)->nullable();
            $table->string('document_url', 500)->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('verification_status', 30)->default('pending'); // pending | verified | rejected
            $table->text('admin_note')->nullable();
            $table->timestamps();
        });

        Schema::create('diesel_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distributor_id')->constrained('diesel_distributors')->cascadeOnDelete();
            $table->string('registration_number', 50);
            $table->string('vehicle_type', 80); // Bowser / Tanker Truck / Mini Tanker
            $table->unsignedInteger('tanker_capacity_liters');
            $table->string('pesc_approval_number', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('diesel_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distributor_id')->constrained('diesel_distributors')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('diesel_vehicles')->nullOnDelete();
            $table->string('name', 150);
            $table->string('mobile_number', 30);
            $table->string('email', 180)->nullable();
            $table->string('license_number', 80);
            $table->string('profile_photo_url', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('diesel_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('distributor_id')->nullable()->constrained('diesel_distributors')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('diesel_products')->nullOnDelete();
            $table->foreignId('assigned_driver_id')->nullable()->constrained('diesel_drivers')->nullOnDelete();
            $table->foreignId('assigned_vehicle_id')->nullable()->constrained('diesel_vehicles')->nullOnDelete();
            $table->string('service_type', 30)->default('delivery'); // delivery | bulk
            $table->string('customer_name', 150);
            $table->string('mobile_number', 30);
            $table->string('diesel_type', 80)->default('Standard Diesel (HSD)');
            $table->string('fuel_type', 20)->default('diesel');
            $table->decimal('quantity_liters', 12, 2);
            $table->decimal('price_per_liter', 10, 2);
            $table->decimal('subtotal_amount', 12, 2);
            $table->decimal('delivery_charge', 10, 2)->default(0);
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->decimal('commission_amount', 10, 2)->default(0);
            $table->decimal('total_amount', 12, 2);
            $table->string('delivery_address', 500);
            $table->decimal('delivery_lat', 10, 7)->nullable();
            $table->decimal('delivery_lng', 10, 7)->nullable();
            $table->date('delivery_date');
            $table->string('delivery_time', 20);
            $table->string('vehicle_machinery_details', 255)->nullable();
            $table->string('payment_method', 30)->default('upi'); // upi | online | cash
            $table->string('status', 40)->default('order_placed');
            $table->string('cancellation_reason', 255)->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->unsignedInteger('eta_minutes')->nullable();
            $table->decimal('current_driver_lat', 10, 7)->nullable();
            $table->decimal('current_driver_lng', 10, 7)->nullable();
            $table->timestamp('gps_updated_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('driver_assigned_at')->nullable();
            $table->timestamp('out_for_delivery_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('diesel_order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('diesel_orders')->cascadeOnDelete();
            $table->string('status', 40);
            $table->string('note', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('diesel_gps_trackings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('diesel_orders')->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('diesel_drivers')->nullOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('speed_kmh', 6, 2)->nullable();
            $table->decimal('heading', 6, 2)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();
        });

        Schema::create('diesel_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('diesel_orders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('payment_method', 30); // upi | online | cash
            $table->decimal('amount', 12, 2);
            $table->string('transaction_ref', 120)->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('status', 30)->default('pending'); // pending | paid | failed | refunded
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diesel_payments');
        Schema::dropIfExists('diesel_gps_trackings');
        Schema::dropIfExists('diesel_order_status_histories');
        Schema::dropIfExists('diesel_orders');
        Schema::dropIfExists('diesel_drivers');
        Schema::dropIfExists('diesel_vehicles');
        Schema::dropIfExists('diesel_distributor_documents');
        Schema::dropIfExists('diesel_distributors');
        Schema::dropIfExists('diesel_products');
        Schema::dropIfExists('diesel_settings');
    }
};
