<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function view(User $user, User $subject): bool
    {
        return $user->id === $subject->id || $user->hasPermission('user.manage');
    }

    public function update(User $user, User $subject): bool
    {
        return $user->id === $subject->id || $user->hasPermission('user.manage');
    }
}
