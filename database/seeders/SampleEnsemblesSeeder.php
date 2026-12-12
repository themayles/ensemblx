<?php

namespace Database\Seeders;

use App\Enums\EnsembleType;
use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\Instrument;
use App\Enums\InvitationStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Fills a staging or local site with made up ensembles, people and a year of
 * history, so every screen has something on it.
 *
 * Makes 50 ensembles from a CSV with the columns Type, Min Members, Max Members,
 * going through the rows in turn. People belong to between 1 and 5 of them,
 * most to just one.
 * Every email ends in @example.com and every password is "Password!".
 * It only ever adds: nobody who is already on the site is changed.
 *
 * It refuses to run in production.
 *
 * php artisan db:seed --class=SampleEnsemblesSeeder
 */
class SampleEnsemblesSeeder extends Seeder
{
    public const PASSWORD = 'Password!';

    public const EMAIL_DOMAIN = 'example.com';

    /**
     * How many ensembles to make.
     */
    public const ENSEMBLES = 50;

    /**
     * How many ensembles a person belongs to, and how often: weighted to one.
     *
     * @var array<int, int>
     */
    public const ENSEMBLES_PER_PERSON = [1 => 50, 2 => 25, 3 => 13, 4 => 8, 5 => 4];

    /**
     * How far back and ahead events go, in months.
     */
    public const MONTHS_BACK = 12;

    public const MONTHS_AHEAD = 6;

    private const FIRST_NAMES = [
        'Olivia', 'Charlotte', 'Amelia', 'Isla', 'Mia', 'Ava', 'Grace', 'Chloe', 'Matilda', 'Ruby',
        'Sophie', 'Emily', 'Zoe', 'Harper', 'Lily', 'Ella', 'Georgia', 'Hannah', 'Jessica', 'Sarah',
        'Kate', 'Lucy', 'Megan', 'Tahlia', 'Priya', 'Mei', 'Aisha', 'Eleni', 'Margaret', 'Helen',
        'Jack', 'Oliver', 'William', 'Noah', 'Thomas', 'James', 'Lachlan', 'Henry', 'Charlie', 'Leo',
        'Lucas', 'Harrison', 'Cooper', 'Liam', 'Ethan', 'Samuel', 'Benjamin', 'Daniel', 'Matthew', 'Ryan',
        'Hamish', 'Angus', 'Patrick', 'Nick', 'Tom', 'David', 'Peter', 'Michael', 'Raj', 'Wei',
        'Nikos', 'Marco', 'Graham', 'Bruce', 'Ian', 'Robyn', 'Kerry', 'Lynette', 'Darren', 'Shane',
    ];

    private const LAST_NAMES = [
        'Smith', 'Jones', 'Williams', 'Brown', 'Wilson', 'Taylor', 'Johnson', 'White', 'Martin', 'Anderson',
        'Thompson', 'Nguyen', 'Thomas', 'Walker', 'Harris', 'Lee', 'Ryan', 'Robinson', 'Kelly', 'King',
        'Davis', 'Wright', 'Evans', 'Roberts', 'Green', 'Hall', 'Wood', 'Jackson', 'Clarke', 'Patel',
        'Murphy', 'Mitchell', 'Campbell', 'O\'Brien', 'Young', 'Scott', 'Stewart', 'Turner', 'McDonald', 'Hughes',
        'Papadopoulos', 'Russo', 'Chen', 'Wang', 'Singh', 'Kaur', 'Tran', 'Le', 'Costa', 'Rossi',
        'Fraser', 'Sullivan', 'Hayes', 'Byrne', 'Cooper', 'Bell', 'Morgan', 'Watson', 'Baker', 'Gibson',
    ];

    private const TOWNS = [
        'Ballarat', 'Bendigo', 'Geelong', 'Warrnambool', 'Shepparton', 'Mildura', 'Wodonga', 'Traralgon',
        'Horsham', 'Sale', 'Bairnsdale', 'Echuca', 'Castlemaine', 'Kyneton', 'Daylesford', 'Colac',
        'Hamilton', 'Portland', 'Swan Hill', 'Benalla', 'Wangaratta', 'Seymour', 'Warragul', 'Leongatha',
        'Torquay', 'Ararat', 'Stawell', 'Maryborough', 'Kilmore', 'Gisborne', 'Healesville', 'Frankston',
        'Box Hill', 'Williamstown', 'Brunswick', 'Footscray', 'Ringwood', 'Mornington', 'Sunbury', 'Bacchus Marsh',
        'Camberwell', 'Doncaster', 'Werribee', 'Melton', 'Craigieburn', 'Pakenham', 'Cranbourne', 'Lilydale',
        'Belgrave', 'Eltham', 'Hawthorn', 'Kew', 'Northcote', 'Coburg', 'Essendon', 'Moonee Ponds',
        'Ocean Grove', 'Lorne', 'Apollo Bay', 'Inverloch', 'Wonthaggi', 'Phillip Island', 'Mansfield', 'Bright',
    ];

    private const STREETS = [
        'High St', 'Main St', 'Sturt St', 'Mitchell St', 'Church St', 'Station St', 'Lydiard St',
        'Barkly St', 'Victoria St', 'Raglan St', 'Gell St', 'Forest St', 'Hargreaves St', 'Mair St',
    ];

    private const HALLS = [
        'Mechanics Institute', 'Scout Hall', 'Uniting Church Hall', 'Senior Citizens Centre',
        'Memorial Hall', 'Community Centre', 'Masonic Hall', 'Band Hall',
    ];

    private const BAND_NAMES = [
        'The Hook Turns', 'Flat White Riot', 'Magpie Season', 'The Long Weekend', 'Southerly Buster',
        'The Late Trams', 'Milk Bar Heroes', 'Sunday Roast', 'The Blue Gums', 'Two Up',
    ];

    private const FUN_FACTS = [
        'I once played at the MCG before a footy match.',
        'I learnt to play from my grandmother.',
        'I have been in this band longer than anyone can remember.',
        'I can play the national anthem on a gum leaf.',
        'I bake the lamingtons for every concert.',
        'I drive two hours each way to rehearsal and it is worth it.',
        'I started playing again after 30 years off.',
        'My dog howls along when I practise.',
        'I met my partner in the back row of the band.',
        'I have marched in every ANZAC Day parade since 1998.',
        'I collect old sheet music from op shops.',
        'I played in the school band and never stopped.',
        'I am a nurse by day.',
        'I teach maths to Year 9s, so rehearsal is my quiet time.',
        'I have perfect pitch and it drives me mad.',
        'I once sight read a whole concert after a mix up with the folders.',
        'I keep spare reeds for everyone.',
        'I tune pianos for a living.',
        'I have three kids and they all play something.',
        'I am still waiting for my turn at the solo.',
    ];

