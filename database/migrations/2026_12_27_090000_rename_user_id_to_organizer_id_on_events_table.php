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
        // MySQL keeps the index of a dropped foreign key, so it is dropped as well.
        Schema::table('events', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIndex('events_user_id_foreign');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->renameColumn('user_id', 'organizer_id');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreign('organizer_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // MySQL keeps the index of a dropped foreign key, so it is dropped as well.
        Schema::table('events', function (Blueprint $table) {
            $table->dropForeign(['organizer_id']);
            $table->dropIndex('events_organizer_id_foreign');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->renameColumn('organizer_id', 'user_id');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
