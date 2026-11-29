<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_top_products_sales_report(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        Sanctum::actingAs($customer);

        $product = Product::factory()->create([
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        $orderResponse = $this->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        Order::findOrFail($orderId)->forceFill([
            'status' => 'paid',
        ])->save();

        Sanctum::actingAs($admin);

        $date = Carbon::today()->toDateString();

        $response = $this->getJson(
            "/api/admin/reports/top-products?from_date={$date}&to_date={$date}"
        );

        $response->assertOk()
            ->assertJsonPath('data.0.product_id', $product->id)
            ->assertJsonPath('data.0.product_name', $product->name)
            ->assertJsonPath('data.0.sku', $product->sku)
            ->assertJsonPath('data.0.total_quantity_sold', 2);
    }

    public function test_customer_cannot_view_sales_report(): void
    {
        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        Sanctum::actingAs($customer);

        $date = Carbon::today()->toDateString();

        $response = $this->getJson(
            "/api/admin/reports/top-products?from_date={$date}&to_date={$date}"
        );

        $response->assertForbidden();
    }
}
