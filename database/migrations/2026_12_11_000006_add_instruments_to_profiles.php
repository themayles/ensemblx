<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The instruments someone plays in an ensemble, and the main one.
     */
    public function up(): void
    {
        Schema::create('membership_instrument', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_id')->constrained('ensemble_user')->cascadeOnDelete();
            $table->string('instrument', 50);
            $table->timestamps();

            $table->unique(['membership_id', 'instrument']);
        });

        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->string('primary_instrument', 50)->nullable()->after('fun_fact');
            $table->string('instrument_other', 50)->nullable()->after('primary_instrument');
        });
    }

    public function down(): void
    {
        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->dropColumn(['primary_instrument', 'instrument_other']);
        });

        Schema::dropIfExists('membership_instrument');
    }
};
