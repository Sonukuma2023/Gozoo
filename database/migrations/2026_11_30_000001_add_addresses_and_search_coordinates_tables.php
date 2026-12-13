<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->string('origin_address', 255)->nullable()->after('destination_city');
            $table->string('destination_address', 255)->nullable()->after('origin_address');
        });

        Schema::table('recent_searches', function (Blueprint $table) {
            $table->string('origin_address', 255)->nullable()->after('destination_city');
            $table->string('destination_address', 255)->nullable()->after('origin_address');
            $table->string('origin_place_id', 255)->nullable()->after('destination_address');
            $table->string('destination_place_id', 255)->nullable()->after('origin_place_id');
            $table->decimal('origin_lat', 10, 7)->nullable()->after('destination_place_id');
            $table->decimal('origin_lng', 10, 7)->nullable()->after('origin_lat');
            $table->decimal('destination_lat', 10, 7)->nullable()->after('origin_lng');
            $table->decimal('destination_lng', 10, 7)->nullable()->after('destination_lat');
        });
    }

    public function down(): void
    {
        Schema::table('recent_searches', function (Blueprint $table) {
            $table->dropColumn([
                'origin_address',
                'destination_address',
                'origin_place_id',
                'destination_place_id',
                'origin_lat',
                'origin_lng',
                'destination_lat',
                'destination_lng',
            ]);
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn(['origin_address', 'destination_address']);
        });
    }
};
