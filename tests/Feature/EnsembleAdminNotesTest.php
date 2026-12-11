<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function notesPerson(Ensemble $ensemble, Role $role = Role::Admin, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

test('the notes pages live under /app/admin', function () {
    $note = Note::factory()->create();

    expect(route('admin.notes', absolute: false))->toBe('/app/admin/notes')
        ->and(route('admin.notes.create', absolute: false))->toBe('/app/admin/notes/create')
        ->and(route('admin.notes.show', $note, absolute: false))->toBe('/app/admin/notes/'.$note->id)
        ->and(route('admin.notes.edit', $note, absolute: false))->toBe('/app/admin/notes/'.$note->id.'/edit');
});

test('admins and moderators see the Notes tab and every page', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $note = Note::factory()->for($ensemble)->create();

    $this->actingAs(notesPerson($ensemble, $role))
        ->get(route('admin.members'))
        ->assertSee('data-test="admin-notes-tab"', false);

    $this->get(route('admin.notes'))->assertOk();
    $this->get(route('admin.notes.create'))->assertOk();
    $this->get(route('admin.notes.show', $note))->assertOk();
    $this->get(route('admin.notes.edit', $note))->assertOk();
})->with([Role::Admin, Role::Moderator]);

test('members and guests cannot open notes', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $note = Note::factory()->for($ensemble)->create();

    $this->actingAs(notesPerson($ensemble, $role));

    $this->get(route('admin.notes'))->assertNotFound();
    $this->get(route('admin.notes.create'))->assertNotFound();
    $this->get(route('admin.notes.show', $note))->assertNotFound();
    $this->get(route('admin.notes.edit', $note))->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('notes from another ensemble cannot be opened', function () {
    $ensemble = Ensemble::factory()->create();
    $theirs = Note::factory()->create();

    $this->actingAs(notesPerson($ensemble));

    $this->get(route('admin.notes.show', $theirs))->assertNotFound();
    $this->get(route('admin.notes.edit', $theirs))->assertNotFound();
});

test('a friendly line shows when there are no notes yet', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(notesPerson($ensemble))
        ->get(route('admin.notes'))
        ->assertSee('No notes yet.')
        ->assertSee('data-test="write-note-button"', false);
});

test('writing a note saves it, logs it and opens it', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = notesPerson($ensemble, Role::Moderator, ['first_name' => 'Jo', 'last_name' => 'Bloggs']);
    $this->actingAs($admin);

    Livewire::test('pages::admin.notes.create')
        ->set('title', 'Things to buy')
        ->set('body', "Reeds\nValve oil")
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.notes.show', Note::sole()));

    $note = Note::sole();
    expect($note->ensemble_id)->toBe($ensemble->id)
        ->and($note->title)->toBe('Things to buy')
        ->and($note->body)->toBe("Reeds\nValve oil")
        ->and($note->created_by)->toBe($admin->id)
        ->and($note->updated_by)->toBe($admin->id);

    $entry = Activity::where('log_name', 'notes')->sole();
    expect($entry->event)->toBe('created')->and($entry->causer_id)->toBe($admin->id);

    $this->get(route('admin.notes.show', $note))
        ->assertSeeInOrder(['Things to buy', 'Reeds', 'Valve oil', 'Written by Jo Bloggs']);
});

test('a note needs a title', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(notesPerson($ensemble));

    Livewire::test('pages::admin.notes.create')
        ->set('title', '')
        ->call('save')
        ->assertHasErrors(['title' => 'required']);

    expect(Note::count())->toBe(0);
});

test('any admin or moderator can change any note', function () {
    $ensemble = Ensemble::factory()->create();
    $writer = notesPerson($ensemble, Role::Admin);
    $note = Note::factory()->for($ensemble)->create(['title' => 'Set list', 'body' => 'Song one']);
    $note->forceFill(['created_by' => $writer->id, 'updated_by' => $writer->id])->save();
    $moderator = notesPerson($ensemble, Role::Moderator, ['first_name' => 'Mo', 'last_name' => 'Derator']);

    $this->actingAs($moderator);

    Livewire::test('pages::admin.notes.edit', ['note' => $note])
        ->assertSet('title', 'Set list')
        ->set('body', "Song one\nSong two")
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.notes.show', $note));

    $note->refresh();
    expect($note->body)->toBe("Song one\nSong two")
        ->and($note->created_by)->toBe($writer->id)
        ->and($note->updated_by)->toBe($moderator->id);

    $entry = Activity::where('log_name', 'notes')->where('event', 'updated')->sole();
    expect($entry->properties['old']['body'])->toBe('Song one');
});

test('the list shows the most recently changed note first', function () {
    $ensemble = Ensemble::factory()->create();
    Note::factory()->for($ensemble)->create(['title' => 'Old idea', 'updated_at' => now()->subDays(3)]);
    Note::factory()->for($ensemble)->create(['title' => 'Fresh idea', 'updated_at' => now()]);
    Note::factory()->create(['title' => 'Not ours']);

    $this->actingAs(notesPerson($ensemble))
        ->get(route('admin.notes'))
        ->assertSeeInOrder(['Fresh idea', 'Old idea'])
        ->assertDontSee('Not ours');
});

// Pinning

test('any admin or moderator can pin a note and unpin it, and it is logged', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $person = notesPerson($ensemble, $role);
    $note = Note::factory()->for($ensemble)->create(['updated_at' => now()->subDays(5)]);
    $this->actingAs($person);

    Livewire::test('pages::admin.notes.show', ['note' => $note])
        ->assertSee('Pin to top')
        ->call('togglePin')
        ->assertSee('Unpin');

    expect($note->fresh()->is_pinned)->toBeTrue()
        ->and($note->fresh()->updated_at->isSameDay(now()->subDays(5)))->toBeTrue();

    Livewire::test('pages::admin.notes.show', ['note' => $note->fresh()])->call('togglePin');

    expect($note->fresh()->is_pinned)->toBeFalse()
        ->and(Activity::where('log_name', 'notes')->pluck('event')->all())->toBe(['pinned', 'unpinned']);
})->with([Role::Admin, Role::Moderator]);

test('pinned notes sit at the top of the list, marked Pinned', function () {
    $ensemble = Ensemble::factory()->create();
    Note::factory()->for($ensemble)->create(['title' => 'Fresh idea', 'updated_at' => now()]);
    Note::factory()->for($ensemble)->create(['title' => 'Old but pinned', 'is_pinned' => true, 'updated_at' => now()->subDays(9)]);

    $this->actingAs(notesPerson($ensemble))
        ->get(route('admin.notes'))
        ->assertSeeInOrder(['Old but pinned', 'Pinned', 'Fresh idea']);
});
