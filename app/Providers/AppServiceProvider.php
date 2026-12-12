<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\CloudflareIps;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class AppServiceProvider extends ServiceProvider
{
    /** @var list<int> */
    private const array ERROR_PAGE_STATUS_CODES = [
        Response::HTTP_FORBIDDEN,
        Response::HTTP_NOT_FOUND,
        Response::HTTP_INTERNAL_SERVER_ERROR,
        Response::HTTP_SERVICE_UNAVAILABLE,
    ];

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureModels();
        $this->configureRateLimiting();
        $this->configureExceptionResponses();

        TrustProxies::at([
            ...CloudflareIps::all(),
            ...explode(',', config()->string('app.trusted_proxies')),
        ]);

        JsonResource::withoutWrapping();

        Gate::define('view-admin-report', fn (User $user): bool => $user->is_admin);
    }

    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    private function configureRateLimiting(): void
    {
        foreach (config()->array('pixelforge.requests_per_minute') as $name => $requestsPerMinute) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($requestsPerMinute)->by($request->user()?->id));
        }
    }

    private function configureExceptionResponses(): void
    {
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response): ExceptionResponse|RedirectResponse|null {
            $statusCode = $response->statusCode();

            if ($response->request->expectsJson()) {
                return null;
            }

            if ($statusCode === Response::HTTP_TOO_MANY_REQUESTS && $response->request->inertia()) {
                return Inertia::flash('toast', [
                    'type' => 'error',
                    'message' => 'Slow down. Try again in '.$response->response->headers->get('Retry-After').' seconds.',
                ])
                    ->back();
            }

            if (app()->environment(['local', 'testing']) || ! in_array($statusCode, self::ERROR_PAGE_STATUS_CODES, true)) {
                return null;
            }

            return $response
                ->render('Error', ['status' => $statusCode])
                ->withSharedData();
        });
    }

    private function configureModels(): void
    {
        Model::unguard();
        Model::shouldBeStrict();

        Relation::enforceMorphMap([
            'generation' => Generation::class,
            'ledger_entry' => LedgerEntry::class,
            'user' => User::class,
            'webhook_event' => WebhookEvent::class,
        ]);
    }
}
