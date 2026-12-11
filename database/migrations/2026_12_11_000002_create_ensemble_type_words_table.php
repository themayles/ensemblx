<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The word the app uses for each type of ensemble, when the super admin has changed it.
        Schema::create('ensemble_type_words', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique();
            $table->string('word', 30);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ensemble_type_words');
    }
};
