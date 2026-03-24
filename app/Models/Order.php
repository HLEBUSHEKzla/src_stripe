<?php

namespace App\Models;

use App\StateMachines\Order\OrderState;
use App\StateMachines\Order\Draft;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use InvalidArgumentException;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'plan_id', 'status', 'payment_status', 'currency', 'total_amount',
        'stripe_payment_intent_id', 'stripe_latest_event_id', 'paid_at',
        'am_order_id', 'am_submitted_at', 'error_code', 'error_message', 'payload_snapshot'
    ];

    protected $casts = [
        'payload_snapshot' => 'array',
        'paid_at' => 'datetime',
        'am_submitted_at' => 'datetime',
        'total_amount' => 'decimal:2',
        'status' => OrderState::class,
    ];

    /**
     * Set the default state for new orders.
     * The value here MUST be the same as what's stored in the database.
     */
    protected $attributes = [
        'status' => 'draft', // FIX: Use the simple string value, not the class constant.
        'payment_status' => 'unpaid',
    ];

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events()
    {
        return $this->hasMany(OrderEvent::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Transitions the order to a new state.
     *
     * @param string $newStateClass The class of the new state (e.g., Paid::class).
     * @param mixed ...$args Additional arguments required for the transition.
     * @return self
     */
    public function transitionTo(string $newStateClass, ...$args): self
    {
        if (!is_subclass_of($newStateClass, OrderState::class)) {
            throw new InvalidArgumentException("The class {$newStateClass} is not a valid OrderState.");
        }

        $this->status->transitionTo($newStateClass, ...$args);

        return $this;
    }

    /**
     * Logs a new event related to the order.
     */
    public function logEvent(string $type, array $payload = []): void
    {
        $this->events()->create([
            'type' => $type,
            'payload' => $payload
        ]);
    }
}
