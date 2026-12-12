<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\HandlePixelforgeWebhook;
use App\Http\Middleware\VerifyPixelforgeSignature;
use App\Http\Requests\PixelforgeWebhookRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;

#[Middleware(VerifyPixelforgeSignature::class)]
final class PixelforgeWebhookController extends Controller
{
    public function __invoke(PixelforgeWebhookRequest $request, HandlePixelforgeWebhook $handleWebhook): JsonResponse
    {
        return response()->json(['status' => $handleWebhook->handle($request)->value]);
    }
}
