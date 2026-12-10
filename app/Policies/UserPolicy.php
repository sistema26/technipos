<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->can('users.manage');
    }

    public function view(User $actor, User $target): bool
    {
        if (! $actor->is_active) {
            return false;
        }

        if ((int) $actor->id === (int) $target->id) {
            return true;
        }

        return $this->sameBusiness($actor, $target) && $actor->can('users.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->is_active
            && $actor->business_id !== null
            && $actor->can('users.manage');
    }

    public function update(User $actor, User $target): bool
    {
        return $this->sameBusiness($actor, $target) && $actor->can('users.manage');
    }

    public function toggleActive(User $actor, User $target): bool
    {
        return (int) $actor->id !== (int) $target->id
            && $this->sameBusiness($actor, $target)
            && $actor->can('users.manage');
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $this->sameBusiness($actor, $target) && $actor->can('users.manage');
    }

    public function updateAppearance(User $actor, User $target): bool
    {
        return $actor->is_active && (int) $actor->id === (int) $target->id;
    }

    public function delete(User $actor, User $target): bool
    {
        return false;
    }

    private function sameBusiness(User $actor, User $target): bool
    {
        return $actor->is_active
            && $actor->business_id !== null
            && (int) $actor->business_id === (int) $target->business_id;
    }
}
