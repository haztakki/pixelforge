<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Pixelforge\WebhookSignature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class VerifyPixelforgeSignature
{
    public function __construct(private readonly WebhookSignature $signature) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->signature->verify($request->getContent(), $request->header('Pixelforge-Signature'))) {
            return $next($request);
        }

        Log::warning('Rejected Pixelforge webhook with an invalid signature', [
            'event_id' => $request->header('Pixelforge-Event-Id'),
        ]);

        return response()->json(['error' => 'invalid_signature'], Response::HTTP_BAD_REQUEST);
    }
}
