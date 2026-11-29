<?php

namespace Tests\Feature;

use App\Jobs\SendOrderConfirmationEmail;
use Illuminate\Support\Facades\Queue;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use App\Models\Order;
use Illuminate\Support\Carbon;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_placing_order_reduces_product_stock(): void
    {
        // Create a customer
        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        // Authenticate the customer
        Sanctum::actingAs($customer);

        // Create a product with 10 units in stock
        $product = Product::factory()->create([
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        // Place an order for 2 units
        $response = $this->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        // Verify the API response
        $response->assertCreated();

        // Verify that stock decreased from 10 to 8
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock_quantity' => 8,
        ]);

        // Verify that the order was created
        $this->assertDatabaseHas('orders', [
            'user_id' => $customer->id,
            'status' => 'pending',
        ]);
    }

    public function test_order_confirmation_email_job_is_dispatched_after_order_creation(): void
    {
        Queue::fake();

        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        Sanctum::actingAs($customer);

        $product = Product::factory()->create([
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertCreated();

        Queue::assertPushed(
            SendOrderConfirmationEmail::class,
            function ($job) use ($customer) {
                return $job->order->user_id === $customer->id;
            }
        );

        // Verify retry configuration
        $job = new SendOrderConfirmationEmail(
            Order::where('user_id', $customer->id)->latest()->firstOrFail()
        );

        $this->assertSame(3, $job->tries);
        $this->assertSame(10, $job->backoff);
    }


    public function test_order_fails_when_requested_quantity_exceeds_stock(): void
    {
        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        Sanctum::actingAs($customer);

        $product = Product::factory()->create([
            'stock_quantity' => 5,
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 10,
                ],
            ],
        ]);

        $response->assertUnprocessable();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock_quantity' => 5,
        ]);

        $this->assertDatabaseCount('orders', 0);
    }


    public function test_customer_cannot_view_another_customers_order(): void
    {
        $customer1 = User::factory()->create();
        $customer1->forceFill(['role' => 'customer'])->save();

        $customer2 = User::factory()->create();
        $customer2->forceFill(['role' => 'customer'])->save();

        $product = Product::factory()->create([
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        // Create an order for customer 1
        Sanctum::actingAs($customer1);

        $orderResponse = $this->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        // Customer 2 tries to access customer 1's order
        Sanctum::actingAs($customer2);

        $response = $this->getJson('/api/orders/' . $orderId);

        $response->assertForbidden();
    }


    
    public function test_expired_pending_order_is_cancelled_and_stock_is_restored(): void
    {
        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        Sanctum::actingAs($customer);

        $product = Product::factory()->create([
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertCreated();

        $orderId = $response->json('data.id');

        $order = Order::findOrFail($orderId);

        $order->forceFill([
            'created_at' => Carbon::now()->subMinutes(31),
            'updated_at' => Carbon::now()->subMinutes(31),
        ])->save();

        $this->artisan('orders:cancel-expired')->assertSuccessful();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock_quantity' => 10,
        ]);
    }


    
    public function test_recent_pending_order_is_not_cancelled(): void
    {
        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        Sanctum::actingAs($customer);

        $product = Product::factory()->create([
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertCreated();

        $orderId = $response->json('data.id');

        $this->artisan('orders:cancel-expired')->assertSuccessful();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'pending',
        ]);
    }


}
