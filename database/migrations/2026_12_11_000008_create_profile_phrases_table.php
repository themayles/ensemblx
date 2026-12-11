<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The super admin's own wording for the profile sentences, when changed from the defaults.
        Schema::create('profile_phrases', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->json('phrases');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_phrases');
    }
};
