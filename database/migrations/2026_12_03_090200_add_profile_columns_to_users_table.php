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
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'organizer', 'participant'])->after('password');
            $table->enum('participant_type', ['student', 'staff', 'public'])->nullable()->after('role');
            $table->string('nim', 20)->nullable()->unique()->after('participant_type');
            $table->foreignId('study_program_id')->nullable()->after('nim')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('batch_year')->nullable()->after('study_program_id');
            $table->string('unit')->nullable()->after('batch_year');
            $table->string('institution')->nullable()->after('unit');
            $table->timestamp('deactivated_at')->nullable()->after('institution');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['study_program_id']);
            $table->dropUnique(['nim']);
            $table->dropColumn([
                'role',
                'participant_type',
                'nim',
                'study_program_id',
                'batch_year',
                'unit',
                'institution',
                'deactivated_at',
            ]);
        });
    }
};
