<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('destination_city', 120)->nullable()->index()->after('bio');
            $table->text('pickup_point')->nullable()->after('destination_city');
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->text('pickup_point')->nullable()->change();
            $table->json('pickup_points')->nullable()->after('pickup_point');
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn('pickup_points');
            $table->string('pickup_point', 255)->nullable()->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['destination_city']);
            $table->dropColumn(['destination_city', 'pickup_point']);
        });
    }
};
