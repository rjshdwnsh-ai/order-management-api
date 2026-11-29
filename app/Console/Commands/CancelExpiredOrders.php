<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class CancelExpiredOrders extends Command
{
    protected $signature = 'orders:cancel-expired';

    protected $description = 'Cancel pending orders older than 30 minutes and restore stock';

    public function handle(): int
    {
        $cancelledCount = 0;

        Order::query()
            ->where('status', OrderStatus::PENDING)
            ->where('created_at', '<=', now()->subMinutes(30))
            ->select('id')
            ->chunkById(100, function ($orders) use (&$cancelledCount) {

                foreach ($orders as $orderRecord) {

                    $wasCancelled = DB::transaction(function () use ($orderRecord) {

                        $order = Order::whereKey($orderRecord->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            ! $order ||
                            $order->status !== OrderStatus::PENDING ||
                            $order->created_at->gt(now()->subMinutes(30))
                        ) {
                            return false;
                        }

                        $items = $order->orderItems()
                            ->lockForUpdate()
                            ->get();

                        foreach ($items as $item) {
                            $product = $item->product()
                                        ->withTrashed()
                                        ->lockForUpdate()
                                        ->first();

                            if ($product) {
                                $product->increment(
                                    'stock_quantity',
                                    $item->quantity
                                );
                            }
                        }

                        $order->update([
                            'status' => OrderStatus::CANCELLED,
                        ]);

                        return true;
                    });

                    if ($wasCancelled) {
                        $cancelledCount++;
                    }
                }
            });

        $this->info("Cancelled {$cancelledCount} expired order(s).");

        return self::SUCCESS;
    }
}
