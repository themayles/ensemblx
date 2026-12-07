<?php

namespace App\Actions\Ensembles;

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;

class CreateEnsemble
{
    /**
     * Create an ensemble with the given user as its first admin.
     */
    public function create(User $user, string $name): Ensemble
    {
        $ensemble = Ensemble::create(['name' => $name]);

        $ensemble->addMember($user, SecLevel::Admin);

        return $ensemble;
    }
}
