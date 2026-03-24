<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class OrderPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        // Allow anyone to view their own list of orders
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Order $order): bool
    {
        return $user->id === $order->user_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        // Any authenticated user can create an order
        return true;
    }

    /**
     * Determine whether the user can update the model.
     * This is the method that fixes the "unauthorized" error.
     */
    public function update(User $user, Order $order): bool
    {
        // A user can update (e.g., proceed to checkout) their own order.
        return $user->id === $order->user_id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Order $order): bool
    {
        // Example: only allow deleting orders in 'draft' state
        return $user->id === $order->user_id && $order->status->toDatabase() === 'draft';
    }
}
