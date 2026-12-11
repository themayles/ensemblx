<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An optional last day for a guest, on the invitation and on their place in the ensemble.
     */
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->date('access_until')->nullable()->after('role');
        });

        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->date('access_until')->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropColumn('access_until');
        });

        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->dropColumn('access_until');
        });
    }
};
