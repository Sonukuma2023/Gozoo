<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('commission_percent', 5, 2)->default(10.00);
            $table->decimal('customer_platform_fee', 12, 2)->default(100.00);
            $table->decimal('default_security_deposit_bike', 12, 2)->default(1000.00);
            $table->decimal('default_security_deposit_car', 12, 2)->default(3000.00);
            $table->unsignedInteger('min_rental_hours')->default(4);
            $table->unsignedInteger('max_rental_days')->default(30);
            $table->unsignedInteger('booking_hold_minutes')->default(30);
            $table->unsignedInteger('pickup_buffer_minutes')->default(60);
            $table->decimal('default_late_fee_per_hour', 12, 2)->default(150.00);
            $table->text('cancellation_policy')->nullable();
            $table->text('refund_policy')->nullable();
            $table->boolean('allow_online_payment')->default(true);
            $table->boolean('allow_cash_on_pickup')->default(true);
            $table->json('required_compliance_documents')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_owners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('full_name', 150);
            $table->string('phone', 30);
            $table->string('address', 255);
            $table->string('city', 120);
            $table->string('state', 120);
            $table->string('kyc_status', 30)->default('pending'); // pending | verified | rejected
            $table->string('status', 30)->default('active'); // active | suspended
            $table->text('rejection_reason')->nullable();
            $table->string('bank_account_holder', 150)->nullable();
            $table->string('bank_name', 150)->nullable();
            $table->string('bank_account_number', 60)->nullable();
            $table->string('bank_ifsc', 30)->nullable();
            $table->string('upi_id', 120)->nullable();
            $table->boolean('bank_verified')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['kyc_status', 'status']);
            $table->index('city');
        });

        Schema::create('rental_kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('rental_owners')->cascadeOnDelete();
            $table->string('document_type', 60); // aadhaar | pan | driving_license | bank_proof
            $table->string('document_number', 100);
            $table->string('file_path', 500)->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('verification_status', 30)->default('pending'); // pending | verified | rejected
            $table->text('admin_note')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('rental_owners')->cascadeOnDelete();
            $table->string('vehicle_type', 20); // bike | car
            $table->string('brand', 100);
            $table->string('model', 100);
            $table->unsignedSmallInteger('year');
            $table->string('registration_number', 40)->unique();
            $table->string('fuel_type', 40);
            $table->string('transmission', 40);
            $table->string('color', 50);
            $table->unsignedTinyInteger('seats')->nullable();
            $table->boolean('ac')->default(true);
            $table->unsignedSmallInteger('engine_cc')->nullable();
            $table->string('mileage', 40)->nullable();
            $table->decimal('hourly_price', 12, 2)->nullable();
            $table->decimal('daily_price', 12, 2);
            $table->decimal('security_deposit', 12, 2)->default(2000.00);
            $table->unsignedInteger('minimum_rental_hours')->default(4);
            $table->unsignedInteger('minimum_rental_days')->default(1);
            $table->unsignedInteger('maximum_rental_days')->default(30);
            $table->decimal('late_fee_per_hour', 12, 2)->default(150.00);
            $table->string('city', 120);
            $table->string('pickup_address', 500);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('description')->nullable();
            $table->string('approval_status', 30)->default('pending'); // pending | approved | rejected | suspended
            $table->text('admin_note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('total_reviews')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vehicle_type', 'approval_status', 'is_active']);
            $table->index(['city', 'vehicle_type']);
        });

        Schema::create('rental_vehicle_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('rental_vehicles')->cascadeOnDelete();
            $table->string('image_path', 500);
            $table->boolean('is_primary')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('rental_vehicle_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('rental_vehicles')->cascadeOnDelete();
            $table->string('document_type', 60); // rc | insurance | self_drive_permit | puc | fitness
            $table->string('document_number', 120)->nullable();
            $table->string('file_path', 500)->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('verification_status', 30)->default('pending'); // pending | verified | rejected
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'document_type']);
        });

        Schema::create('rental_vehicle_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('rental_vehicles')->cascadeOnDelete();
            $table->string('feature_name', 80);
            $table->timestamps();
        });

        Schema::create('rental_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_number', 40)->unique();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('rental_owners')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('rental_vehicles')->cascadeOnDelete();
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->string('pickup_address_snapshot', 500);
            $table->string('rental_duration', 60);
            $table->unsignedInteger('rental_hours');
            $table->decimal('daily_price_snapshot', 12, 2);
            $table->decimal('hourly_price_snapshot', 12, 2)->nullable();
            $table->decimal('commission_percent_snapshot', 5, 2);
            $table->decimal('rental_amount', 12, 2);
            $table->decimal('platform_fee', 12, 2)->default(0);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('owner_earning_amount', 12, 2)->default(0);
            $table->decimal('security_deposit', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('late_fee_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2);
            $table->string('payment_method', 30)->default('online'); // online | cash_on_pickup
            $table->string('payment_status', 30)->default('pending'); // pending | cash_pending | paid | failed | refunded
            $table->string('booking_status', 40)->default('pending_owner');
            $table->boolean('agreement_accepted')->default(false);
            $table->string('customer_dl_number', 80)->nullable();
            $table->timestamp('owner_accepted_at')->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->string('pickup_otp_hash', 255)->nullable();
            $table->timestamp('pickup_otp_expires_at')->nullable();
            $table->unsignedTinyInteger('pickup_otp_attempts')->default(0);
            $table->string('return_otp_hash', 255)->nullable();
            $table->timestamp('return_otp_expires_at')->nullable();
            $table->unsignedTinyInteger('return_otp_attempts')->default(0);
            $table->dateTime('actual_pickup_at')->nullable();
            $table->dateTime('actual_return_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vehicle_id', 'booking_status', 'pickup_at', 'return_at'], 'rental_bookings_overlap_idx');
            $table->index(['customer_id', 'booking_status']);
            $table->index(['owner_id', 'booking_status']);
        });

        Schema::create('rental_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('rental_bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('gateway', 40)->default('razorpay'); // razorpay | cash
            $table->string('gateway_order_id', 120)->nullable()->index();
            $table->string('gateway_payment_id', 120)->nullable()->index();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('INR');
            $table->string('payment_method', 30); // online | cash_on_pickup
            $table->string('payment_status', 30)->default('pending'); // pending | paid | failed | refunded
            $table->json('gateway_response')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('rental_bookings')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('payment_status', 30)->default('held'); // pending | held | partially_refunded | refunded
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->decimal('deduction_amount', 12, 2)->default(0);
            $table->string('deduction_reason', 255)->nullable();
            $table->string('refund_reference', 120)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_availability_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('rental_vehicles')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('rental_bookings')->cascadeOnDelete();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->string('block_type', 40); // booking | maintenance | manual
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'start_at', 'end_at']);
        });

        Schema::create('rental_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('rental_bookings')->cascadeOnDelete();
            $table->string('inspection_type', 20); // pickup | return
            $table->unsignedInteger('odometer_reading');
            $table->string('fuel_level', 40);
            $table->text('damage_notes')->nullable();
            $table->decimal('damage_charge', 12, 2)->default(0);
            $table->foreignId('inspected_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('inspected_at');
            $table->timestamps();
        });

        Schema::create('rental_inspection_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained('rental_inspections')->cascadeOnDelete();
            $table->string('image_path', 500);
            $table->timestamps();
        });

        Schema::create('rental_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('rental_bookings')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->string('agreement_version', 20)->default('v1.0');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();
        });

        Schema::create('rental_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('rental_bookings')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('rental_owners')->cascadeOnDelete();
            $table->decimal('rental_amount', 12, 2);
            $table->decimal('commission_percent', 5, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->decimal('platform_fee', 12, 2);
            $table->decimal('owner_net_earning', 12, 2);
            $table->string('settlement_status', 30)->default('pending'); // pending | settled | cancelled
            $table->timestamps();
        });

        Schema::create('rental_owner_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('rental_owners')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status', 30)->default('requested'); // requested | approved | paid | rejected
            $table->string('payout_reference', 120)->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('rental_bookings')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('rental_vehicles')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_cancellations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('rental_bookings')->cascadeOnDelete();
            $table->foreignId('cancelled_by')->constrained('users')->cascadeOnDelete();
            $table->string('cancelled_by_role', 30);
            $table->string('reason', 255);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('rental_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('rental_bookings')->cascadeOnDelete();
            $table->string('event_type', 60);
            $table->string('title', 180);
            $table->text('message');
            $table->string('channel', 30)->default('database'); // database | email | sms | whatsapp
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });

        Schema::create('rental_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 40)->default('razorpay');
            $table->string('event_id', 150)->unique();
            $table->string('event_type', 80);
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_webhook_events');
        Schema::dropIfExists('rental_notifications');
        Schema::dropIfExists('rental_cancellations');
        Schema::dropIfExists('rental_reviews');
        Schema::dropIfExists('rental_owner_payouts');
        Schema::dropIfExists('rental_commissions');
        Schema::dropIfExists('rental_agreements');
        Schema::dropIfExists('rental_inspection_images');
        Schema::dropIfExists('rental_inspections');
        Schema::dropIfExists('rental_availability_blocks');
        Schema::dropIfExists('rental_deposits');
        Schema::dropIfExists('rental_payments');
        Schema::dropIfExists('rental_bookings');
        Schema::dropIfExists('rental_vehicle_features');
        Schema::dropIfExists('rental_vehicle_documents');
        Schema::dropIfExists('rental_vehicle_images');
        Schema::dropIfExists('rental_vehicles');
        Schema::dropIfExists('rental_kyc_documents');
        Schema::dropIfExists('rental_owners');
        Schema::dropIfExists('rental_settings');
    }
};
