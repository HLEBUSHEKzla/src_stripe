<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\StripeClient;
use Stripe\Webhook;
use Illuminate\Support\Str;

/**
 * Handles webhooks related to the subscription lifecycle.
 */
class SubscriptionWebhookController extends Controller
{
    protected StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(config('services.stripe.secret'));
    }

    public function handleWebhook(Request $request)
    {
        $payload = $request->getContent();
        $sig_header = $request->header('Stripe-Signature');

        try {
            // It's recommended to use a dedicated webhook secret for this endpoint.
            $event = Webhook::constructEvent($payload, $sig_header, config('services.stripe.webhook_secret'));
        } catch (\Exception $e) {
            Log::error('Subscription webhook signature error: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 400);
        }

        Log::info('📬 Subscription Webhook received', ['type' => $event->type]);

        $handlerMethod = 'handle' . str_replace('.', '', Str::studly($event->type));

        if (method_exists($this, $handlerMethod)) {
            $this->{$handlerMethod}($event->data->object);
        } else {
            Log::warning('⚠️ Unhandled subscription event', ['type' => $event->type]);
        }

        return response()->json(['status' => 'success']);
    }

    protected function handleCheckoutSessionCompleted($session): void
    {
        $user = $this->resolveUser($session);
        if (!$user) return;

        $planId = $session->metadata->plan_id ?? null;
        $plan = $planId ? SubscriptionPlan::find($planId) : null;
        if (!$plan) {
            Log::warning('⚠️ Subscription Webhook: Checkout session without a valid plan_id', ['session_id' => $session->id]);
            return;
        }

        $stripeSubscriptionId = $session->subscription;
        if (!$stripeSubscriptionId) {
            Log::error('❌ Subscription Webhook: No subscription ID in session', ['session_id' => $session->id]);
            return;
        }

        $sub = $this->stripe->subscriptions->retrieve($stripeSubscriptionId);

        Subscription::updateOrCreate(
            ['user_id' => $user->id],
            [
                'plan_id'                => $plan->id,
                'status'                 => $sub->status,
                'started_at'             => now(),
                'stripe_customer_id'     => $session->customer,
                'stripe_subscription_id' => $sub->id,
                'current_period_end'     => date('Y-m-d H:i:s', $sub->current_period_end),
            ]
        );

        Log::info('✅ Subscription created/updated via checkout', ['user_id' => $user->id, 'status' => $sub->status]);
    }

    protected function handleInvoicePaymentSucceeded($invoice): void
    {
        $stripeSubscriptionId = $invoice->subscription;
        if (!$stripeSubscriptionId) {
            return; // This invoice is not for a subscription, ignore.
        }

        $subscription = Subscription::where('stripe_subscription_id', $stripeSubscriptionId)->first();
        if (!$subscription) {
            Log::warning('⚠️ Invoice paid for an unknown subscription', ['stripe_sub_id' => $stripeSubscriptionId]);
            return;
        }

        $subscription->update([
            'status' => 'active',
            'current_period_end' => date('Y-m-d H:i:s', $invoice->period_end),
        ]);

        Log::info('💰 Subscription renewed', ['user_id' => $subscription->user_id]);
    }

    protected function handleCustomerSubscriptionUpdated($sub): void
    {
        $subscription = Subscription::where('stripe_subscription_id', $sub->id)->first();
        if ($subscription) {
            $subscription->update([
                'status' => $sub->status,
                'current_period_end' => date('Y-m-d H:i:s', $sub->current_period_end),
            ]);
            Log::info('ℹ️ Subscription status updated', ['user_id' => $subscription->user_id, 'new_status' => $sub->status]);
        }
    }

    protected function handleCustomerSubscriptionDeleted($sub): void
    {
        $subscription = Subscription::where('stripe_subscription_id', $sub->id)->first();
        if ($subscription) {
            $subscription->update(['status' => 'cancelled']);
            Log::info('⛔️ Subscription cancelled', ['user_id' => $subscription->user_id]);
        }
    }

    private function resolveUser($obj): ?User
    {
        $userId = $obj->metadata->user_id ?? null;
        if ($userId && ($user = User::find($userId))) {
            return $user;
        }

        $customerId = $obj->customer ?? null;
        if ($customerId) {
            $user = User::where('stripe_customer_id', $customerId)->first();
            if ($user) return $user;
        }

        $email = $obj->customer_email ?? ($obj->customer_details->email ?? null);
        if ($email) {
            $user = User::where('email', $email)->first();
            if ($user && $customerId && !$user->stripe_customer_id) {
                $user->update(['stripe_customer_id' => $customerId]);
            }
            return $user;
        }

        Log::error('❌ Subscription Webhook: Could not resolve user from Stripe object', ['object_id' => $obj->id]);
        return null;
    }
}
