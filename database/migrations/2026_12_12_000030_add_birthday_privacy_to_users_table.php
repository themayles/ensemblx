<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * People can keep their birthday, their star sign, or both to themselves.
     * Like the birthday, this belongs to the person, so it covers every ensemble.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('hide_birthday')->default(false);
            $table->boolean('hide_star_sign')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['hide_birthday', 'hide_star_sign']);
        });
    }
};
