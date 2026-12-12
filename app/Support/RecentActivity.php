<?php

namespace App\Support;

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The friendly things that happened lately in all of a person's bands, for Home.
 *
 * Only harmless news is shown, and only what a plain member would see: someone
 * joined, a new event, a quote added, someone said yes. Events count only if they
 * are for this person (through their groups or added on their own), even for admins,
 * so nothing from a private group leaks out. Guests joining are left out.
 */
class RecentActivity
{
    /**
     * How far back to look.
     */
    public const DAYS = 14;

    /**
     * How many lines to show at most.
     */
    public const LIMIT = 8;

    /**
     * The newest lines first.
     *
     * @return Collection<int, array{when: CarbonInterface, ensemble: Ensemble, name: string, photo: ?string, text: string}>
     */
    public static function for(User $user): Collection
    {
        $since = now()->subDays(self::DAYS);

        return $user->openEnsembles()
            ->flatMap(function (Ensemble $ensemble) use ($user, $since) {
                /** @var Membership $mine */
                $mine = $ensemble->getRelation('membership');
                $mine->setRelation('ensemble', $ensemble);

                return collect()
                    ->merge(self::joined($ensemble, $user, $since))
                    ->merge(self::newEvents($mine, $since))
                    ->merge(self::quotes($ensemble, $since))
                    ->merge(self::saidYes($mine, $since));
            })
            ->sortByDesc(fn (array $line) => $line['when']->getTimestamp())
            ->take(self::LIMIT)
            ->values();
    }

    /**
     * People who joined, other than guests and the viewer.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function joined(Ensemble $ensemble, User $user, CarbonInterface $since): Collection
    {
        return Membership::query()
            ->with('user')
            ->where('ensemble_id', $ensemble->id)
            ->where('user_id', '!=', $user->id)
            ->where('role', '!=', Role::Guest->value)
            ->where('created_at', '>=', $since)
            ->get()
            ->map(fn (Membership $membership) => self::line(
                Carbon::parse($membership->getRawOriginal('created_at')),
                $ensemble,
                $membership,
                __(':name joined :band.', ['name' => $membership->user->name, 'band' => $ensemble->name]),
            ));
    }

    /**
     * New events that are for the viewer. Cancelled ones are left out.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function newEvents(Membership $mine, CarbonInterface $since): Collection
    {
        return Event::forMembership($mine)
            ->where('status', '!=', EventStatus::Cancelled->value)
            ->where('created_at', '>=', $since)
            ->get()
            ->map(fn (Event $event) => self::line(
                $event->created_at,
                $mine->ensemble,
                null,
                __('New event: :title, :date.', ['title' => $event->title, 'date' => Display::date($event->date)]),
            ));
    }

    /**
     * Quotes added.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function quotes(Ensemble $ensemble, CarbonInterface $since): Collection
    {
        return Quote::query()
            ->with('author')
            ->where('ensemble_id', $ensemble->id)
            ->where('created_at', '>=', $since)
            ->get()
            ->map(function (Quote $quote) use ($ensemble) {
                $membership = $quote->author ? $quote->author->membershipOf($ensemble) : null;

                return self::line(
                    $quote->created_at,
                    $ensemble,
                    $membership,
                    $quote->author
                        ? __(':name added a quote from :speaker.', ['name' => $quote->author->name, 'speaker' => $quote->speakerName()])
                        : __('A quote from :speaker was added.', ['speaker' => $quote->speakerName()]),
                );
            });
    }

    /**
     * Yes answers to events that are for the viewer.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function saidYes(Membership $mine, CarbonInterface $since): Collection
    {
        $eventIds = Event::forMembership($mine)
            ->where('status', '!=', EventStatus::Cancelled->value)
            ->pluck('id');

        return EventReply::query()
            ->with(['event', 'membership.user'])
            ->whereIn('event_id', $eventIds)
            ->where('answer', EventAnswer::Yes->value)
            ->where('updated_at', '>=', $since)
            ->get()
            ->map(fn (EventReply $reply) => self::line(
                $reply->updated_at,
                $mine->ensemble,
                $reply->membership,
                __(':name is coming to :event.', ['name' => $reply->membership->user->name, 'event' => $reply->event->title]),
            ));
    }

    /**
     * @return array{when: CarbonInterface, ensemble: Ensemble, name: string, photo: ?string, text: string}
     */
    private static function line(CarbonInterface $when, Ensemble $ensemble, ?Membership $membership, string $text): array
    {
        return [
            'when' => $when,
            'ensemble' => $ensemble,
            'name' => $membership?->user?->name ?? $ensemble->name,
            'photo' => $membership?->photoUrl(),
            'text' => $text,
        ];
    }
}
