<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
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
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('attendance_id')->nullable()->after('id');
            $table->boolean('is_anonymous')->default(false)->after('comment');
        });

        // The review form promised anonymity until now, so existing reviews stay anonymous.
        DB::table('reviews')
            ->join('registrations', 'registrations.id', '=', 'reviews.registration_id')
            ->join('attendances', fn (JoinClause $join) => $join
                ->on('attendances.event_id', '=', 'registrations.event_id')
                ->on('attendances.user_id', '=', 'registrations.user_id'))
            ->update([
                'reviews.attendance_id' => DB::raw('attendances.id'),
                'reviews.is_anonymous' => true,
            ]);

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('attendance_id')->nullable(false)->change();
            $table->unique('attendance_id');
            $table->foreign('attendance_id')->references('id')->on('attendances')->cascadeOnDelete();
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropForeign(['registration_id']);
            $table->dropUnique(['registration_id']);
            $table->dropColumn('registration_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('registration_id')->nullable()->after('id');
        });

        DB::table('reviews')
            ->join('attendances', 'attendances.id', '=', 'reviews.attendance_id')
            ->join('registrations', fn (JoinClause $join) => $join
                ->on('registrations.event_id', '=', 'attendances.event_id')
                ->on('registrations.user_id', '=', 'attendances.user_id'))
            ->update(['reviews.registration_id' => DB::raw('registrations.id')]);

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('registration_id')->nullable(false)->change();
            $table->unique('registration_id');
            $table->foreign('registration_id')->references('id')->on('registrations')->cascadeOnDelete();
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropForeign(['attendance_id']);
            $table->dropUnique(['attendance_id']);
            $table->dropColumn(['attendance_id', 'is_anonymous']);
        });
    }
};
