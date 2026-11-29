<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_rejects_invalid_signature(): void
    {
        config([
            'services.payment.webhook_secret' => 'test-secret',
        ]);

        $response = $this->postJson('/api/webhooks/payment', [
            'order_id' => 1,
            'transaction_id' => 'TXN-INVALID',
            'amount' => 1000,
        ], [
            'X-Signature' => 'invalid-signature',
        ]);

        $response->assertUnauthorized();
    }


    public function test_webhook_rejects_amount_that_does_not_match_order_total(): void
    {
        config([
            'services.payment.webhook_secret' => 'test-secret',
        ]);

        $customer = \App\Models\User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        $product = \App\Models\Product::factory()->create([
            'price' => 1000,
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($customer);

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

        // The actual order total is 1000, but the webhook sends 999.99.
        $payload = [
            'order_id' => $orderId,
            'transaction_id' => 'TXN-WRONG-AMOUNT-001',
            'amount' => '999.99',
        ];

        $body = json_encode($payload);

        $signature = hash_hmac('sha256', $body, 'test-secret');

        $response = $this->call(
            'POST',
            '/api/webhooks/payment',
            [],
            [],
            [],
            [
                'HTTP_X_SIGNATURE' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $body
        );

        $response->assertUnprocessable();

        $this->assertDatabaseCount('payments', 0);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'pending',
        ]);
    }



    public function test_repeated_webhook_does_not_create_duplicate_payment(): void
    {
        config([
            'services.payment.webhook_secret' => 'test-secret',
        ]);

        $customer = \App\Models\User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        $product = \App\Models\Product::factory()->create([
            'price' => 1000,
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($customer);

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

        $payload = [
            'order_id' => $orderId,
            'transaction_id' => 'TXN-IDEMPOTENCY-001',
            'amount' => 1000,
        ];

        $body = json_encode($payload);

        $signature = hash_hmac('sha256', $body, 'test-secret');

        $headers = [
            'HTTP_X_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ];

        $firstResponse = $this->call(
            'POST',
            '/api/webhooks/payment',
            [],
            [],
            [],
            array_merge($headers, ['CONTENT_TYPE' => 'application/json']),
            $body
        );

        $firstResponse->assertOk();
        $firstResponse->assertJsonPath('duplicate', false);

        $secondResponse = $this->call(
            'POST',
            '/api/webhooks/payment',
            [],
            [],
            [],
            array_merge($headers, ['CONTENT_TYPE' => 'application/json']),
            $body
        );

        $secondResponse->assertOk();
        $secondResponse->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('payments', 1);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'paid',
        ]);
    }

}
