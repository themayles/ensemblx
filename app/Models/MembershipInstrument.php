<?php

namespace App\Models;

use App\Enums\Instrument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One instrument someone plays in one ensemble.
 *
 * @property int $id
 * @property int $membership_id
 * @property Instrument $instrument
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MembershipInstrument extends Model
{
    protected $table = 'membership_instrument';

    protected $fillable = ['instrument'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'instrument' => Instrument::class,
        ];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
