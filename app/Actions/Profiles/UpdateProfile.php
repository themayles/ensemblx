<?php

namespace App\Actions\Profiles;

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
     */
    public function update(User $user, Membership $membership, array $values, bool $everywhere = false): void
    {
        $values = array_map(fn (?string $value) => filled($value) ? trim($value) : null, $values);

        $memberships = $everywhere
            ? Membership::where('user_id', $user->id)->orderBy('id')->get()
            : collect([$membership]);

        DB::transaction(function () use ($user, $memberships, $values) {
            foreach ($memberships as $each) {
                $each->fill($values);

                $changes = $each->getDirty();

                if ($changes === []) {
                    continue;
                }

                $before = array_intersect_key($each->getRawOriginal(), $changes);

                $each->save();

                activity('profiles')
                    ->performedOn($each)
                    ->causedBy($user)
                    ->event('updated')
                    ->withProperties([
                        'ensemble_id' => $each->ensemble_id,
                        'old' => $before,
                        'attributes' => $each->only(array_keys($changes)),
                    ])
                    ->log('Changed their profile');
            }
        });
    }
}
