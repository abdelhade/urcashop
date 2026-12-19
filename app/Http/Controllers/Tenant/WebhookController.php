<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentManager;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, PaymentManager $payments, PaymentService $service): JsonResponse
    {
        if (! in_array($gateway, ['stripe', 'paymob'], true)) {
            abort(404);
        }

        try {
            $result = $payments->gateway($gateway)->parseWebhook($request, StoreSetting::current());
        } catch (InvalidWebhookSignature $e) {
            Log::warning('Rejected webhook with invalid signature', ['gateway' => $gateway, 'tenant' => tenant('id'), 'reason' => $e->getMessage()]);

            return response()->json(['message' => 'invalid signature'], 400);
        }

        $service->handleWebhook($gateway, $result);

        return response()->json(['received' => true]);
    }
}
