<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Faker\Factory as Faker;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Fills a local database with made up ensembles and members to try the app
 * with. Every ensemble gets at least one active admin. It only adds rows,
 * so it never changes an existing account, and it refuses to run anywhere
 * but a local or testing environment.
 *
 * php artisan db:seed --class=FakeEnsemblesSeeder
 */
class FakeEnsemblesSeeder extends Seeder
{
    /**
     * The kinds of ensemble used to make up names.
     *
     * @var list<string>
     */
    protected const KINDS = [
        'Concert Band',
        'Big Band',
        'Wind Orchestra',
        'Brass Band',
        'Saxophone Ensemble',
        'String Quartet',
        'Jazz Orchestra',
        'Symphony Orchestra',
        'Swing Band',
        'Community Choir',
    ];

    /**
     * Real towns and suburbs, mostly around Melbourne, for ensemble names
     * and member towns. Faker only makes up town names.
     *
     * @var list<string>
     */
    protected const TOWNS = [
        'Ballarat',
        'Bendigo',
        'Geelong',
        'Frankston',
        'Box Hill',
        'Brunswick',
        'Coburg',
        'Dandenong',
        'Doncaster',
        'Footscray',
        'Glen Waverley',
        'Hawthorn',
        'Kew',
        'Mornington',
        'Ringwood',
        'St Kilda',
        'Werribee',
        'Williamstown',
        'Warragul',
        'Castlemaine',
    ];

    protected Generator $faker;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('FakeEnsemblesSeeder only runs in a local environment. Nothing was seeded.');

            return;
        }

        $this->faker = Faker::create('en_AU');

        $ensembleCount = random_int(3, 8);
        $userCount = random_int($ensembleCount * 5, $ensembleCount * 10);

        $ensembles = collect(range(1, $ensembleCount))->map(fn (): Ensemble => Ensemble::create([
            'name' => $this->faker->randomElement(self::TOWNS).' '.$this->faker->randomElement(self::KINDS),
        ]));

        $users = collect(range(1, $userCount))->map(fn (): User => $this->makeUser());

        // The first users become the admins, one per ensemble, so every
        // ensemble always has an active admin.
        $ensembles->each(fn (Ensemble $ensemble, int $index) => $ensemble->addMember($users[$index], Role::Admin));

        $users->slice($ensembleCount)->each(function (User $user) use ($ensembles): void {
            $ensembles->random()->addMember($user, $this->randomRole());
        });

        // Some people play in more than one ensemble.
        $users->each(function (User $user) use ($ensembles): void {
            if (random_int(1, 100) > 15) {
                return;
            }

            $ensemble = $ensembles
                ->whereNotIn('id', $user->ensembles()->pluck('ensembles.id')->all())
                ->shuffle()
                ->first();

            $ensemble?->addMember($user, $this->randomRole());
        });

        $this->command?->info("Seeded {$ensembleCount} ensembles and {$userCount} members. Every password is \"password\".");
    }

    /**
     * A made up user with a phone number and town, each sometimes left blank.
     */
    protected function makeUser(): User
    {
        $name = $this->faker->name();

        do {
            $email = Str::slug($name, '.').'.'.random_int(1, 9999).'@example.com';
        } while (User::where('email', $email)->exists());

        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'phone' => $this->faker->boolean(75) ? $this->faker->phoneNumber() : null,
            'town' => $this->faker->boolean(75) ? $this->faker->randomElement(self::TOWNS) : null,
        ]);
    }

    /**
     * A random role, weighted so most people are Members.
     */
    protected function randomRole(): Role
    {
        $roll = random_int(1, 100);

        return match (true) {
            $roll <= 5 => Role::Admin,
            $roll <= 15 => Role::Moderator,
            $roll <= 85 => Role::Member,
            default => Role::Guest,
        };
    }
}
