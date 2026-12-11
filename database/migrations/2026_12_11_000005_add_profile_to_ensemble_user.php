<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A profile per ensemble: what the other members of that ensemble can see.
     */
    public function up(): void
    {
        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('access_until');
            $table->string('town', 100)->nullable()->after('phone');
            $table->string('fun_fact', 280)->nullable()->after('town');
        });
    }

    public function down(): void
    {
        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->dropColumn(['phone', 'town', 'fun_fact']);
        });
    }
};
