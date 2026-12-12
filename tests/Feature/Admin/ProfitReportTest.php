<?php

declare(strict_types=1);

use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function fakeUsage(int $generationCount, string $costInDollars): void
{
    Http::fake(['*/v1/usage*' => Http::response([
        'object' => 'usage',
        'start_date' => '2026-12-11',
        'end_date' => '2026-12-11',
        'data' => [['date' => '2026-12-11', 'generations' => $generationCount, 'cost_usd' => $costInDollars]],
        'total' => ['generations' => $generationCount, 'cost_usd' => $costInDollars],
    ])]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00', 'UTC'));
    $this->admin = User::factory()
        ->admin()
        ->create();
});

it('is only for admins', function () {
    $this
        ->actingAs(User::factory()->create())
        ->get(route('admin.profit-report'))
        ->assertForbidden();
});

it('reports spend, cost, and profit per day and confirms they match Pixelforge', function () {
    Generation::factory()
        ->for($this->admin)
        ->succeeded(SAMPLE_PROVIDER_COST_IN_NANODOLLARS, now())
        ->create();

    fakeUsage(1, '0.054030000');

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report', ['start' => '2026-12-11', 'end' => '2026-12-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/ProfitReport')
            ->where('report.totals.spend', '$0.0675375')
            ->where('report.totals.provider_cost', '$0.05403')
            ->where('report.totals.profit', '$0.0135075')
            ->where('report.pixelforge.matches', true)
            ->where('report.days.0.pixelforge.matches', true)
            ->has('report.days.0.users', 1));
});

it('flags a day that does not match Pixelforge', function () {
    Generation::factory()
        ->for($this->admin)
        ->succeeded(SAMPLE_PROVIDER_COST_IN_NANODOLLARS, now())
        ->create();

    fakeUsage(2, '0.108060000');

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report', ['start' => '2026-12-11', 'end' => '2026-12-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.days.0.pixelforge.matches', false)
            ->where('report.pixelforge.matches', false));
});

it('still shows our numbers when Pixelforge usage is unavailable', function () {
    Generation::factory()
        ->for($this->admin)
        ->succeeded(SAMPLE_PROVIDER_COST_IN_NANODOLLARS, now())
        ->create();

    Http::fake(['*/v1/usage*' => Http::response(['error' => ['code' => 'overloaded']], 503)]);

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.totals.provider_cost', '$0.05403')
            ->where('report.pixelforge', null)
            ->whereType('report.usage_error', 'string'));
});

it('ends the range today when asked for future days', function () {
    fakeUsage(0, '0.000000000');

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report', ['start' => '2026-12-10', 'end' => '2026-12-31']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('start', '2026-12-10')
            ->where('end', '2026-12-11')
            ->has('report.days', 2));
});

it('starts the range no later than it ends', function () {
    fakeUsage(0, '0.000000000');

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report', ['start' => '2026-12-20', 'end' => '2026-12-31']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('start', '2026-12-11')
            ->where('end', '2026-12-11')
            ->has('report.days', 1));
});

it('keeps the costs of deleted accounts', function () {
    $user = User::factory()
        ->create();

    Generation::factory()
        ->for($user)
        ->succeeded(SAMPLE_PROVIDER_COST_IN_NANODOLLARS, now())
        ->create();

    $user->delete();

    fakeUsage(1, '0.054030000');

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report', ['start' => '2026-12-11', 'end' => '2026-12-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.totals.provider_cost', '$0.05403')
            ->where('report.pixelforge.matches', true)
            ->where('report.days.0.users.0.user', null));
});

it('says the usage is unavailable when Pixelforge sends figures it cannot read', function () {
    Http::fake(['*/v1/usage*' => Http::response(['object' => 'usage', 'data' => [['date' => '2026-12-11']]])]);

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.pixelforge', null)
            ->whereType('report.usage_error', 'string'));
});

it('limits the range to the days Pixelforge can report', function () {
    $maxRangeInDays = config()->integer('pixelforge.usage_max_range_in_days');

    fakeUsage(0, '0.000000000');

    $this
        ->actingAs($this->admin)
        ->get(route('admin.profit-report', ['start' => '2026-01-01', 'end' => '2026-12-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('start', now()->subDays($maxRangeInDays - 1)->toDateString())
            ->where('end', '2026-12-11')
            ->has('report.days', $maxRangeInDays));
});
