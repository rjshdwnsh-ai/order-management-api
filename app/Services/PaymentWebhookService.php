<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentWebhookService
{
    public function process(array $data): array
    {
        return DB::transaction(function () use ($data) {

            $existingPayment = Payment::where(
                'transaction_id',
                $data['transaction_id']
            )->first();

            if ($existingPayment) {
                if ((int) $existingPayment->order_id !== (int) $data['order_id']) {
                    throw ValidationException::withMessages([
                        'transaction_id' => ['This transaction ID is already used.'],
                    ]);
                }

                return [
                    'message' => 'Payment already processed.',
                    'duplicate' => true,
                ];
            }

            $order = Order::whereKey($data['order_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->amountInCents($order->total_amount) !== $this->amountInCents($data['amount'])) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount does not match the order total.'],
                ]);
            }

            if ($order->status !== OrderStatus::PENDING) {
                throw ValidationException::withMessages([
                    'order_id' => ['This order cannot be marked as paid.'],
                ]);
            }

            Payment::create([
                'order_id' => $order->id,
                'transaction_id' => $data['transaction_id'],
                'amount' => $data['amount'],
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            $order->update([
                'status' => OrderStatus::PAID,
            ]);

            return [
                'message' => 'Payment processed successfully.',
                'duplicate' => false,
            ];
        });
    }

    private function amountInCents(string|int|float $amount): int
    {
        $parts = explode('.', (string) $amount, 2);

        $whole = (int) $parts[0];
        $fraction = str_pad($parts[1] ?? '', 2, '0');

        return ($whole * 100) + (int) substr($fraction, 0, 2);
    }
}