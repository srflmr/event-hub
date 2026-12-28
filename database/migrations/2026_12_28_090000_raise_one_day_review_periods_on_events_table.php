<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A review period now has at least 2 days, so late attendance can be decided before it ends.
     */
    public function up(): void
    {
        DB::table('events')->where('review_period_days', 1)->update(['review_period_days' => 2]);
    }

    /**
     * The changed events cannot be told apart from those that always had 2 days.
     */
    public function down(): void
    {
        //
    }
};
