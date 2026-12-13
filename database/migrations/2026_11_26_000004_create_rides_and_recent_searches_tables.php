<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->string('origin_city', 120)->index();
            $table->string('destination_city', 120)->index();
            $table->string('pickup_point', 255)->nullable();
            $table->string('dropoff_point', 255)->nullable();
            $table->date('journey_date')->index();
            $table->string('departure_time', 10);
            $table->string('arrival_time', 10)->nullable();
            $table->string('duration_label', 40)->nullable();
            $table->unsignedTinyInteger('available_seats');
            $table->decimal('price_per_seat', 8, 2);
            $table->string('status', 20)->default('scheduled')->index();
            $table->timestamps();
        });

        Schema::create('recent_searches', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_id', 64)->index();
            $table->string('origin_city', 120);
            $table->string('destination_city', 120);
            $table->date('journey_date')->nullable();
            $table->unsignedTinyInteger('passengers')->default(1);
            $table->unsignedInteger('results_count')->default(0);
            $table->timestamp('searched_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recent_searches');
        Schema::dropIfExists('rides');
    }
};
