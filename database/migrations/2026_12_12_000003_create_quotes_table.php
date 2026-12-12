<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Funny things people in an ensemble said: who said it, what, and where.
     */
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ensemble_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            // A member who said it. Their name is also kept, so the quote survives them leaving.
            $table->foreignId('said_by_membership_id')->nullable()->constrained('ensemble_user')->nullOnDelete();
            $table->string('said_by_name');
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->date('said_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ensemble_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
