<?php

namespace App\Services;
use Illuminate\Support\Facades\DB;

class SalesReportService
{
    public function getTopSellingProducts(string $fromDate, string $toDate)
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->select(
                'products.id as product_id',
                'products.name as product_name',
                'products.sku',
                DB::raw('SUM(order_items.quantity) as total_quantity_sold')
            )
            ->whereIn('orders.status', ['paid', 'shipped'])
            ->whereDate('orders.created_at', '>=', $fromDate)
            ->whereDate('orders.created_at', '<=', $toDate)
            ->groupBy(
                'products.id',
                'products.name',
                'products.sku'
            )
            ->orderByDesc('total_quantity_sold')
            ->limit(5)
            ->get();
    }
}