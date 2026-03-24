<?php

namespace App\Actions\Checkout;

use App\Models\Order;
use Stripe\StripeClient;
use Stripe\Checkout\Session;

/**
 * Creates a Stripe Checkout Session for a given Order.
 */
class CreateStripeCheckoutSession
{
    protected StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(config('services.stripe.secret'));
    }

    public function execute(Order $order): Session
    {
        $lineItems = [];
        foreach ($order->items as $item) {
            $meta = is_string($item->meta_snapshot) ? json_decode($item->meta_snapshot, true) : $item->meta_snapshot;
            $image = $meta['image'] ?? null;

            $lineItems[] = [
                'price_data' => [
                    'currency' => strtolower($order->currency),
                    'product_data' => [
                        'name' => $item->name_snapshot,
                        'images' => $image ? [$image] : [],
                        'description' => 'SKU: ' . $item->am_sku_id,
                    ],
                    'unit_amount' => (int)($item->unit_price_snapshot * 100), // Price in cents
                ],
                'quantity' => $item->qty,
            ];
        }

        return $this->stripe->checkout->sessions->create([
            'payment_method_types' => ['card'],
            'mode' => 'payment',
            'line_items' => $lineItems,
            'customer_email' => $order->user->email,
            'success_url' => env('APP_FRONTEND_URL') . '/orders/success?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => env('APP_FRONTEND_URL') . '/orders/failed',
            // Metadata to identify the order in webhooks.
            'metadata' => [
                'order_id' => (string)$order->id,
                'type'     => 'apparel_order'
            ],
            // Pass metadata to the PaymentIntent as well for redundancy.
            'payment_intent_data' => [
                'metadata' => [
                    'order_id' => (string)$order->id,
                    'type'     => 'apparel_order'
                ]
            ]
        ]);
    }
}
