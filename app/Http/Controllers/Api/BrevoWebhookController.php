<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Brevo\BrevoEngagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrevoWebhookController extends Controller
{
    public function handle(Request $request, BrevoEngagementService $engagement): JsonResponse
    {
        $secret = (string) config('services.brevo.webhook_secret', env('BREVO_WEBHOOK_SECRET', ''));
        if ($secret !== '') {
            $provided = (string) ($request->header('X-Brevo-Webhook-Secret') ?? $request->query('secret', ''));
            if (!hash_equals($secret, $provided)) {
                return response()->json(['status' => 'unauthorized'], 401);
            }
        }

        $payload = $request->all();
        $recorded = false;

        if (isset($payload[0]) && is_array($payload[0])) {
            foreach ($payload as $item) {
                if (is_array($item) && $engagement->recordWebhookEvent($item)) {
                    $recorded = true;
                }
            }
        } else {
            $recorded = $engagement->recordWebhookEvent($payload);
        }

        return response()->json(['status' => 'ok', 'recorded' => $recorded]);
    }
}
