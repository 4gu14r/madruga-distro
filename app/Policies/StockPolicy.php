<?php

namespace App\Policies;

use Illuminate\Auth\Access\Response;
use App\Models\Stock;
use App\Models\User;

class StockPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('stock.action.list');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Stock $stock): bool
    {
        return $user->hasPermissionTo('stock.action.list');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('stock.action.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Stock $stock): bool
    {
        return $user->hasPermissionTo('stock.action.edit');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ?Stock $stock = null): bool
    {
        return $user->hasPermissionTo('stock.action.delete');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Stock $stock): bool
    {
        return $user->hasPermissionTo('stock.action.edit');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Stock $stock): bool
    {
        return $user->hasPermissionTo('stock.action.delete');
    }
}