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
        Schema::table('invitations', function (Blueprint $table) {
            $table->date('access_until')->nullable()->after('seclevel');
        });

        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->date('access_until')->nullable()->after('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->dropColumn('access_until');
        });

        Schema::table('invitations', function (Blueprint $table) {
            $table->dropColumn('access_until');
        });
    }
};
