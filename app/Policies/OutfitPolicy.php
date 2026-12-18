<?php

namespace App\Policies;

use App\Models\Outfit;
use App\Models\User;

class OutfitPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Outfit $outfit): bool
    {
        return $user->id === $outfit->user_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Outfit $outfit): bool
    {
        return $user->id === $outfit->user_id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Outfit $outfit): bool
    {
        return $user->id === $outfit->user_id;
    }
}
