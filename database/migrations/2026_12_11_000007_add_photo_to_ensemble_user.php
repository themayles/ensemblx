<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A profile photo, per ensemble like the rest of the profile.
     */
    public function up(): void
    {
        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('instrument_other');
        });
    }

    public function down(): void
    {
        Schema::table('ensemble_user', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
    }
};
