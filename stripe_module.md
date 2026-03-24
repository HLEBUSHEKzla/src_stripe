# Order Processing & Payments Module Architecture

This document outlines the architecture of the order and payment processing module. The design prioritizes reliability, testability, and scalability by leveraging a decoupled, event-driven approach.


## Core Architectural Principles

The architecture is built on a few key principles:

1.  **State-Driven Design:** The `Order` model's lifecycle is managed by a formal **State Machine**, preventing invalid state transitions and keeping state-specific logic encapsulated.
2.  **Action-Oriented Logic:** Business operations (like creating an order) are extracted into dedicated **Action** classes, keeping our controllers lean and focused.
3.  **Decoupled via Events:** Side effects (like sending an order to an external system) are triggered by **Events**. The part of the system that processes a payment doesn't know or care what happens afterward; it simply announces that an order was paid.

## Key Components

Here's a breakdown of the main components and how they interact.

### 1. The State Machine (`app/StateMachines/Order/`)

At the heart of the module is the `Order` state machine. Instead of using a simple `status` string, the `Order` model's `status` attribute is automatically cast to a state object (e.g., `Draft`, `Paid`, `Failed`).

- **`OrderState.php`:** The abstract base class defining the contract for all states.
- **`Draft.php`, `Paid.php`, etc.:** Concrete state classes that hold the logic for what can happen in that state. For example, `Draft.php` knows how to transition to `Paid`, but `Paid.php` does not allow a transition back to `Draft`.

This prevents bugs where an order could be paid twice or an invalid status could be set manually.

### 2. Action Classes (`app/Actions/`)

These classes do the heavy lifting for specific business operations. They are injected into controllers and are easy to test in isolation.

- **`CreateDraftOrder.php`:** Handles all the logic for creating a new order: validating product data from a cache, calculating totals, and saving the order and its items within a database transaction.
- **`CreateStripeCheckoutSession.php`:** Prepares all the data required by Stripe and creates a checkout session.

### 3. Event-Driven Flow (`app/Events/` & `app/Listeners/`)

This is where the decoupling happens. When a critical business event occurs, the system fires an event.

- **`OrderPaid` (Event):** This event is dispatched by the state machine right after an order successfully transitions to the `Paid` state.
- **`SubmitOrderToExternalSystem` (Listener):** This listener is subscribed to the `OrderPaid` event. Its only job is to dispatch the `SubmitOrderToApparelMagicJob`. It runs asynchronously in the queue.

If we later need to send a confirmation email, we just create a `SendConfirmationEmail` listener. No changes are needed to the payment or order logic.

### 4. Webhook Handling (The Entry Point for Stripe)

To maintain separation of concerns, we use two distinct webhook controllers:

- **`StripeController.php`:** Listens at `/stripe/webhook`. It is responsible **only** for events related to one-time order payments (e.g., `checkout.session.completed` for an `apparel_order`). Its job is simply to find the correct order and tell the state machine to transition it.
- **`SubscriptionWebhookController.php`:** Listens at `/stripe/subscription-webhook`. It handles the entire subscription lifecycle (`customer.subscription.*`, `invoice.payment_succeeded`, etc.), completely separate from the one-time order flow.

This separation prevents changes in one payment model from accidentally breaking the other.

## Request Lifecycle Walkthrough: A User Pays for an Order

To tie it all together, here is the step-by-step flow:

1.  A user initiates a payment. The `OrderController` calls the `CreateStripeCheckoutSession` action and redirects the user to Stripe.
2.  The user successfully pays.
3.  Stripe sends a `checkout.session.completed` webhook to our `/stripe/webhook` endpoint.
4.  The **`StripeController`** receives the webhook. It verifies the request and identifies it as an order payment.
5.  It finds the `Order` and calls `$order->transitionTo(Paid::class, $paymentIntentId)`.
6.  The current state object (`Draft`) handles the transition. It updates the order's fields (`payment_status`, `paid_at`) and fires the **`OrderPaid` event**.
7.  The **`SubmitOrderToExternalSystem` listener** catches the `OrderPaid` event and dispatches a job to the queue.
8.  A `200 OK` response is immediately sent back to Stripe, while the job runs in the background.


