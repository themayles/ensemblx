<?php

use App\Models\Ensemble;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ensembles', function (Blueprint $table) {
            $table->string('short_name', 8)->nullable()->after('name');
            $table->foreignId('contact_membership_id')->nullable()->after('state')
                ->constrained('ensemble_user')->nullOnDelete();
            $table->string('email')->nullable()->after('contact_membership_id');
            $table->string('timezone')->default('Australia/Melbourne')->after('email');
            $table->text('rehearsal_address')->nullable()->after('timezone');
            $table->string('logo_path')->nullable()->after('rehearsal_address');
        });

        // Give every ensemble that already exists a short name from its initials.
        DB::table('ensembles')->orderBy('id')->get(['id', 'name'])->each(function ($ensemble) {
            DB::table('ensembles')
                ->where('id', $ensemble->id)
                ->update(['short_name' => Ensemble::shortNameFor($ensemble->name)]);
        });
    }

    public function down(): void
    {
        Schema::table('ensembles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_membership_id');
            $table->dropColumn(['short_name', 'email', 'timezone', 'rehearsal_address', 'logo_path']);
        });
    }
};
