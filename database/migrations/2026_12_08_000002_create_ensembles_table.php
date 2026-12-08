<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ensembles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->string('type_other')->nullable();
            $table->string('town');
            $table->string('state', 3)->default('VIC');
            $table->timestamps();
        });

        Schema::create('ensemble_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ensemble_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->timestamps();

            $table->unique(['ensemble_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ensemble_user');
        Schema::dropIfExists('ensembles');
    }
};
