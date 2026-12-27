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
        Schema::create('late_attendance_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('proof_path');
            $table->enum('status', ['pending', 'approved', 'rejected', 'expired']);
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        DB::table('late_attendance_submissions')->insertUsing(
            ['registration_id', 'proof_path', 'status', 'decision_note', 'decided_at', 'created_at', 'updated_at'],
            DB::table('attendance_requests')
                ->select('registration_id', 'proof_path', 'status', 'review_note', 'reviewed_at', 'created_at', 'updated_at')
                ->orderBy('id'),
        );

        Schema::drop('attendance_requests');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('attendance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('proof_path');
            $table->enum('status', ['pending', 'approved', 'rejected']);
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // The old table has no status for expired submissions.
        DB::table('attendance_requests')->insertUsing(
            ['registration_id', 'proof_path', 'status', 'review_note', 'reviewed_at', 'created_at', 'updated_at'],
            DB::table('late_attendance_submissions')
                ->select('registration_id', 'proof_path', 'status', 'decision_note', 'decided_at', 'created_at', 'updated_at')
                ->where('status', '<>', 'expired')
                ->orderBy('id'),
        );

        Schema::drop('late_attendance_submissions');
    }
};
