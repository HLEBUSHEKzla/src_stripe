<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\StateMachines\Order\Failed;
use App\StateMachines\Order\Paid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\StripeClient;
use Stripe\Webhook;
use Illuminate\Support\Str;

/**
 * Handles webhooks for one-time order payments.
 */
class StripeController extends Controller
{
    protected StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(config('services.stripe.secret'));
    }

    public function webhook(Request $request)
    {
        $payload = $request->getContent();
        $sig_header = $request->header('Stripe-Signature');

        try {
            $event = Webhook::constructEvent($payload, $sig_header, config('services.stripe.webhook_secret'));
        } catch (\Exception $e) {
            Log::error('Order webhook signature error: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 400);
        }

        Log::info('📬 Order Webhook received', ['type' => $event->type]);

        $handlerMethod = 'handle' . str_replace('.', '', Str::studly($event->type));

        if (method_exists($this, $handlerMethod)) {
            $this->{$handlerMethod}($event->data->object);
        } else {
            Log::warning('⚠️ Unhandled order event', ['type' => $event->type]);
        }

        return response()->json(['status' => 'success']);
    }

    protected function handleCheckoutSessionCompleted($session): void
    {
        if (($session->metadata->type ?? null) !== 'apparel_order') {
            Log::warning('Received non-apparel event in order webhook.', ['session_id' => $session->id]);
            return;
        }

        $order = Order::find($session->metadata->order_id);
        if (!$order) {
            Log::error("❌ Order Webhook: Order #{$session->metadata->order_id} not found.");
            return;
        }

        if ($session->payment_status !== 'paid') {
            Log::warning("⚠️ Order Webhook: Checkout session not paid yet", ['order_id' => $order->id]);
            return;
        }

        // Idempotency check: ensure we only transition from a state that allows it.
        if ($order->status->toDatabase() !== 'draft') {
            Log::info("ℹ️ Order Webhook: Order #{$order->id} is not in draft state. Skipping.");
            return;
        }

        $order->transitionTo(Paid::class, $session->payment_intent);

        Log::info("✅ Order Webhook: Order #{$order->id} transitioned to Paid state.");
    }

    protected function handlePaymentIntentPaymentFailed($paymentIntent): void
    {
        if (($paymentIntent->metadata->type ?? null) !== 'apparel_order') {
            return;
        }

        $order = Order::find($paymentIntent->metadata->order_id);
        if (!$order) {
            return;
        }

        if ($order->status->toDatabase() !== 'draft') {
            return;
        }

        $reason = $paymentIntent->last_payment_error->message ?? 'Unknown payment error';
        $order->transitionTo(Failed::class, $reason);

        Log::info("❌ Order Webhook: Order #{$order->id} transitioned to Failed state.");
    }
}
