<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    public function view(User $user, Business $business): bool
    {
        return $this->sameBusiness($user, $business);
    }

    public function update(User $user, Business $business): bool
    {
        return $this->sameBusiness($user, $business) && $user->can('settings.manage');
    }

    public function manageBranches(User $user, Business $business): bool
    {
        return $this->sameBusiness($user, $business) && $user->can('settings.manage');
    }

    public function viewAudit(User $user, Business $business): bool
    {
        return $this->sameBusiness($user, $business) && $user->can('audit.view');
    }

    private function sameBusiness(User $user, Business $business): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && (int) $user->business_id === (int) $business->id;
    }
}
