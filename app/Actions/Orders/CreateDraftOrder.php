<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Models\User;
use App\Services\ApparelMagic\ApparelMagicService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a new Order in a 'draft' state.
 */
class CreateDraftOrder
{
    protected ApparelMagicService $apparelService;

    public function __construct(ApparelMagicService $apparelService)
    {
        $this->apparelService = $apparelService;
    }

    /**
     * @throws ValidationException
     */
    public function execute(User $user, array $items, ?int $planId): Order
    {
        $productsMap = collect($this->apparelService->getAllProductsCached())->keyBy('product_id');
        $orderItemsData = [];
        $totalAmount = 0;

        foreach ($items as $item) {
            $product = $productsMap->get($item['product_id']);
            if (!$product) {
                throw ValidationException::withMessages([
                    'items' => "Product ID {$item['product_id']} not found or unavailable."
                ]);
            }

            $price = (float)($product['retail_price'] ?? 0);
            $qty = (int)$item['qty'];
            $lineTotal = $price * $qty;

            $orderItemsData[] = [
                'am_product_id' => $product['product_id'],
                'am_sku_id'     => $product['style_number'] ?? 'N/A',
                'name_snapshot' => $product['description'] ?? $product['style_number'],
                'unit_price_snapshot' => $price,
                'qty' => $qty,
                'total_price' => $lineTotal,
                'meta_snapshot' => json_encode([
                    'image' => $product['image_url'] ?? null,
                    'category' => $product['category'] ?? null
                ]),
            ];
            $totalAmount += $lineTotal;
        }

        return DB::transaction(function () use ($user, $planId, $totalAmount, $orderItemsData) {
            $order = new Order([
                'user_id' => $user->id,
                'plan_id' => $planId,
                'currency' => 'USD',
                'total_amount' => $totalAmount,
            ]);
            // The 'draft' status and 'unpaid' payment_status are set by default in the Order model.

            $order->save();

            $order->items()->createMany($orderItemsData);
            $order->logEvent('created');

            return $order;
        });
    }
}
