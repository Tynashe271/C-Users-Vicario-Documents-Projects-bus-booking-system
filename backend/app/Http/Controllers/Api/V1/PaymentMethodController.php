<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PaymentMethodCatalog;
use Illuminate\Http\JsonResponse;

class PaymentMethodController extends Controller
{
    /** Payment methods passengers can choose right now, in display order. */
    public function __invoke(PaymentMethodCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->available()]);
    }
}
