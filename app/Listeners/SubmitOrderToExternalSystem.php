<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Jobs\SubmitOrderToApparelMagicJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Listens for the OrderPaid event and dispatches a job
 * to submit the order to an external system (ApparelMagic).
 *
 * Implements ShouldQueue to run asynchronously.
 */
class SubmitOrderToExternalSystem implements ShouldQueue
{
    use InteractsWithQueue;

    public function handle(OrderPaid $event): void
    {
        SubmitOrderToApparelMagicJob::dispatch($event->order->id);
    }
}
