<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentWebhookRequest;
use App\Services\PaymentWebhookService;
use Illuminate\Http\JsonResponse;

class PaymentWebhookController extends Controller
{
    public function __invoke(
        PaymentWebhookRequest $request,
        PaymentWebhookService $paymentWebhookService
    ): JsonResponse {
        $result = $paymentWebhookService->process(
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'duplicate' => $result['duplicate'],
        ]);
    }
}