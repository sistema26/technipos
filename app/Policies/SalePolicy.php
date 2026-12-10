<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('sales.view');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->sameBusiness($user, $sale) && $user->can('sales.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && $user->can('sales.create');
    }

    public function applyDiscount(User $user): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && $user->can('sales.discount');
    }

    public function void(User $user, Sale $sale): bool
    {
        return $this->sameBusiness($user, $sale)
            && $user->can('sales.void')
            && $sale->status === Sale::STATUS_CONFIRMED;
    }

    public function returnSale(User $user, Sale $sale): bool
    {
        return $this->sameBusiness($user, $sale)
            && $user->can('sales.return')
            && $sale->status === Sale::STATUS_CONFIRMED;
    }

    public function delete(User $user, Sale $sale): bool
    {
        return false;
    }

    private function sameBusiness(User $user, Sale $sale): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && (int) $user->business_id === (int) $sale->business_id;
    }
}
