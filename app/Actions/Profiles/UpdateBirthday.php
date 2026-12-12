<?php

namespace App\Actions\Profiles;

use App\Models\User;

class UpdateBirthday
{
    /**
     * Save (or clear, with nulls) a person's birthday: a day and a month, never a year.
     * It is one birthday for the person, the same in every ensemble.
     */
    public function update(User $user, ?int $day, ?int $month): void
    {
        if ($day === null || $month === null) {
            $day = $month = null;
        }

        $old = ['birthday_day' => $user->birthday_day, 'birthday_month' => $user->birthday_month];
        $new = ['birthday_day' => $day, 'birthday_month' => $month];

        if ($old === $new) {
            return;
        }

        $user->forceFill($new)->save();

        activity('profiles')
            ->performedOn($user)
            ->causedBy($user)
            ->event('updated')
            ->withProperties(['old' => $old, 'attributes' => $new])
            ->log($day === null ? 'Removed their birthday' : 'Changed their birthday');
    }
}
