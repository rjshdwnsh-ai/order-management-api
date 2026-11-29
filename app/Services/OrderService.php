<?php

namespace App\Services;

use App\Jobs\SendOrderConfirmationEmail;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function placeOrder(User $user, array $items): Order
    {
        return DB::transaction(function () use ($user, $items) {

            $productIds = collect($items)
                ->pluck('product_id')
                ->unique()
                ->sort()
                ->values();

            // Lock products in a consistent order to prevent overselling.
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Check that all requested products still exist.
            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages([
                    'items' => ['One or more products are unavailable.'],
                ]);
            }

            // Validate product status and available stock.
            foreach ($items as $item) {
                $product = $products->get($item['product_id']);

                if ($product->status !== 'active') {
                    throw ValidationException::withMessages([
                        'items' => [
                            "Product {$product->sku} is not available.",
                        ],
                    ]);
                }

                if ($product->stock_quantity < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => [
                            "Insufficient stock for product {$product->sku}.",
                        ],
                    ]);
                }
            }

            // Create the order.
            $order = Order::create([
                'user_id' => $user->id,
                'total_amount' => 0,
                'status' => OrderStatus::PENDING,
            ]);

            $totalCents = 0;

            foreach ($items as $item) {
                $product = $products->get($item['product_id']);

                // Convert price to cents to avoid float multiplication.
                $unitPriceCents = (int) round(
                    (float) $product->price * 100
                );

                $lineTotalCents = $unitPriceCents * $item['quantity'];

                $totalCents += $lineTotalCents;

                // Save the product price at order time.
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => number_format(
                        $unitPriceCents / 100,
                        2,
                        '.',
                        ''
                    ),
                    'line_total' => number_format(
                        $lineTotalCents / 100,
                        2,
                        '.',
                        ''
                    ),
                ]);

                // Reduce stock while the product row is locked.
                $product->decrement(
                    'stock_quantity',
                    $item['quantity']
                );
            }

            $order->update([
                'total_amount' => number_format(
                    $totalCents / 100,
                    2,
                    '.',
                    ''
                ),
            ]);

            SendOrderConfirmationEmail::dispatch($order)->afterCommit();

            return $order->load('orderItems.product');
        });
    }
}