    private const QUOTES = [
        'Is it too late to retune?',
        'I wasn\'t lost, I was exploring the car park.',
        'Forte means louder than the person next to you.',
        'Who moved my music? I had it right here a minute ago.',
        'We\'re not behind, everyone else is early.',
        'That was the right note. It just came out in the wrong bar.',
        'If you can\'t be good, be loud.',
        'Can we start from the bit that sounded nice?',
        'I counted the rests. I just counted them differently.',
        'The key signature is more of a suggestion.',
        'Does anyone know where the biscuits went?',
        'I\'ve played this for thirty years and I\'ve never seen that repeat.',
        'Let\'s pretend that was the dress rehearsal.',
        'My reed knew it was a concert.',
        'Watch me, not your music. No, not that much.',
        'It says pianissimo, not optional.',
        'I brought the wrong folder, but I brought it with confidence.',
        'Tuning is a state of mind.',
        'One more time, and this time all together.',
        'Is it the second ending or the third? There\'s a third?',
        'Who has a pencil? Anyone? A crayon?',
        'I didn\'t miss the entry, I was building suspense.',
        'The tea urn is the most important instrument in this hall.',
        'Somebody\'s phone is in a different key.',
        'We sound great from the back of the car park.',
        'Rehearsal finishes at 9:30. Ish.',
        'Did everyone get the email? Did anyone read the email?',
        'Percussion, that was lovely, but it was the wrong song.',
        'Breathe where it says breathe. Or anywhere, really.',
        'I practised! Just not this piece.',
    ];

    /**
     * People outside the app who sometimes get quoted.
     */
    private const OUTSIDERS = [
        'The conductor\'s mum', 'The hall caretaker', 'A man at the market', 'The sound guy',
        'A kid in the front row', 'The MC', 'The bus driver',
    ];

    private const UNIFORMS = [
        'All black', 'Band uniform', 'Black and white', 'Smart casual',
        'White shirt, black pants', 'Band polo and black pants',
    ];

    private string $csvPath;

    private int $ensembleCount;

    private string $passwordHash = '';

    /** @var array<string, true> */
    private array $usedEmails = [];

    /** @var array<int, User> Person number => their account, once made. */
    private array $people = [];

    /** @var array<int, float> How likely each membership is to say yes and turn up. */
    private array $keenness = [];

    /** @var array<int, string> The day each membership joined, Y-m-d. */
    private array $joinedOn = [];

    /** @var list<array{0: string, 1: string, 2: int, 3: string}> */
    private array $summary = [];

