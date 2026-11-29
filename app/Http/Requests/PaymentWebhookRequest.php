<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PaymentWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        $secret = config('services.payment.webhook_secret');
        $signature = $this->header('X-Signature');

        if (empty($secret) || empty($signature)) {
            abort(401, 'Invalid webhook signature.');
        }

        $expectedSignature = hash_hmac(
            'sha256',
            $this->getContent(),
            $secret
        );

        if (! hash_equals($expectedSignature, $signature)) {
            abort(401, 'Invalid webhook signature.');
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'transaction_id' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
