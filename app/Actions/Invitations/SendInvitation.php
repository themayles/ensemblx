<?php

namespace App\Actions\Invitations;

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitedToEnsemble;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class SendInvitation
{
    /**
     * Create an invitation and email its link. Any earlier invitation for
     * the same email and ensemble is replaced, so only the newest link works.
     * Only a Guest invitation keeps an access until date.
     */
    public function send(Ensemble $ensemble, User $inviter, string $name, string $email, SecLevel $seclevel, ?CarbonInterface $accessUntil = null): Invitation
    {
        $token = Str::random(40);

        $ensemble->invitations()->where('email', $email)->delete();

        $invitation = $ensemble->invitations()->create([
            'invited_by' => $inviter->id,
            'name' => $name,
            'email' => $email,
            'seclevel' => $seclevel,
            'access_until' => $seclevel === SecLevel::Guest ? $accessUntil?->toDateString() : null,
            'token' => Invitation::hashToken($token),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ]);

        Notification::route('mail', $email)
            ->notify(new InvitedToEnsemble($invitation, $token));

        return $invitation;
    }
}
