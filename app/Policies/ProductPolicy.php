<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('products.view');
    }

    public function view(User $user, Product $product): bool
    {
        return $this->sameBusiness($user, $product) && $user->can('products.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && $user->can('products.create');
    }

    public function update(User $user, Product $product): bool
    {
        return $this->sameBusiness($user, $product) && $user->can('products.edit');
    }

    public function updatePrice(User $user, Product $product): bool
    {
        return $this->sameBusiness($user, $product) && $user->can('products.edit_price');
    }

    public function adjustInventory(User $user, Product $product): bool
    {
        return $this->sameBusiness($user, $product) && $user->can('inventory.adjust');
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->sameBusiness($user, $product) && $user->can('products.edit');
    }

    private function sameBusiness(User $user, Product $product): bool
    {
        return $user->is_active
            && $user->business_id !== null
            && (int) $user->business_id === (int) $product->business_id;
    }
}
