<?php

namespace App\Policies;

use App\Models\Persona;
use App\Models\User;

class PersonaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tokenCan('personas:read');
    }

    public function view(User $user, Persona $persona): bool
    {
        return $user->tokenCan('personas:read');
    }

    public function create(User $user): bool
    {
        return $user->tokenCan('personas:write');
    }

    public function update(User $user, Persona $persona): bool
    {
        return $user->tokenCan('personas:write');
    }

    public function delete(User $user, Persona $persona): bool
    {
        return $user->tokenCan('personas:write');
    }
}
