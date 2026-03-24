<?php

namespace App\StateMachines\Order;

use App\Models\Order;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Support\Str;
use InvalidArgumentException;


abstract class OrderState implements Castable
{
    protected Order $order;

    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    abstract public function allowedTransitions(): array;

    public function transitionTo(string $newStateClass, ...$args): void
    {
        if (!in_array($newStateClass, $this->allowedTransitions())) {
            throw new InvalidArgumentException(
                "Transition from " . class_basename($this) . " to " . class_basename($newStateClass) . " is not allowed."
            );
        }

        $methodName = 'from' . class_basename($this) . 'To' . class_basename($newStateClass);
        if (method_exists($this, $methodName)) {
            $this->{$methodName}(...$args);
        }

        $this->order->status = new $newStateClass($this->order);
        $this->order->save();

        $this->order->logEvent('status_changed', [
            'from' => $this->toDatabase(),
            'to' => $this->order->status->toDatabase(),
        ]);
    }

    public function toDatabase(): string
    {
        return Str::snake(class_basename($this));
    }

    public static function castUsing(array $arguments): CastsAttributes
    {
        return new class implements CastsAttributes
        {
            public function get($model, $key, $value, $attributes)
            {
                // FIX: Make the cast more robust.
                // If the value already contains a namespace, don't add another one.
                if (str_contains($value, '\\')) {
                    $class = $value;
                } else {
                    $class = 'App\\StateMachines\\Order\\' . Str::studly($value);
                }

                if (!class_exists($class)) {
                    throw new InvalidArgumentException("State class {$class} not found for value '{$value}'.");
                }
                return new $class($model);
            }

            public function set($model, $key, $value, $attributes)
            {
                if ($value instanceof OrderState) {
                    return $value->toDatabase();
                }
                return $value;
            }
        };
    }
}
