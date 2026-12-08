<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replace the numeric seclevel with a role word on memberships and
 * invitations, keeping every existing value.
 */
return new class extends Migration
{
    /**
     * The old numbers and the role each one becomes.
     *
     * @var array<int, string>
     */
    protected array $roles = [
        1 => 'admin',
        2 => 'moderator',
        3 => 'member',
        5 => 'guest',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['ensemble_user', 'invitations'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('role', 20)->nullable()->after('seclevel');
            });

            foreach ($this->roles as $seclevel => $role) {
                DB::table($table)->where('seclevel', $seclevel)->update(['role' => $role]);
            }

            Schema::table($table, function (Blueprint $table) {
                $table->string('role', 20)->nullable(false)->change();
                $table->dropColumn('seclevel');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['ensemble_user', 'invitations'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->unsignedTinyInteger('seclevel')->nullable()->after('role');
            });

            foreach ($this->roles as $seclevel => $role) {
                DB::table($table)->where('role', $role)->update(['seclevel' => $seclevel]);
            }

            Schema::table($table, function (Blueprint $table) {
                $table->unsignedTinyInteger('seclevel')->nullable(false)->change();
                $table->dropColumn('role');
            });
        }
    }
};
