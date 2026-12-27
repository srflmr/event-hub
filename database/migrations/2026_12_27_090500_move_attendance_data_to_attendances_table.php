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
        // Until now the attendance code was the only way to record a registered participant.
        DB::table('attendances')->insertUsing(
            ['event_id', 'user_id', 'source', 'attended_at', 'created_at', 'updated_at'],
            DB::table('registrations')
                ->select('event_id', 'user_id', DB::raw("'code'"), 'attended_at', 'attended_at', 'attended_at')
                ->whereNotNull('attended_at')
                ->orderBy('attended_at')
                ->orderBy('id'),
        );

        DB::table('attendances')->insertUsing(
            ['event_id', 'name', 'source', 'attended_at', 'created_at', 'updated_at'],
            DB::table('walk_in_attendees')
                ->select('event_id', 'name', DB::raw("'manual'"), 'created_at', 'created_at', 'updated_at')
                ->orderBy('id'),
        );

        Schema::table('registrations', function (Blueprint $table) {
            $table->dropColumn('attended_at');
        });

        Schema::drop('walk_in_attendees');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('walk_in_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->timestamp('attended_at')->nullable()->after('status');
        });

        DB::table('walk_in_attendees')->insertUsing(
            ['event_id', 'name', 'created_at', 'updated_at'],
            DB::table('attendances')
                ->select('event_id', 'name', 'created_at', 'updated_at')
                ->whereNull('user_id')
                ->orderBy('id'),
        );

        DB::table('registrations')
            ->join('attendances', fn (JoinClause $join) => $join
                ->on('attendances.event_id', '=', 'registrations.event_id')
                ->on('attendances.user_id', '=', 'registrations.user_id'))
            ->update(['registrations.attended_at' => DB::raw('attendances.attended_at')]);

        DB::table('attendances')->delete();
    }
};
