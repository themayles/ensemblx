<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The super admin's wording for one profile sentence, such as the intro.
 *
 * @property int $id
 * @property string $key
 * @property list<string> $phrases
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'phrases'])]
class ProfilePhrase extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phrases' => 'array',
        ];
    }
}
