<?php

namespace App\Support;

use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Birthdays are a day and a month only. These work out when the next one is.
 */
class Birthdays
{
    /**
     * The months, for picking a birthday: 1 => January and so on.
     *
     * @return array<int, string>
     */
    public static function months(): array
    {
        $months = [];

        foreach (range(1, 12) as $month) {
            $months[$month] = CarbonImmutable::create(2000, $month, 1)->format('F');
        }

        return $months;
    }

    /**
     * Whether a day can be a birthday in that month. 29 February counts.
     */
    public static function isValid(int $day, int $month): bool
    {
        return $month >= 1 && $month <= 12 && checkdate($month, $day, 2000);
    }

    /**
     * A birthday as people say it, such as "19 December".
     */
    public static function label(int $day, int $month): string
    {
        return $day.' '.self::months()[$month];
    }

    /**
     * The birthday in a given year, at the start of the day in the time zone given.
     * 29 February falls on 28 February when the year has no 29th.
     */
    public static function inYear(int $day, int $month, int $year, string $timezone = 'UTC'): CarbonImmutable
    {
        if ($month === 2 && $day === 29 && ! checkdate(2, 29, $year)) {
            $day = 28;
        }

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, $timezone);
    }

    /**
     * The next birthday on or after today.
     */
    public static function next(int $day, int $month, CarbonImmutable $today): CarbonImmutable
    {
        $today = $today->startOfDay();
        $timezone = $today->getTimezone()->getName();
        $date = self::inYear($day, $month, $today->year, $timezone);

        return $date->lt($today) ? self::inYear($day, $month, $today->year + 1, $timezone) : $date;
    }

    /**
     * Birthdays of people in any of this person's ensembles, from today up to their
     * number of days ahead, soonest first. Someone in more than one of those ensembles
     * is listed once, with each ensemble. Guests whose last day has passed are left out,
     * and so are people who hid their birthday, though you always see your own.
     * Give an ensemble to look at that band only.
     *
     * @return Collection<int, array{user: User, membership: Membership, date: CarbonImmutable, days: int, ensembles: list<Ensemble>}>
     */
    public static function upcoming(User $viewer, ?Ensemble $only = null): Collection
    {
        /** @var array<int, array{user: User, membership: Membership, date: CarbonImmutable, days: int, ensembles: list<Ensemble>}> $found */
        $found = [];

        foreach ($viewer->openEnsembles($only) as $ensemble) {
            $today = CarbonImmutable::now($ensemble->timezone)->startOfDay();
            $until = $today->addDays($viewer->upcoming_days);

            foreach (self::withBirthdays($ensemble, $viewer) as $membership) {
                $user = $membership->user;
                $date = self::next((int) $user->birthday_day, (int) $user->birthday_month, $today);

                if ($date->gt($until)) {
                    continue;
                }

                if (isset($found[$user->id])) {
                    $found[$user->id]['ensembles'][] = $ensemble;

                    continue;
                }

                $found[$user->id] = [
                    'user' => $user,
                    'membership' => $membership,
                    'date' => $date,
                    'days' => (int) $today->diffInDays($date),
                    'ensembles' => [$ensemble],
                ];
            }
        }

        return collect(array_values($found))
            ->sortBy(fn (array $row) => sprintf('%03d %s %s', $row['days'], $row['user']->first_name, $row['user']->last_name))
            ->values();
    }

    /**
     * Everyone in the ensemble who added a birthday, in calendar order from January.
     * Guests whose last day has passed, and people who hid their birthday, are left out.
     *
     * @return Collection<int, Membership>
     */
    public static function forEnsemble(Ensemble $ensemble): Collection
    {
        return self::withBirthdays($ensemble)
            ->sortBy(fn (Membership $membership) => sprintf(
                '%02d %02d %s %s',
                $membership->user->birthday_month,
                $membership->user->birthday_day,
                $membership->user->first_name,
                $membership->user->last_name,
            ))
            ->values();
    }

    /**
     * The ensemble's memberships whose person added a birthday and lets others see it,
     * without guests whose last day has passed. The viewer, if given, always sees their own.
     *
     * @return Collection<int, Membership>
     */
    private static function withBirthdays(Ensemble $ensemble, ?User $viewer = null): Collection
    {
        return Membership::query()
            ->where('ensemble_id', $ensemble->id)
            ->whereHas('user', fn (Builder $query) => $query
                ->whereNotNull('birthday_day')
                ->whereNotNull('birthday_month')
                ->where(fn (Builder $query) => $query
                    ->where('hide_birthday', false)
                    ->when($viewer, fn (Builder $query) => $query->orWhere('users.id', $viewer->id))))
            ->with('user')
            ->get()
            ->reject(fn (Membership $membership) => $membership->hasEnded($ensemble->timezone))
            ->values();
    }
}
