<?php

namespace App\Models;

use App\Enums\EnsembleType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The word the super admin picked for one type of ensemble, such as "band".
 *
 * @property int $id
 * @property EnsembleType $type
 * @property string $word
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['type', 'word'])]
class EnsembleTypeWord extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EnsembleType::class,
        ];
    }
}
