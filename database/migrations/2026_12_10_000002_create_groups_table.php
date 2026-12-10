<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ensemble_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->unique(['ensemble_id', 'name']);
        });

        // People are put in a group through their membership of the ensemble,
        // so leaving the ensemble takes them out of its groups too.
        Schema::create('group_membership', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('ensemble_user')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['group_id', 'membership_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_membership');
        Schema::dropIfExists('groups');
    }
};
