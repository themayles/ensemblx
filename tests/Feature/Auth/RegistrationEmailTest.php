<?php

use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\VerifyEmailQueued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Fortify\Features;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

/**
 * @return array<string, string>
 */
function signUp(): array
{
    return [
        'first_name' => 'Jo',
        'last_name' => 'Citizen',
        'email' => 'jo@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'ensemble_name' => 'Ballarat Concert Band',
        'ensemble_type' => 'concert_band',
        'town' => 'Ballarat',
    ];
}

/**
 * Point mail at a server that is never there, like SMTP being unreachable.
 */
function breakMail(): void
{
    Mail::extend('broken', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Mail server unreachable');
        }

        public function __toString(): string
        {
            return 'broken://';
        }
    });

    config([
        'mail.mailers.broken' => ['transport' => 'broken'],
        'mail.default' => 'broken',
    ]);
}

test('the confirm your email message is queued, not sent while signing up', function () {
    Queue::fake();

    $this->post(route('register.store'), signUp())
        ->assertRedirect(route('dashboard', absolute: false));

    Queue::assertPushed(
        SendQueuedNotifications::class,
        fn (SendQueuedNotifications $job) => $job->notification instanceof VerifyEmailQueued
            && $job->notifiables->first()->is(User::sole()),
    );
});

test('the confirm your email message is tried again if it fails', function () {
    $notification = new VerifyEmailQueued;

    expect($notification->tries)->toBe(3)
        ->and($notification->backoff)->toBe([60, 300]);
});

test('signing up still works when email cannot be sent', function () {
    config(['queue.default' => 'database']);
    breakMail();

    $this->post(route('register.store'), signUp())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = User::sole();
    expect(Ensemble::sole()->name)->toBe('Ballarat Concert Band')
        ->and(Membership::sole()->user_id)->toBe($user->id)
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('a failed send stays on the queue to try again and the new account is untouched', function () {
    config(['queue.default' => 'database']);
    breakMail();

    $this->post(route('register.store'), signUp());

    Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(User::count())->toBe(1)
        ->and(Ensemble::count())->toBe(1)
        ->and(Membership::count())->toBe(1);
});
