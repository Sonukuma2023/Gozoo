<?php

use Database\Seeders\VehicleCatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_makes', function (Blueprint $table) {
            $table->id();
            $table->string('vehicle_type', 30);
            $table->string('name', 80);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['vehicle_type', 'name']);
            $table->index(['vehicle_type', 'status']);
        });

        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_make_id')->constrained('vehicle_makes')->cascadeOnDelete();
            $table->string('vehicle_type', 30);
            $table->string('name', 80);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['vehicle_make_id', 'vehicle_type', 'name']);
            $table->index(['vehicle_type', 'vehicle_make_id', 'status']);
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->foreignId('vehicle_make_id')
                ->nullable()
                ->after('vehicle_type')
                ->constrained('vehicle_makes')
                ->nullOnDelete();
            $table->foreignId('vehicle_model_id')
                ->nullable()
                ->after('vehicle_make_id')
                ->constrained('vehicle_models')
                ->nullOnDelete();
            $table->string('custom_make', 80)->nullable()->after('make');
            $table->string('custom_model', 80)->nullable()->after('model');
            $table->string('fuel_type', 30)->nullable()->after('color');
            $table->unsignedTinyInteger('total_seats')->nullable()->after('seats');
            $table->unsignedTinyInteger('available_passenger_seats')->nullable()->after('total_seats');
            $table->string('bike_type', 30)->nullable()->after('available_passenger_seats');
            $table->unsignedSmallInteger('engine_capacity')->nullable()->after('bike_type');
            $table->string('body_type', 40)->nullable()->after('engine_capacity');
            $table->unsignedTinyInteger('number_of_wheels')->nullable()->after('body_type');
            $table->unsignedTinyInteger('axle_count')->nullable()->after('number_of_wheels');
            $table->unsignedInteger('gross_vehicle_weight')->nullable()->after('axle_count');
            $table->unsignedInteger('load_capacity')->nullable()->after('gross_vehicle_weight');
            $table->string('rc_document', 255)->nullable()->after('load_capacity');
            $table->string('vehicle_image', 255)->nullable()->after('rc_document');
            $table->json('additional_details')->nullable()->after('vehicle_image');
        });

        (new VehicleCatalogSeeder())->run();
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_model_id');
            $table->dropConstrainedForeignId('vehicle_make_id');
            $table->dropColumn([
                'custom_make',
                'custom_model',
                'fuel_type',
                'total_seats',
                'available_passenger_seats',
                'bike_type',
                'engine_capacity',
                'body_type',
                'number_of_wheels',
                'axle_count',
                'gross_vehicle_weight',
                'load_capacity',
                'rc_document',
                'vehicle_image',
                'additional_details',
            ]);
        });

        Schema::dropIfExists('vehicle_models');
        Schema::dropIfExists('vehicle_makes');
    }
};
