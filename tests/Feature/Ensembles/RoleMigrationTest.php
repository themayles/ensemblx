<?php

use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function roleMigration(): object
{
    return require database_path('migrations/2026_12_08_000001_replace_seclevel_with_role.php');
}

test('existing security level numbers become role words', function () {
    $ensemble = Ensemble::factory()->create();
    $users = User::factory()->count(4)->create();

    roleMigration()->down();

    foreach ([1, 2, 3, 5] as $index => $seclevel) {
        DB::table('ensemble_user')->insert([
            'ensemble_id' => $ensemble->id,
            'user_id' => $users[$index]->id,
            'seclevel' => $seclevel,
        ]);

        DB::table('invitations')->insert([
            'ensemble_id' => $ensemble->id,
            'name' => 'Invitee '.$seclevel,
            'email' => "invitee{$seclevel}@example.com",
            'seclevel' => $seclevel,
            'token' => str_repeat((string) $seclevel, 64),
            'expires_at' => now()->addWeek(),
        ]);
    }

    roleMigration()->up();

    expect(Schema::hasColumn('ensemble_user', 'seclevel'))->toBeFalse()
        ->and(Schema::hasColumn('invitations', 'seclevel'))->toBeFalse()
        ->and(DB::table('ensemble_user')->orderBy('user_id')->pluck('role')->all())
        ->toBe(['admin', 'moderator', 'member', 'guest'])
        ->and(DB::table('invitations')->orderBy('id')->pluck('role')->all())
        ->toBe(['admin', 'moderator', 'member', 'guest']);
});
