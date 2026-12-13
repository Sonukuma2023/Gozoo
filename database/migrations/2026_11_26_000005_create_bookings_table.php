<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('passenger_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('passenger_name', 120);
            $table->string('passenger_email', 255);
            $table->string('passenger_phone', 30)->nullable();
            $table->unsignedTinyInteger('seats_requested')->default(1);
            $table->decimal('total_price', 10, 2);
            $table->string('pickup_note', 500)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
