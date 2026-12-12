<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ensembles', function (Blueprint $table) {
            $table->foreignId('musical_director_membership_id')->nullable()->after('contact_membership_id')
                ->constrained('ensemble_user')->nullOnDelete();
            $table->string('musical_director_name')->nullable()->after('musical_director_membership_id');
        });
    }

    public function down(): void
    {
        Schema::table('ensembles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('musical_director_membership_id');
            $table->dropColumn('musical_director_name');
        });
    }
};
