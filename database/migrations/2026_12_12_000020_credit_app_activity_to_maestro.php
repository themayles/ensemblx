<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Log entries the app wrote by itself were credited to whoever was signed in.
     * Clear their causer so they show as Maestro.
     */
    public function up(): void
    {
        DB::table('activity_log')
            ->where(function ($query) {
                $query->where('description', 'Started the All Members group')
                    ->orWhere(fn ($q) => $q->where('log_name', 'groups')->whereIn('description', ['Joined automatically', 'Left automatically']));
            })
            ->update(['causer_id' => null, 'causer_type' => null]);
    }

    public function down(): void
    {
        // Who was signed in at the time is not kept, so this can't be undone.
    }
};
