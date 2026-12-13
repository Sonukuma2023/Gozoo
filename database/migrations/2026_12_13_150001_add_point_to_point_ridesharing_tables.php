<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->string('pricing_mode', 20)->default('per_seat')->after('price_per_seat');
            $table->decimal('price_per_km', 10, 2)->nullable()->after('pricing_mode');
            $table->unsignedTinyInteger('total_seats')->nullable()->after('available_seats');
            $table->text('instructions')->nullable()->after('dropoff_point');
            $table->timestamp('actual_start_time')->nullable()->after('arrival_time');
            $table->timestamp('actual_end_time')->nullable()->after('actual_start_time');
            $table->unsignedSmallInteger('current_stop_sequence')->default(0)->after('status');
            $table->unsignedInteger('geofence_radius_meters')->default(300)->after('current_stop_sequence');
        });

        Schema::create('ride_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('address', 255)->nullable();
            $table->string('place_id', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('stop_sequence');
            $table->decimal('distance_from_prev_km', 8, 2)->default(0);
            $table->decimal('cumulative_distance_km', 8, 2)->default(0);
            $table->unsignedInteger('duration_from_prev_minutes')->default(0);
            $table->string('estimated_arrival_time', 10)->nullable();
            $table->timestamp('estimated_arrival_at')->nullable();
            $table->timestamp('actual_arrival_time')->nullable();
            $table->timestamp('actual_departure_time')->nullable();
            $table->string('status', 20)->default('upcoming'); // upcoming | arrived | departed | skipped
            $table->timestamps();

            $table->unique(['ride_id', 'stop_sequence']);
            $table->index(['ride_id', 'status']);
        });

        Schema::create('ride_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->cascadeOnDelete();
            $table->foreignId('from_stop_id')->constrained('ride_stops')->cascadeOnDelete();
            $table->foreignId('to_stop_id')->constrained('ride_stops')->cascadeOnDelete();
            $table->decimal('distance', 8, 2)->default(0);
            $table->unsignedTinyInteger('total_seats');
            $table->unsignedTinyInteger('available_seats');
            $table->timestamps();

            $table->unique(['ride_id', 'from_stop_id', 'to_stop_id']);
            $table->index(['ride_id', 'available_seats']);
        });

        Schema::create('ride_location_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['ride_id', 'recorded_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('pickup_stop_id')->nullable()->after('ride_id')->constrained('ride_stops')->nullOnDelete();
            $table->foreignId('drop_stop_id')->nullable()->after('pickup_stop_id')->constrained('ride_stops')->nullOnDelete();
            $table->string('pickup_stop_name', 150)->nullable()->after('drop_stop_id');
            $table->string('drop_stop_name', 150)->nullable()->after('pickup_stop_name');
            $table->decimal('segment_distance', 8, 2)->nullable()->after('drop_stop_name');
            $table->decimal('price_per_km', 10, 2)->nullable()->after('segment_distance');
            $table->string('payment_status', 30)->default('pending')->after('total_price');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['pickup_stop_id']);
            $table->dropForeign(['drop_stop_id']);
            $table->dropColumn([
                'pickup_stop_id',
                'drop_stop_id',
                'pickup_stop_name',
                'drop_stop_name',
                'segment_distance',
                'price_per_km',
                'payment_status',
            ]);
        });

        Schema::dropIfExists('ride_location_logs');
        Schema::dropIfExists('ride_segments');
        Schema::dropIfExists('ride_stops');

        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn([
                'pricing_mode',
                'price_per_km',
                'total_seats',
                'instructions',
                'actual_start_time',
                'actual_end_time',
                'current_stop_sequence',
                'geofence_radius_meters',
            ]);
        });
    }
};
