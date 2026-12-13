<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('phone', 30)->nullable();
            $table->string('license_number', 60)->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->foreignId('ride_driver_id')
                ->nullable()
                ->after('driver_id')
                ->constrained('ride_drivers')
                ->nullOnDelete();
            $table->string('driving_driver_name', 120)->nullable()->after('ride_driver_id');
            $table->string('driving_driver_phone', 30)->nullable()->after('driving_driver_name');
            $table->string('driving_driver_license', 60)->nullable()->after('driving_driver_phone');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('cancelled_by', 20)->nullable()->after('status');
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ride_id')->nullable()->constrained('rides')->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('type', 50)->index();
            $table->string('title', 160);
            $table->string('message', 500);
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['cancelled_by', 'cancelled_at']);
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ride_driver_id');
            $table->dropColumn([
                'driving_driver_name',
                'driving_driver_phone',
                'driving_driver_license',
            ]);
        });

        Schema::dropIfExists('ride_drivers');
    }
};
