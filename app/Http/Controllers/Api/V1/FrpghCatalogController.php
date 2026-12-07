<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\FrpghCatalogSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * FRPGH pulls the GSM catalog from here (same payload as the push sync).
 * Signed with FRPGH_SYNC_SECRET: X-FRP-Timestamp + X-FRP-Signature = HMAC-SHA256("ts\nGET\n/frpgh/catalog\n").
 */
class FrpghCatalogController extends Controller
{
    public function show(Request $request, FrpghCatalogSyncService $sync): JsonResponse
    {
        $secret = (string) config('services.frpgh.sync_secret');
        if (strlen($secret) < 16) {
            return response()->json(['success' => false, 'message' => 'FRPGH catalog is not enabled.'], 404);
        }

        $ts = (string) $request->header('X-FRP-Timestamp', '');
        $sig = (string) $request->header('X-FRP-Signature', '');
        $expected = hash_hmac('sha256', $ts."\nGET\n/frpgh/catalog\n", $secret);
        if (! ctype_digit($ts) || abs(time() - (int) $ts) > 300 || ! hash_equals($expected, $sig)) {
            return response()->json(['success' => false, 'message' => 'Invalid signature.'], 401);
        }

        return response()->json(['success' => true] + $sync->buildPayload());
    }
}
