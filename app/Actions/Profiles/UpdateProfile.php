<?php

namespace App\Actions\Profiles;

use App\Enums\Instrument;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateProfile
{
    /**
     * Save a person's profile for one ensemble, or copy it to every ensemble they are in.
     * Copying is a one off: the profiles are not linked afterwards.
     *
     * @param  array{phone: ?string, town: ?string, fun_fact: ?string}  $values
     * @param  list<Instrument>|null  $instruments  null leaves the instruments as they are
     */
    public function update(
        User $user,
        Membership $membership,
        array $values,
        bool $everywhere = false,
        ?array $instruments = null,
        ?Instrument $primary = null,
        ?string $instrumentOther = null,
    ): void {
        $values = array_map(fn (?string $value) => filled($value) ? trim($value) : null, $values);

        if ($instruments !== null) {
            // Keep them in the order of the list, so the fallback below is predictable.
            $instruments = array_values(array_filter(Instrument::cases(), fn (Instrument $i) => in_array($i, $instruments, true)));

            // The main instrument has to be one they play. With only one, that is the main one.
            // Otherwise it falls back to the first one in the list.
            if ($primary === null || ! in_array($primary, $instruments, true)) {
                $primary = $instruments[0] ?? null;
            }

            $values['primary_instrument'] = $primary?->value;
            $values['instrument_other'] = in_array(Instrument::Other, $instruments, true) && filled($instrumentOther)
                ? trim((string) $instrumentOther)
                : null;
        }

        $memberships = $everywhere
            ? Membership::where('user_id', $user->id)->orderBy('id')->get()
            : collect([$membership]);

        DB::transaction(function () use ($user, $memberships, $values, $instruments) {
            foreach ($memberships as $each) {
                $each->fill($values);

                $changes = $each->getDirty();
                $before = array_intersect_key($each->getRawOriginal(), $changes);
                $after = $each->getAttributes();

                if ($instruments !== null) {
                    $old = $each->instruments()->pluck('instrument')->map(fn ($i) => $i instanceof Instrument ? $i->value : $i)->sort()->values()->all();
                    $new = collect($instruments)->map(fn (Instrument $i) => $i->value)->sort()->values()->all();

                    if ($old !== $new) {
                        $each->instruments()->delete();
                        $each->instruments()->createMany(array_map(fn (string $value) => ['instrument' => $value], $new));

                        $changes['instruments'] = true;
                        $before['instruments'] = $old;
                        $after['instruments'] = $new;
                    }
                }

                if ($changes === []) {
                    continue;
                }

                $each->save();

                activity('profiles')
                    ->performedOn($each)
                    ->causedBy($user)
                    ->event('updated')
                    ->withProperties([
                        'ensemble_id' => $each->ensemble_id,
                        'old' => $before,
                        'attributes' => array_intersect_key($after, $changes),
                    ])
                    ->log('Changed their profile');
            }
        });
    }
}
