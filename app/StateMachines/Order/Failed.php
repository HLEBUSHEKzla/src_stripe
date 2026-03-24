<?php

namespace App\StateMachines\Order;

class Failed extends OrderState
{
    public function allowedTransitions(): array
    {
        // No transitions are allowed from a failed state.
        // A new order should be created for another attempt.
        return [];
    }
}
