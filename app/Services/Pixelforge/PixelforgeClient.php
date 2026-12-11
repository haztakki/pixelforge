<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use Illuminate\Container\Attributes\Config;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SensitiveParameter;

#[Singleton]
final class PixelforgeClient
{
    private const int CONNECT_TIMEOUT_IN_SECONDS = 5;

    public function __construct(
        #[Config('pixelforge.base_url')]
        private readonly string $baseUrl,
        #[Config('pixelforge.api_key'), SensitiveParameter]
        private readonly ?string $apiKey,
        #[Config('pixelforge.timeout_in_seconds')]
        private readonly int $timeoutInSeconds,
    ) {}

    /**
     * @param  array{prompt: string, size: string, quality: string, reference_images?: list<string>, metadata?: array<string, string>}  $params
     */
    public function createGeneration(array $params, string $idempotencyKey): PixelforgeGeneration
    {
        return $this->sendForGeneration(fn (PendingRequest $http) => $http
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/generations', $params));
    }

    public function getGeneration(string $id): PixelforgeGeneration
    {
        return $this->sendForGeneration(fn (PendingRequest $http) => $http->get('/generations/'.urlencode($id)));
    }

    /** @return array<string, mixed> */
    public function pricing(): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/pricing'));
    }

    public function usage(string $startDate, string $endDate): PixelforgeUsageReport
    {
        $payload = $this->send(fn (PendingRequest $http) => $http->get('/usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));

        try {
            return PixelforgeUsageReport::fromApi($payload);
        } catch (InvalidArgumentException $exception) {
            throw PixelforgeException::unreadable('usage report', $exception);
        }
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function sendForGeneration(callable $call): PixelforgeGeneration
    {
        return PixelforgeGeneration::fromArray($this->send($call));
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<string, mixed>
     */
    private function send(callable $call): array
    {
        $http = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeoutInSeconds)
            ->connectTimeout(self::CONNECT_TIMEOUT_IN_SECONDS);

        if (filled($this->apiKey)) {
            $http = $http->withToken($this->apiKey);
        }

        try {
            $response = $call($http);
        } catch (ConnectionException $exception) {
            throw PixelforgeException::connection($exception);
        }

        if ($response->failed()) {
            throw PixelforgeException::fromResponse($response);
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw PixelforgeException::unexpectedResponse($response);
        }

        return $body;
    }
}
