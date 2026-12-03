<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description');
            $table->enum('category', ['seminar', 'workshop', 'competition', 'other']);
            $table->string('poster')->nullable();
            $table->enum('format', ['offline', 'online', 'hybrid']);
            $table->string('location')->nullable();
            $table->string('online_url')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('registration_closes_at');
            $table->unsignedInteger('quota');
            $table->string('contact_name');
            $table->string('contact_phone', 20);
            $table->text('requirements')->nullable();
            $table->enum('audience', ['public', 'campus', 'students']);
            $table->foreignId('target_faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            $table->foreignId('target_study_program_id')->nullable()->constrained('study_programs')->nullOnDelete();
            $table->unsignedSmallInteger('target_batch_year')->nullable();
            $table->unsignedTinyInteger('review_period_days')->default(7);
            $table->string('attendance_code', 20)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
