<?php

namespace App\Http\Controllers;

use App\Actions\Checkout\CreateStripeCheckoutSession;
use App\Actions\Orders\CreateDraftOrder;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = Order::with('items')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return response()->json($orders);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $order = Order::with(['items', 'events'])
            ->where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        return response()->json($order);
    }

    public function store(StoreOrderRequest $request, CreateDraftOrder $createDraftOrder): JsonResponse
    {
        $order = $createDraftOrder->execute(
            $request->user(),
            $request->input('items'),
            $request->input('plan_id')
        );

        return response()->json($order->load('items'), 201);
    }

    public function checkout(Request $request, Order $order, CreateStripeCheckoutSession $createSession): JsonResponse
    {
        // Using a policy for authorization is recommended here.
        $this->authorize('update', $order);

        if ($order->status->toDatabase() !== 'draft') {
            return response()->json(['message' => 'Order is not in draft state.'], 400);
        }

        try {
            $session = $createSession->execute($order);
            return response()->json(['url' => $session->url]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
