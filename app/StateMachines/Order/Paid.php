<?php

namespace App\StateMachines\Order;

class Paid extends OrderState
{
    public function allowedTransitions(): array
    {
        // From a paid state, an order can be submitted to the external system or fail during that process.
        // It cannot go back to Draft.
        return [Submitted::class, Failed::class];
    }

    // Transition logic, e.g., fromPaidToSubmitted(string $externalId), can be added here.
}

/**
 * Represents an order that has been successfully submitted to the external system.
 */
class Submitted extends OrderState {
    public function allowedTransitions(): array
    {
        // e.g., could transition to a 'Completed' state.
        return [Failed::class];
    }
}
