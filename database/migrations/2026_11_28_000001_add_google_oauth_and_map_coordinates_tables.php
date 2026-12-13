<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id', 64)->nullable()->unique()->after('id');
            $table->string('password')->nullable()->change();
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->string('origin_place_id', 255)->nullable()->after('destination_city');
            $table->string('destination_place_id', 255)->nullable()->after('origin_place_id');
            $table->decimal('origin_lat', 10, 7)->nullable()->after('destination_place_id');
            $table->decimal('origin_lng', 10, 7)->nullable()->after('origin_lat');
            $table->decimal('destination_lat', 10, 7)->nullable()->after('origin_lng');
            $table->decimal('destination_lng', 10, 7)->nullable()->after('destination_lat');
            $table->decimal('distance_km', 8, 2)->nullable()->after('duration_label');
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn([
                'origin_place_id',
                'destination_place_id',
                'origin_lat',
                'origin_lng',
                'destination_lat',
                'destination_lng',
                'distance_km',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn('google_id');
            $table->string('password')->nullable(false)->change();
        });
    }
};
