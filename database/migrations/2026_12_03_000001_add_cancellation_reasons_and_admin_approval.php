<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->string('cancellation_status', 30)->nullable()->index()->after('status');
            $table->string('cancellation_reason', 120)->nullable()->after('cancellation_status');
            $table->string('cancellation_note', 500)->nullable()->after('cancellation_reason');
            $table->timestamp('cancellation_requested_at')->nullable()->after('cancellation_note');
            $table->timestamp('cancellation_reviewed_at')->nullable()->after('cancellation_requested_at');
            $table->foreignId('cancellation_reviewed_by')
                ->nullable()
                ->after('cancellation_reviewed_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->string('admin_cancellation_note', 500)->nullable()->after('cancellation_reviewed_by');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('cancellation_reason', 120)->nullable()->after('cancelled_by');
            $table->string('cancellation_note', 500)->nullable()->after('cancellation_reason');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['cancellation_reason', 'cancellation_note']);
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancellation_reviewed_by');
            $table->dropColumn([
                'cancellation_status',
                'cancellation_reason',
                'cancellation_note',
                'cancellation_requested_at',
                'cancellation_reviewed_at',
                'admin_cancellation_note',
            ]);
        });
    }
};
