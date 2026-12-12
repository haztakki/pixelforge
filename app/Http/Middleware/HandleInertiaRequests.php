<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user()
                    ?->toResource()
                    ->resolve($request),
            ],
            'availableCredit' => fn (): ?string => $this->availableCredit($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    private function availableCredit(Request $request): ?string
    {
        $user = $request->user();

        return $user === null ? null : Money::format($user->availableInNanodollars());
    }
}
