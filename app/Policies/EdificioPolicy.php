<?php

namespace App\Policies;

use App\Models\Edificio;
use App\Models\User;

class EdificioPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tokenCan('edificios:read');
    }

    public function view(User $user, Edificio $edificio): bool
    {
        return $user->tokenCan('edificios:read');
    }

    public function create(User $user): bool
    {
        return $user->tokenCan('edificios:write');
    }

    public function update(User $user, Edificio $edificio): bool
    {
        return $user->tokenCan('edificios:write');
    }

    public function delete(User $user, Edificio $edificio): bool
    {
        return $user->tokenCan('edificios:write');
    }
}
