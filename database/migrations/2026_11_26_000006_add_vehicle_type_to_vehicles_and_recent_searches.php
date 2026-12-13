<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('vehicle_type', 30)->default('car')->index()->after('user_id');
        });

        Schema::table('recent_searches', function (Blueprint $table) {
            $table->string('vehicle_type', 30)->nullable()->after('passengers');
        });
    }

    public function down(): void
    {
        Schema::table('recent_searches', function (Blueprint $table) {
            $table->dropColumn('vehicle_type');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn('vehicle_type');
        });
    }
};
