<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A birthday is only a day and a month, never a year. It belongs to the
     * person, so it is the same in every ensemble they are in.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('birthday_day')->nullable();
            $table->unsignedTinyInteger('birthday_month')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['birthday_day', 'birthday_month']);
        });
    }
};