    public function __construct(?string $csvPath = null, ?int $ensembles = null)
    {
        $this->csvPath = $csvPath ?? database_path('seeders/data/sample-ensembles.csv');
        $this->ensembleCount = $ensembles ?? self::ENSEMBLES;
    }

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sample ensembles seeder never runs in production.');
        }

        $rows = $this->readCsv();

        $this->passwordHash = Hash::make(self::PASSWORD);
        $this->usedEmails = array_fill_keys(
            User::query()->pluck('email')->map(fn (string $email) => Str::lower($email))->all(),
            true,
        );

        $types = [];
        $sizes = [];

        for ($i = 0; $i < $this->ensembleCount; $i++) {
            [$type, $min, $max] = $rows[$i % count($rows)];
            $types[] = $type;
            $sizes[] = random_int($min, $max);
        }

        $seats = $this->seatPeople($sizes);

        DB::transaction(function () use ($types, $seats) {
            foreach ($types as $i => $type) {
                $this->seedEnsemble($type, $seats[$i]);
            }

            $this->fillSuperAdminsEnsemble();

            // Someone's account starts when they first joined any of their ensembles.
            DB::table('users')
                ->whereIn('id', array_map(fn (User $user) => $user->id, array_values($this->people)))
                ->update([
                    'created_at' => DB::raw('(select min(ensemble_user.created_at) from ensemble_user where ensemble_user.user_id = users.id)'),
                    'email_verified_at' => DB::raw('(select min(ensemble_user.created_at) from ensemble_user where ensemble_user.user_id = users.id)'),
                ]);
        });

        if (isset($this->command)) {
            $this->command->info('Every password is "'.self::PASSWORD.'".');
            $this->command->table(['Ensemble', 'Type', 'Members', 'Admin email'], $this->summary);
            $this->showPeopleInSeveralEnsembles();
        }
    }

    /**
     * Decide who sits in which ensemble. Each person gets a number of ensembles
     * (mostly one), and the people in the most ensembles are placed first.
     *
     * @param  list<int>  $sizes  Places in each ensemble.
     * @return list<list<int>> For each ensemble, the person numbers in it.
     */
    private function seatPeople(array $sizes): array
    {
        $total = array_sum($sizes);
        $wanted = [];

        $placed = 0;

        while ($placed < $total) {
            $count = min($this->ensemblesForOnePerson(), $total - $placed, count($sizes));
            $wanted[] = $count;
            $placed += $count;
        }

        rsort($wanted);

        $free = $sizes;
        $seats = array_fill(0, count($sizes), []);
        $person = 0;

        foreach ($wanted as $count) {
            foreach ($this->roomiest($free, $count) as $ensemble) {
                $seats[$ensemble][] = $person;
                $free[$ensemble]--;
            }

            $person++;
        }

        // Anywhere still short gets people who are only in that one ensemble.
        foreach ($free as $ensemble => $left) {
            for (; $left > 0; $left--) {
                $seats[$ensemble][] = $person++;
            }
        }

        return $seats;
    }

    private function ensemblesForOnePerson(): int
    {
        $roll = random_int(1, array_sum(self::ENSEMBLES_PER_PERSON));

        foreach (self::ENSEMBLES_PER_PERSON as $count => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return $count;
            }
        }

        return 1;
    }

    /**
     * Pick up to this many different ensembles that still have room, the
     * ones with more room being more likely.
     *
     * @param  array<int, int>  $free  Places left in each ensemble.
     * @return list<int>
     */
    private function roomiest(array $free, int $count): array
    {
        $chosen = [];

        while (count($chosen) < $count) {
            $open = array_filter($free, fn (int $left, int $ensemble) => $left > 0 && ! in_array($ensemble, $chosen, true), ARRAY_FILTER_USE_BOTH);

            if ($open === []) {
                break;
            }

            $roll = random_int(1, array_sum($open));

            foreach ($open as $ensemble => $left) {
                $roll -= $left;

                if ($roll <= 0) {
                    $chosen[] = $ensemble;
                    break;
                }
            }
        }

        return $chosen;
    }

    private function showPeopleInSeveralEnsembles(): void
    {
        $counts = DB::table('ensemble_user')
            ->whereIn('user_id', array_map(fn (User $user) => $user->id, array_values($this->people)))
            ->selectRaw('user_id, count(*) as ensembles')
            ->groupBy('user_id')
            ->pluck('ensembles', 'user_id');

        $several = $counts->filter(fn ($count) => $count > 1)->sortDesc();

        $this->command->info("{$several->count()} of {$counts->count()} people are in more than one ensemble. Some to log in as:");
        $this->command->table(['Email', 'Ensembles'], $several->take(15)->map(fn ($count, $userId) => [
            User::query()->whereKey($userId)->value('email'),
            $count,
        ])->values()->all());
    }

    /**
     * Read and check every row before anything is made, so a bad file adds nothing.
     *
     * @return list<array{0: EnsembleType, 1: int, 2: int}>
     */
    private function readCsv(): array
    {
        $handle = is_readable($this->csvPath) ? fopen($this->csvPath, 'r') : false;

        if ($handle === false) {
            throw new InvalidArgumentException("Can't read {$this->csvPath}.");
        }

        $header = array_map(fn ($cell) => Str::lower(trim((string) $cell)), fgetcsv($handle, escape: '') ?: []);

        if ($header !== ['type', 'min members', 'max members']) {
            fclose($handle);

            throw new InvalidArgumentException('The CSV needs the columns Type, Min Members, Max Members.');
        }

        $rows = [];
        $problems = [];
        $line = 1;

        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);

            if ($cells === ['']) {
                continue;
            }

            [$label, $min, $max] = array_pad($cells, 3, '');
            $type = $this->typeFor($label);

            if ($type === null) {
                $problems[] = "Line {$line}: \"{$label}\" is not an ensemble type.";
            }

            if (! ctype_digit($min) || ! ctype_digit($max) || (int) $min < 1 || (int) $max < (int) $min) {
                $problems[] = "Line {$line}: the member range \"{$min}\" to \"{$max}\" doesn't work.";
            }

            if ($type !== null && ctype_digit($min) && ctype_digit($max)) {
                $rows[] = [$type, (int) $min, (int) $max];
            }
        }

        fclose($handle);

        if ($problems !== []) {
            throw new InvalidArgumentException(implode("\n", $problems));
        }

        return $rows;
    }

    /**
     * The type whose name matches, ignoring case. Other needs its own words,
     * so it isn't offered here.
     */
    private function typeFor(string $label): ?EnsembleType
    {
        foreach (EnsembleType::cases() as $type) {
            if ($type !== EnsembleType::Other && Str::lower($type->label()) === Str::lower($label)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $people  Person numbers to put in it.
     */
    private function seedEnsemble(EnsembleType $type, array $people): void
    {
        [$name, $town] = $this->ensembleName($type);
        $hall = $this->pick(self::HALLS);
        $rehearsalPlace = "{$town} {$hall}, ".random_int(1, 250).' '.$this->pick(self::STREETS).", {$town} VIC";
        $started = CarbonImmutable::now()->subDays(random_int(8 * 365, 9 * 365));

        $ensemble = new Ensemble([
            'name' => $name,
            'type' => $type,
            'town' => $town,
            'state' => 'VIC',
            'email' => Str::slug($name, '.').'@'.self::EMAIL_DOMAIN,
            'rehearsal_address' => $rehearsalPlace,
        ]);
        $ensemble->created_at = Carbon::instance($started);
        $ensemble->updated_at = Carbon::instance($started);
        $ensemble->save();

        $memberships = $this->seedMembers($ensemble, $type, $people, $started);
        $admin = $memberships[0];

        $ensemble->update(['contact_membership_id' => $admin->id]);

        // Made after everyone joins, so it starts full without logging each person.
        $allMembers = Group::createAllMembersFor($ensemble);
        $groups = $this->seedGroups($ensemble, $type, $memberships);

        $this->seedInvitations($ensemble, $memberships);
        $this->seedEvents($ensemble, $type, $memberships, $allMembers, $groups);
        $this->seedQuotes($ensemble, $memberships);

        $this->summary[] = [$ensemble->name, $type->label(), count($memberships), $admin->user->email];
    }

    /**
     * @param  list<int>  $people  Person numbers to put in it.
     * @return list<Membership> The first is the founding admin.
     */
    private function seedMembers(Ensemble $ensemble, EnsembleType $type, array $people, CarbonImmutable $started): array
    {
        shuffle($people);
        $size = count($people);
        $admins = $size >= 20 ? 2 : 1;
        $moderators = $size >= 25 ? 2 : ($size >= 6 ? 1 : 0);
        $guests = $size >= 8 ? random_int(1, min(3, intdiv($size, 10) + 1)) : 0;

        $roles = array_merge(
            array_fill(0, $admins, Role::Admin),
            array_fill(0, $moderators, Role::Moderator),
            array_fill(0, max(0, $size - $admins - $moderators - $guests), Role::Member),
            array_fill(0, $guests, Role::Guest),
        );

        $instruments = $this->lineup($type, count($roles));
        $memberships = [];

        foreach ($roles as $index => $role) {
            $joined = match (true) {
                $index === 0 => $started,
                $role === Role::Guest => CarbonImmutable::now()->subDays(random_int(10, 200)),
                $this->chance(0.75) => CarbonImmutable::now()->subDays(random_int(366, 8 * 365)),
                default => CarbonImmutable::now()->subDays(random_int(7, 365)),
            };

            $user = $this->personFor($people[$index], $joined);
            $memberships[] = $this->addMembership($ensemble, $type, $user, $role, $instruments[$index], $joined);
        }

        return $memberships;
    }

    /**
     * Put a person in an ensemble, with a profile and the instruments they play there.
     */
    private function addMembership(Ensemble $ensemble, EnsembleType $type, User $user, Role $role, Instrument $primary, CarbonImmutable $joined): Membership
    {
        $membership = Membership::create([
            'ensemble_id' => $ensemble->id,
            'user_id' => $user->id,
            'role' => $role,
            'access_until' => $role === Role::Guest
                ? ($this->chance(0.3) ? now()->subDays(random_int(1, 5)) : now()->addDays(random_int(14, 120)))->toDateString()
                : null,
            'phone' => $this->chance(0.7) ? sprintf('04%02d %03d %03d', random_int(0, 99), random_int(0, 999), random_int(0, 999)) : null,
            'town' => $this->chance(0.8) ? $this->pick(self::TOWNS) : null,
            'fun_fact' => $this->chance(0.4) ? $this->pick(self::FUN_FACTS) : null,
            'primary_instrument' => $primary,
            'created_at' => $joined,
            'updated_at' => $joined,
        ]);

        $played = [$primary->value => $primary];

        if ($this->chance(0.2)) {
            $extra = $this->pick($this->instrumentPool($type));
            $played[$extra->value] = $extra;
        }

        DB::table('membership_instrument')->insert(array_map(fn (Instrument $instrument) => [
            'membership_id' => $membership->id,
            'instrument' => $instrument->value,
            'created_at' => $joined,
            'updated_at' => $joined,
        ], array_values($played)));

        if ($user->current_ensemble_id === null) {
            $user->forceFill(['current_ensemble_id' => $ensemble->id])->save();
        }

        $this->keenness[$membership->id] = $role === Role::Guest ? 0.9 : 0.5 + 0.48 * sqrt(random_int(0, 100) / 100);
        $this->joinedOn[$membership->id] = $joined->toDateString();

        return $membership;
    }

    /**
     * Fill the super admin's own ensemble (named in SUPER_ADMIN_ENSEMBLE) like
     * the sample ones, so every screen has something on it: 15 to 25 sample
     * people, groups, invitations, a year of events with answers and who came,
     * and quotes. Home gets news from the last fortnight, birthdays coming up
     * and people seen today. People already in 5 ensembles are left out.
     * Nothing happens if the ensemble isn't there.
     */
    private function fillSuperAdminsEnsemble(): void
    {
        $name = config('app.super_admin.ensemble');

        $ensemble = blank($name) ? null : Ensemble::query()
            ->where('name', $name)
            ->whereHas('users', fn ($query) => $query->where('is_super_admin', true))
            ->first();

        if ($ensemble === null || $this->people === []) {
            return;
        }

        $owner = Membership::query()
            ->where('ensemble_id', $ensemble->id)
            ->whereHas('user', fn ($query) => $query->where('is_super_admin', true))
            ->firstOrFail();

        // Give the ensemble, and the super admin's place in it, some history.
        $started = CarbonImmutable::now()->subYears(6);
        $ensemble->forceFill([
            'rehearsal_address' => filled($ensemble->rehearsal_address)
                ? $ensemble->rehearsal_address
                : "{$ensemble->town} Band Hall, 12 High St, {$ensemble->town} VIC",
            'created_at' => Carbon::instance($started),
        ])->save();
        DB::table('ensemble_user')->where('id', $owner->id)->update(['created_at' => $started->toDateTimeString()]);
        $owner->refresh();
        $this->keenness[$owner->id] = 0.95;
        $this->joinedOn[$owner->id] = $started->toDateString();

        $alreadyIn = Membership::query()->where('ensemble_id', $ensemble->id)->pluck('user_id')->all();
        $taken = DB::table('ensemble_user')->selectRaw('user_id, count(*) as ensembles')->groupBy('user_id')->pluck('ensembles', 'user_id');
        $free = array_values(array_filter(
            $this->people,
            fn (User $user) => (int) ($taken[$user->id] ?? 0) < 5 && ! in_array($user->id, $alreadyIn, true),
        ));
        shuffle($free);

        $chosen = array_slice($free, 0, random_int(15, 25));
        $instruments = $this->lineup($ensemble->type, count($chosen));
        $memberships = [$owner];

        foreach ($chosen as $index => $user) {
            $role = $index < 2 ? Role::Moderator : Role::Member;

            // A couple joined in the last fortnight, so Home has news of them.
            $joined = in_array($index, [2, 3], true)
                ? CarbonImmutable::now()->subDays(random_int(1, 12))
                : CarbonImmutable::now()->subDays(random_int(60, 5 * 365));

            $memberships[] = $this->addMembership($ensemble, $ensemble->type, $user, $role, $instruments[$index], $joined);

            // A few have a birthday in the next fortnight, and a few were in today.
            if ($index >= 4 && $index < 7) {
                $birthday = CarbonImmutable::now($ensemble->timezone)->addDays(random_int(0, 13));
                $user->forceFill(['birthday_day' => $birthday->day, 'birthday_month' => $birthday->month])->save();
            }

            if ($index >= 7 && $index < 12) {
                $user->forceFill(['last_seen_at' => now()->subMinutes(random_int(5, 20 * 60))])->save();
            }
        }

        $allMembers = Group::query()->where('ensemble_id', $ensemble->id)->where('is_all_members', true)->firstOrFail();
        $groups = $this->seedGroups($ensemble, $ensemble->type, $memberships);

        $this->seedInvitations($ensemble, $memberships);
        $this->seedEvents($ensemble, $ensemble->type, $memberships, $allMembers, $groups);
        $this->seedQuotes($ensemble, $memberships);

        $this->summary[] = [$ensemble->name.' (yours)', $ensemble->type->label(), count($memberships), $owner->user->email];
    }

    /**
     * A few funny things people said, mostly by members, now and then by
     * someone outside the app. Some are tied to a past event, the rest to a day.
     *
     * @param  list<Membership>  $memberships
     */
    private function seedQuotes(Ensemble $ensemble, array $memberships): void
    {
        $regulars = array_values(array_filter($memberships, fn (Membership $m) => $m->role !== Role::Guest));

        if ($regulars === []) {
            return;
        }

        $today = CarbonImmutable::now($ensemble->timezone)->startOfDay();
        $pastEvents = Event::query()
            ->where('ensemble_id', $ensemble->id)
            ->where('status', '!=', EventStatus::Cancelled)
            ->whereDate('date', '<', $today->toDateString())
            ->get()
            ->all();
        $bodies = self::QUOTES;
        shuffle($bodies);
        $count = min(count($bodies), random_int(3, max(4, intdiv(count($regulars), 3))));

        foreach (array_slice($bodies, 0, $count) as $number => $body) {
            $speaker = $this->chance(0.9) ? $this->pick($regulars) : null;
            // The first one is recent, so it shows as news on Home.
            $event = $number > 0 && $pastEvents !== [] && $this->chance(0.5) ? $this->pick($pastEvents) : null;
            $day = match (true) {
                $event !== null => CarbonImmutable::parse($event->date->toDateString()),
                $number === 0 => $today->subDays(random_int(1, 7)),
                default => $today->subDays(random_int(1, 365)),
            };

            $quote = $ensemble->quotes()->make([
                'body' => $body,
                'said_by_membership_id' => $speaker?->id,
                'said_by_name' => $speaker !== null ? $speaker->user->name : $this->pick(self::OUTSIDERS),
                'event_id' => $event?->id,
                'said_on' => $event === null ? $day->toDateString() : null,
            ]);
            $quote->created_by = $this->pick($regulars)->user_id;
            $quote->created_at = Carbon::instance($day->addDay());
            $quote->updated_at = Carbon::instance($day->addDay());
            $quote->save();
        }
    }

    /**
     * The account for a person number, made the first time they join anything.
     */
    private function personFor(int $person, CarbonImmutable $joined): User
    {
        if (isset($this->people[$person])) {
            return $this->people[$person];
        }

        $first = $this->pick(self::FIRST_NAMES);
        $last = $this->pick(self::LAST_NAMES);

        $user = new User([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $this->emailFor($first, $last),
        ]);
        // Most people give a birthday (day and month only); some leave it blank.
        $birthday = $this->chance(0.75) ? CarbonImmutable::create(2024, 1, 1)->addDays(random_int(0, 365)) : null;

        $user->forceFill([
            'password' => $this->passwordHash,
            'email_verified_at' => $joined,
            'birthday_day' => $birthday?->day,
            'birthday_month' => $birthday?->month,
            'last_seen_at' => $this->chance(0.2) ? now()->subMinutes(random_int(5, 20 * 60)) : now()->subDays(random_int(2, 60)),
            'created_at' => $joined,
            'updated_at' => $joined,
        ])->save();

        $this->people[$person] = $user;

        return $user;
    }

    private function emailFor(string $first, string $last): string
    {
        $base = Str::lower(preg_replace('/[^A-Za-z]/', '', $first).'.'.preg_replace('/[^A-Za-z]/', '', $last));
        $email = $base.'@'.self::EMAIL_DOMAIN;
        $number = 2;

        while (isset($this->usedEmails[$email])) {
            $email = $base.$number.'@'.self::EMAIL_DOMAIN;
            $number++;
        }

        $this->usedEmails[$email] = true;

        return $email;
    }

    /**
     * A name nobody has used yet, and the ensemble's town.
     *
     * @return array{0: string, 1: string}
     */
    private function ensembleName(EnsembleType $type): array
    {
        $towns = self::TOWNS;
        shuffle($towns);
        $catchy = in_array($type, [EnsembleType::CoverBand, EnsembleType::RockBand, EnsembleType::PopBand], true);

        foreach ($towns as $town) {
            $candidates = $catchy
                ? [$this->pick(self::BAND_NAMES), "{$town} {$type->label()}"]
                : ["{$town} {$type->label()}", "{$town} Community {$type->label()}"];

            foreach ($candidates as $candidate) {
                if (! Ensemble::query()->where('name', $candidate)->exists()) {
                    return [$candidate, $town];
                }
            }
        }

        return ["{$towns[0]} {$type->label()} ".random_int(2, 999), $towns[0]];
    }

    /**
     * Who plays what: the instruments every ensemble of this type needs first,
     * then a mix from the usual ones.
     *
     * @return list<Instrument>
     */
    private function lineup(EnsembleType $type, int $count): array
    {
        $core = match ($type) {
            EnsembleType::JazzBand => [Instrument::Piano, Instrument::DoubleBass, Instrument::Drums, Instrument::TenorSaxophone, Instrument::Trumpet, Instrument::GuitarLead],
            EnsembleType::BigBand => [Instrument::Piano, Instrument::BassGuitar, Instrument::Drums, Instrument::AltoSaxophone, Instrument::TenorSaxophone, Instrument::Trumpet, Instrument::Trombone, Instrument::BaritoneSaxophone, Instrument::Trumpet, Instrument::Trombone],
            EnsembleType::CoverBand, EnsembleType::RockBand, EnsembleType::PopBand => [Instrument::VoiceVocals, Instrument::GuitarLead, Instrument::Drums, Instrument::BassGuitar, Instrument::Keyboard, Instrument::GuitarRhythm],
            EnsembleType::StringOrchestra => [Instrument::Violin, Instrument::Viola, Instrument::Cello, Instrument::DoubleBass],
            EnsembleType::PercussionEnsemble => [Instrument::Percussion, Instrument::MalletPercussion],
            EnsembleType::Choir => [],
            default => array_slice($this->instrumentPool($type), 0, 4),
        };

        $pool = $this->instrumentPool($type);
        $list = [];

        for ($i = 0; $i < $count; $i++) {
            $list[] = $core[$i] ?? $this->pick($pool);
        }

        return $list;
    }

    /**
     * The usual instruments for a type. Repeats make an instrument more common.
     *
     * @return list<Instrument>
     */
    private function instrumentPool(EnsembleType $type): array
    {
        return match ($type) {
            EnsembleType::ConcertBand, EnsembleType::WindEnsemble, EnsembleType::SymphonicBand, EnsembleType::MarchingBand, EnsembleType::ShowBand => [
                Instrument::Clarinet, Instrument::Flute, Instrument::Trumpet, Instrument::AltoSaxophone, Instrument::Clarinet,
                Instrument::Trombone, Instrument::FrenchHorn, Instrument::Clarinet, Instrument::Flute, Instrument::Trumpet,
                Instrument::TenorSaxophone, Instrument::Euphonium, Instrument::Tuba, Instrument::Percussion, Instrument::Oboe,
                Instrument::Bassoon, Instrument::BassClarinet, Instrument::BaritoneSaxophone, Instrument::Piccolo, Instrument::Drums,
                Instrument::MalletPercussion, Instrument::BassTrombone, Instrument::Timpani,
            ],
            EnsembleType::JazzBand, EnsembleType::BigBand => [
                Instrument::Trumpet, Instrument::Trombone, Instrument::AltoSaxophone, Instrument::TenorSaxophone, Instrument::Trumpet,
                Instrument::Trombone, Instrument::BaritoneSaxophone, Instrument::GuitarLead, Instrument::VoiceVocals,
            ],
            EnsembleType::Orchestra => [
                Instrument::Violin, Instrument::Violin, Instrument::Violin, Instrument::Viola, Instrument::Cello, Instrument::Violin,
                Instrument::Cello, Instrument::DoubleBass, Instrument::Flute, Instrument::Oboe, Instrument::Clarinet, Instrument::Bassoon,
                Instrument::FrenchHorn, Instrument::Trumpet, Instrument::Trombone, Instrument::Tuba, Instrument::Timpani,
                Instrument::Percussion, Instrument::Harp, Instrument::Viola,
            ],
            EnsembleType::StringOrchestra => [
                Instrument::Violin, Instrument::Violin, Instrument::Violin, Instrument::Viola, Instrument::Cello, Instrument::DoubleBass,
            ],
            EnsembleType::ChamberEnsemble => [
                Instrument::Violin, Instrument::Viola, Instrument::Cello, Instrument::Flute, Instrument::Clarinet,
                Instrument::Piano, Instrument::Oboe, Instrument::FrenchHorn, Instrument::Violin,
            ],
            EnsembleType::BrassBand => [
                Instrument::Cornet, Instrument::Cornet, Instrument::Cornet, Instrument::Flugelhorn, Instrument::BaritoneHorn,
                Instrument::Euphonium, Instrument::Trombone, Instrument::BassTrombone, Instrument::Tuba, Instrument::Percussion,
                Instrument::Cornet, Instrument::FrenchHorn,
            ],
            EnsembleType::BrassEnsemble => [
                Instrument::Trumpet, Instrument::FrenchHorn, Instrument::Trombone, Instrument::Tuba, Instrument::Trumpet,
                Instrument::Euphonium, Instrument::BassTrombone, Instrument::Flugelhorn,
            ],
            EnsembleType::WoodwindEnsemble => [
                Instrument::Flute, Instrument::Oboe, Instrument::Clarinet, Instrument::Bassoon, Instrument::AltoSaxophone,
                Instrument::Clarinet, Instrument::BassClarinet, Instrument::Flute, Instrument::FrenchHorn,
            ],
            EnsembleType::PercussionEnsemble => [
                Instrument::Percussion, Instrument::MalletPercussion, Instrument::Timpani, Instrument::Drums,
            ],
            EnsembleType::CoverBand, EnsembleType::RockBand, EnsembleType::PopBand => [
                Instrument::GuitarRhythm, Instrument::VoiceVocals, Instrument::Keyboard, Instrument::AltoSaxophone, Instrument::Trumpet,
            ],
            EnsembleType::Choir, EnsembleType::Other => [Instrument::VoiceVocals],
        };
    }

    /**
     * The section a main instrument belongs to, for section groups.
     */
    private function sectionFor(Instrument $instrument): ?string
    {
        return match ($instrument) {
            Instrument::Piccolo, Instrument::Flute, Instrument::AltoFlute, Instrument::Oboe, Instrument::Bassoon,
            Instrument::Clarinet, Instrument::EFlatClarinet, Instrument::BassClarinet, Instrument::Recorder => 'Woodwinds',
            Instrument::SopranoSaxophone, Instrument::AltoSaxophone, Instrument::TenorSaxophone,
            Instrument::BaritoneSaxophone, Instrument::BassSaxophone => 'Saxophones',
            Instrument::Trumpet, Instrument::Cornet, Instrument::Flugelhorn, Instrument::FrenchHorn, Instrument::Mellophone,
            Instrument::Trombone, Instrument::BassTrombone, Instrument::Euphonium, Instrument::BaritoneHorn,
            Instrument::Tuba, Instrument::Sousaphone => 'Brass',
            Instrument::Drums, Instrument::MalletPercussion, Instrument::Timpani, Instrument::Percussion => 'Percussion',
            Instrument::Violin, Instrument::Viola, Instrument::Cello, Instrument::DoubleBass, Instrument::Harp => 'Strings',
            Instrument::Piano, Instrument::Keyboard, Instrument::Organ, Instrument::GuitarLead, Instrument::GuitarRhythm,
            Instrument::BassGuitar, Instrument::Banjo, Instrument::Mandolin, Instrument::Ukulele, Instrument::Accordion,
            Instrument::Harpsichord => 'Rhythm section',
            Instrument::VoiceVocals => 'Singers',
            default => null,
        };
    }

    /**
     * Section groups (voice parts for a choir) and, for bigger ensembles, a
     * private committee. Guests stay out of them.
     *
     * @param  list<Membership>  $memberships
     * @return array<string, array{group: Group, ids: list<int>}>
     */
    private function seedGroups(Ensemble $ensemble, EnsembleType $type, array $memberships): array
    {
        $regulars = array_values(array_filter($memberships, fn (Membership $m) => $m->role !== Role::Guest));
        $sections = [];

        if ($type === EnsembleType::Choir) {
            $parts = ['Sopranos', 'Altos', 'Tenors', 'Basses'];

            foreach ($regulars as $i => $membership) {
                $sections[$parts[$i % 4]][] = $membership->id;
            }
        } else {
            foreach ($regulars as $membership) {
                $section = $membership->primary_instrument !== null ? $this->sectionFor($membership->primary_instrument) : null;

                if ($section !== null) {
                    $sections[$section][] = $membership->id;
                }
            }
        }

        $groups = [];

        foreach ($sections as $name => $ids) {
            if (count($ids) < 2 || count($ids) === count($regulars)) {
                continue;
            }

            $groups[$name] = $this->makeGroup($ensemble, $name, 'Everyone in the '.Str::lower($name).'.', true, $ids);
        }

        if (count($regulars) >= 10) {
            $leaders = array_filter($regulars, fn (Membership $m) => $m->role !== Role::Member);
            $helpers = array_slice(array_filter($regulars, fn (Membership $m) => $m->role === Role::Member), 0, random_int(2, 4));

            $groups['Committee'] = $this->makeGroup(
                $ensemble,
                'Committee',
                'Runs things behind the scenes: money, bookings and the end of year dinner.',
                false,
                array_map(fn (Membership $m) => $m->id, [...$leaders, ...$helpers]),
            );
        }

        return $groups;
    }

    /**
     * @param  list<int>  $ids
     * @return array{group: Group, ids: list<int>}
     */
    private function makeGroup(Ensemble $ensemble, string $name, string $description, bool $public, array $ids): array
    {
        $group = $ensemble->groups()->create([
            'name' => $name,
            'description' => $description,
            'is_public' => $public,
        ]);
        $group->memberships()->attach($ids);

        return ['group' => $group, 'ids' => $ids];
    }

    /**
     * Invitation history: accepted ones for people who joined this year,
     * a couple still waiting, and now and then one that timed out.
     *
     * @param  list<Membership>  $memberships
     */
    private function seedInvitations(Ensemble $ensemble, array $memberships): void
    {
        $inviter = $memberships[0]->user_id;
        $yearAgo = CarbonImmutable::now()->subYear()->toDateString();

        foreach ($memberships as $membership) {
            if ($this->joinedOn[$membership->id] < $yearAgo) {
                continue;
            }

            $sent = CarbonImmutable::parse($this->joinedOn[$membership->id])->subDays(random_int(1, 5));
            $this->invite($ensemble, $inviter, $membership->user->first_name, $membership->user->last_name, $membership->user->email, $membership->role, InvitationStatus::Accepted, $sent);
        }

        if (count($memberships) < 6) {
            return;
        }

        for ($i = random_int(0, 2); $i > 0; $i--) {
            $this->inviteNewPerson($ensemble, $inviter, CarbonImmutable::now()->subDays(random_int(0, 5)));
        }

        if ($this->chance(0.5)) {
            $this->inviteNewPerson($ensemble, $inviter, CarbonImmutable::now()->subDays(random_int(10, 40)));
        }
    }

    private function inviteNewPerson(Ensemble $ensemble, int $inviter, CarbonImmutable $sent): void
    {
        $first = $this->pick(self::FIRST_NAMES);
        $last = $this->pick(self::LAST_NAMES);

        $this->invite($ensemble, $inviter, $first, $last, $this->emailFor($first, $last), Role::Member, InvitationStatus::Pending, $sent);
    }

    private function invite(Ensemble $ensemble, int $inviter, string $first, string $last, string $email, Role $role, InvitationStatus $status, CarbonImmutable $sent): void
    {
        $invitation = $ensemble->invitations()->make([
            'invited_by' => $inviter,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'role' => $role,
            'status' => $status,
            'token' => Invitation::hashToken(Str::random(40)),
            'expires_at' => $sent->addDays(7),
        ]);
        $invitation->created_at = Carbon::instance($sent);
        $invitation->updated_at = Carbon::instance($sent);
        $invitation->save();
    }

    /**
     * A year of history and six months ahead: weekly rehearsals, a performance
     * most months, sectionals, committee meetings, an AGM and a couple of socials.
     *
     * @param  list<Membership>  $memberships
     * @param  array<string, array{group: Group, ids: list<int>}>  $groups
     */
    private function seedEvents(Ensemble $ensemble, EnsembleType $type, array $memberships, Group $allMembers, array $groups): void
    {
        $timezone = $ensemble->timezone;
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $from = $today->subMonths(self::MONTHS_BACK);
        $until = $today->addMonths(self::MONTHS_AHEAD);
        $regulars = array_filter($memberships, fn (Membership $m) => $m->role !== Role::Guest);
        $everyone = [$allMembers->id => array_values(array_map(fn (Membership $m) => $m->id, $regulars))];
        $guests = array_values(array_filter($memberships, fn (Membership $m) => $m->role === Role::Guest));
        $hall = (string) $ensemble->rehearsal_address;
        $town = $ensemble->town;

        // Weekly rehearsals on the ensemble's night, with a summer break.
        for ($day = $from->next(random_int(1, 4)); $day <= $until; $day = $day->addWeek()) {
            if ($this->summerBreak($day)) {
                continue;
            }

            $cancelled = $this->chance(0.03);

            $this->makeEvent($ensemble, $today, $everyone, [], [
                'date' => $day,
                'type' => EventType::Rehearsal,
                'title' => 'Rehearsal',
                'start_time' => '19:30',
                'finish_time' => '21:30',
                'place' => $hall,
                'status' => $cancelled ? EventStatus::Cancelled : EventStatus::Confirmed,
                'notes' => $cancelled ? 'The hall is booked for something else this week. See you next week!' : null,
            ]);
        }

        // A performance most months.
        for ($month = $from->startOfMonth(); $month <= $until; $month = $month->addMonth()) {
            if (! $this->chance(0.8)) {
                continue;
            }

            [$title, $date] = $this->performanceFor($type, $month, $town);

            if ($date < $from || $date > $until) {
                continue;
            }

            $startsAt = $this->chance(0.4) ? '19:30' : ($date->month === 4 ? '10:30' : '14:00');
            $start = CarbonImmutable::parse($date->toDateString().' '.$startsAt, $timezone);
            $status = match (true) {
                $this->chance(0.05) => EventStatus::Cancelled,
                $date > $today->addWeeks(8) && $this->chance(0.4) => EventStatus::Tbc,
                default => EventStatus::Confirmed,
            };
            $notes = match (true) {
                $status === EventStatus::Cancelled => 'Called off because of the weather. Sorry everyone.',
                $this->chance(0.5) => 'Please bring a stand and a peg for the music.',
                default => null,
            };
            $guestIds = array_values(array_map(
                fn (Membership $m) => $m->id,
                array_filter($guests, fn (Membership $m) => $this->joinedOn[$m->id] <= $date->toDateString()),
            ));

            $this->makeEvent($ensemble, $today, $everyone, $guestIds, [
                'date' => $date,
                'type' => EventType::Performance,
                'title' => $title,
                'arrive_time' => $start->subMinutes(45)->format('H:i'),
                'start_time' => $start->format('H:i'),
                'finish_time' => $start->addHours(2)->format('H:i'),
                'place' => $this->venueFor($town),
                'uniform' => $this->pick(self::UNIFORMS),
                'status' => $status,
                'notes' => $notes,
            ]);
        }

        // Sectionals every six weeks or so, on a Saturday morning, taking turns.
        $sections = [];

        foreach ($groups as $name => $group) {
            if ($name !== 'Committee' && count($group['ids']) >= 3) {
                $sections[] = $group;
            }
        }

        $turn = 0;

        for ($day = $from->next(CarbonImmutable::SATURDAY)->addWeeks(2); $sections !== [] && $day <= $until; $day = $day->addWeeks(6)) {
            $section = $sections[$turn++ % count($sections)];

            $this->makeEvent($ensemble, $today, [$section['group']->id => $section['ids']], [], [
                'date' => $day,
                'type' => EventType::Rehearsal,
                'title' => $section['group']->name.' sectional',
                'start_time' => '10:00',
                'finish_time' => '12:00',
                'place' => $hall,
            ]);
        }

        // Committee meetings every second month.
        if (isset($groups['Committee'])) {
            $committee = [$groups['Committee']['group']->id => $groups['Committee']['ids']];

            for ($month = $from->startOfMonth(); $month <= $until; $month = $month->addMonths(2)) {
                $day = $month->next(CarbonImmutable::TUESDAY);

                if ($day >= $from && $day <= $until) {
                    $this->makeEvent($ensemble, $today, $committee, [], [
                        'date' => $day,
                        'type' => EventType::Meeting,
                        'title' => 'Committee meeting',
                        'start_time' => '19:00',
                        'finish_time' => '20:30',
                        'place' => $hall,
                        'notes' => 'Agenda to come by email.',
                    ]);
                }
            }
        }

        // The AGM and a couple of socials, for everyone.
        $yearly = [
            [8, 'Annual general meeting', EventType::Meeting, '19:00', $hall],
            [6, 'Trivia night', EventType::Social, '19:00', "{$town} RSL"],
            [12, 'End of year dinner', EventType::Social, '18:30', "{$town} RSL"],
        ];

        foreach ($yearly as [$monthNumber, $title, $eventType, $time, $place]) {
            foreach (range($from->year, $until->year) as $year) {
                $day = $from->setDate($year, $monthNumber, 1)->next(CarbonImmutable::FRIDAY);

                if ($day >= $from && $day <= $until) {
                    $this->makeEvent($ensemble, $today, $everyone, [], [
                        'date' => $day,
                        'type' => $eventType,
                        'title' => $title,
                        'start_time' => $time,
                        'place' => $place,
                    ]);
                }
            }
        }
    }

    private function summerBreak(CarbonImmutable $day): bool
    {
        return ($day->month === 12 && $day->day >= 20) || ($day->month === 1 && $day->day <= 20);
    }

    /**
     * @return array{0: string, 1: CarbonImmutable}
     */
    private function performanceFor(EnsembleType $type, CarbonImmutable $month, string $town): array
    {
        $weekend = $month->addDays(random_int(0, 20))->next($this->chance(0.7) ? CarbonImmutable::SATURDAY : CarbonImmutable::SUNDAY);
        $gigs = in_array($type, [EnsembleType::CoverBand, EnsembleType::RockBand, EnsembleType::PopBand, EnsembleType::JazzBand], true);

        return match (true) {
            $month->month === 4 && ! $gigs => ['ANZAC Day service', $month->setDay(25)],
            $month->month === 1 && ! $gigs => ['Australia Day in the park', $month->setDay(26)],
            $month->month === 12 => [$this->pick(['Christmas concert', 'Carols by Candlelight']), $month->setDay(random_int(5, 15))],
            $gigs => [$this->pick(["Gig at the {$town} Hotel", 'Wedding reception', '50th birthday party', 'Winery afternoon', 'Pub night']), $weekend],
            $type === EnsembleType::Choir => [$this->pick(['Choral evening', 'Sing at the nursing home', 'Spring concert', 'Market day singing']), $weekend],
            default => [$this->pick(['Twilight concert in the park', 'Community fair', 'Spring concert', 'Autumn concert', 'Winter warmer concert', 'Hospital fundraiser', 'Market day', 'Combined bands concert']), $weekend],
        };
    }

    private function venueFor(string $town): string
    {
        return $this->pick([
            "{$town} Town Hall",
            "{$town} Botanic Gardens rotunda",
            "St Mary's Church, {$town}",
            "{$town} Performing Arts Centre",
            "{$town} Library forecourt",
            "{$town} Showgrounds",
        ]);
    }

    /**
     * Make one event, then everyone's answers and, once it has happened, who came.
     *
     * @param  array<int, list<int>>  $groupMembers  Group id => membership ids in it.
     * @param  list<int>  $direct  Membership ids added on their own.
     * @param  array{date: CarbonImmutable, type: EventType, title: string, start_time: string, place: string, finish_time?: string, arrive_time?: string, uniform?: string, status?: EventStatus, notes?: string|null}  $details
     */
    private function makeEvent(Ensemble $ensemble, CarbonImmutable $today, array $groupMembers, array $direct, array $details): void
    {
        $date = $details['date'];
        $status = $details['status'] ?? EventStatus::Confirmed;
        $created = CarbonImmutable::parse(min($date->subDays(random_int(14, 60))->toDateString(), $today->toDateString()));

        $event = new Event([
            ...$details,
            'date' => $date->toDateString(),
            'status' => $status,
        ]);
        $event->ensemble()->associate($ensemble);
        $event->created_at = Carbon::instance($created);
        $event->updated_at = Carbon::instance($created);
        $event->save();

        DB::table('event_group')->insert($this->links($event, 'group_id', array_keys($groupMembers)));

        if ($direct !== []) {
            DB::table('event_membership')->insert($this->links($event, 'membership_id', $direct));
        }

        $day = $date->toDateString();
        $invited = array_filter(
            array_unique([...array_merge(...array_values($groupMembers)), ...$direct]),
            fn (int $id) => $this->joinedOn[$id] <= $day,
        );

        $daysAway = (int) $today->diffInDays($date, false);
        $answerChance = match (true) {
            $daysAway < 0 => $status === EventStatus::Cancelled ? 0.5 : 0.85,
            $daysAway <= 14 => 0.7,
            $daysAway <= 60 => 0.4,
            default => 0.12,
        };
        $ticked = $daysAway < 0 && $status !== EventStatus::Cancelled && $this->chance(0.93);

        $answers = [];
        $came = [];

        foreach ($invited as $id) {
            $keen = min(0.98, $this->keenness[$id] + ($details['type'] === EventType::Performance ? 0.05 : 0));
            $answer = null;

            if ($this->chance($answerChance)) {
                $answer = $this->chance($keen) ? EventAnswer::Yes : EventAnswer::No;
                $answeredOn = $daysAway < 0 ? $date->subDays(random_int(1, 14)) : $today->subDays(random_int(0, 10));
                $answeredAt = ($answeredOn < $created ? $created : $answeredOn)->toDateTimeString();

                $answers[] = [
                    'event_id' => $event->id,
                    'membership_id' => $id,
                    'answer' => $answer->value,
                    'created_at' => $answeredAt,
                    'updated_at' => $answeredAt,
                ];
            }

            $cameChance = match ($answer) {
                EventAnswer::Yes => 0.93,
                EventAnswer::No => 0.03,
                null => $keen * 0.5,
            };

            if ($ticked && $this->chance($cameChance)) {
                $tickedAt = $date->addDay()->toDateTimeString();

                $came[] = [
                    'event_id' => $event->id,
                    'membership_id' => $id,
                    'created_at' => $tickedAt,
                    'updated_at' => $tickedAt,
                ];
            }
        }

        foreach (array_chunk($answers, 500) as $chunk) {
            DB::table('event_answers')->insert($chunk);
        }

        foreach (array_chunk($came, 500) as $chunk) {
            DB::table('event_attendances')->insert($chunk);
        }
    }

    /**
     * Rows that link an event to groups or people.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function links(Event $event, string $column, array $ids): array
    {
        return array_map(fn (int $id) => [
            'event_id' => $event->id,
            $column => $id,
            'created_at' => $event->created_at,
            'updated_at' => $event->created_at,
        ], $ids);
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[array_rand($items)];
    }

    private function chance(float $probability): bool
    {
        return random_int(1, 10000) <= (int) round($probability * 10000);
    }
}
