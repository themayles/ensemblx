<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mark one group per ensemble as its "All Members" group, and give every
     * existing ensemble one, holding everyone except guests.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('is_all_members')->default(false)->after('is_public');
        });

        $now = now();

        foreach (DB::table('ensembles')->pluck('id') as $ensembleId) {
            $groupId = DB::table('groups')
                ->where('ensemble_id', $ensembleId)
                ->where('name', 'All Members')
                ->value('id');

            if ($groupId === null) {
                $groupId = DB::table('groups')->insertGetId([
                    'ensemble_id' => $ensembleId,
                    'name' => 'All Members',
                    'description' => null,
                    'is_public' => true,
                    'is_all_members' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('groups')->where('id', $groupId)->update(['is_public' => true, 'is_all_members' => true]);
            }

            $membershipIds = DB::table('ensemble_user')
                ->where('ensemble_id', $ensembleId)
                ->where('role', '!=', 'guest')
                ->pluck('id');

            DB::table('group_membership')->where('group_id', $groupId)->delete();

            DB::table('group_membership')->insert($membershipIds->map(fn ($id) => [
                'group_id' => $groupId,
                'membership_id' => $id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }
    }

    public function down(): void
    {
        DB::table('groups')->where('is_all_members', true)->delete();

        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('is_all_members');
        });
    }
};
