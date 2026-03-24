<?php

namespace App\Providers;

use App\Events\OrderPaid;
use App\Listeners\SubmitOrderToExternalSystem;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        OrderPaid::class => [
            SubmitOrderToExternalSystem::class,
            // Add other listeners here to react to a paid order.
            // e.g., \App\Listeners\SendOrderConfirmationEmail::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }
}
