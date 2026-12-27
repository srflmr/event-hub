<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->enum('audience', ['public', 'campus', 'staff', 'students'])->change();
            $table->enum('waitlist_status', ['off', 'open', 'closed'])->default('off')->after('review_period_days');
            $table->timestamp('approved_at')->nullable()->after('attendance_code');
            $table->timestamp('late_attendance_reminder_sent_at')->nullable()->after('cancelled_at');
        });

        // Existing events were published as soon as they were created.
        DB::table('events')->update(['approved_at' => DB::raw('created_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['waitlist_status', 'approved_at', 'late_attendance_reminder_sent_at']);
            $table->enum('audience', ['public', 'campus', 'students'])->change();
        });
    }
};
