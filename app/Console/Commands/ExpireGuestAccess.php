<?php

namespace App\Console\Commands;

use App\Enums\SecLevel;
use App\Models\Membership;
use Illuminate\Console\Command;

/**
 * Makes Guests inactive once their access until date has passed. Access
 * checks already treat them as inactive from that moment; this records it,
 * so the Guest shows as inactive and an admin can reactivate them later.
 */
class ExpireGuestAccess extends Command
{
    /**
     * @var string
     */
    protected $signature = 'guests:expire';

    /**
     * @var string
     */
    protected $description = 'Make Guests inactive once their access until date has passed';

    public function handle(): int
    {
        $count = Membership::query()
            ->where('seclevel', SecLevel::Guest->value)
            ->where('is_active', true)
            ->whereNotNull('access_until')
            ->whereDate('access_until', '<', today())
            ->update(['is_active' => false]);

        $this->info("{$count} guest membership(s) made inactive.");

        return self::SUCCESS;
    }
}
