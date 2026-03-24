<?php

namespace App\StateMachines\Order;

use App\Events\OrderPaid;

class Draft extends OrderState
{
    public function allowedTransitions(): array
    {
        return [Paid::class, Failed::class];
    }

    /**
     * Logic for transitioning from Draft to Paid.
     * @param string $paymentIntentId The Stripe Payment Intent ID.
     */
    protected function fromDraftToPaid(string $paymentIntentId): void
    {
        $this->order->payment_status = 'paid';
        $this->order->paid_at = now();
        $this->order->stripe_payment_intent_id = $paymentIntentId;

        // Dispatch an event to notify other parts of the system.
        // This is a key part of the decoupled architecture.
        OrderPaid::dispatch($this->order);
    }

    /**
     * Logic for transitioning from Draft to Failed.
     * @param string $reason The failure reason.
     */
    protected function fromDraftToFailed(string $reason): void
    {
        $this->order->payment_status = 'failed';
        $this->order->error_message = $reason;
    }
}
