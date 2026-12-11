<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Events, and who each one is for: whole groups and single people.
     * Dates and times are the ensemble's local time, as typed.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ensemble_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->string('type');
            $table->string('title');
            $table->date('date');
            $table->time('arrive_time')->nullable();
            $table->time('start_time');
            $table->time('finish_time')->nullable();
            $table->string('place');
            $table->string('uniform')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['ensemble_id', 'date']);
        });

        // A group on an event means everyone in that group now, including
        // people who join the group later.
        Schema::create('event_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'group_id']);
        });

        // People added to an event one by one, through their membership.
        Schema::create('event_membership', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('ensemble_user')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'membership_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_membership');
        Schema::dropIfExists('event_group');
        Schema::dropIfExists('events');
    }
};
