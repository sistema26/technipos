<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;

class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('purchases.view');
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $this->sameBusiness($user, $purchase) && $user->can('purchases.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && $user->can('purchases.create');
    }

    public function update(User $user, Purchase $purchase): bool
    {
        return $this->sameBusiness($user, $purchase)
            && $user->can('purchases.create')
            && $purchase->status === Purchase::STATUS_PENDING;
    }

    public function receive(User $user, Purchase $purchase): bool
    {
        return $this->sameBusiness($user, $purchase)
            && $user->can('purchases.receive')
            && $purchase->status === Purchase::STATUS_PENDING;
    }

    public function cancel(User $user, Purchase $purchase): bool
    {
        return $this->sameBusiness($user, $purchase)
            && $user->can('purchases.create')
            && $purchase->status === Purchase::STATUS_PENDING;
    }

    public function delete(User $user, Purchase $purchase): bool
    {
        return false;
    }

    private function sameBusiness(User $user, Purchase $purchase): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && (int) $user->business_id === (int) $purchase->business_id;
    }
}
