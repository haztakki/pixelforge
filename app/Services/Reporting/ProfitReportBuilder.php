<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use App\Services\Pixelforge\PixelforgeUsageReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Support\Collection;

final class ProfitReportBuilder
{
    public function __construct(private readonly PixelforgeClient $pixelforge) {}

    public function between(CarbonImmutable $start, CarbonImmutable $end): ProfitReport
    {
        $generations = Generation::query()
            ->with('user')
            ->succeededBetween($start, $end)
            ->get();

        $usage = $this->pixelforgeUsage($start, $end);
        $totals = ProfitTotals::of($generations);

        return new ProfitReport(
            days: $this->days($start, $end, $generations, $usage),
            totals: $totals,
            pixelforge: $usage === null ? null : PixelforgeUsage::compare($usage->total, $totals),
        );
    }

    private function pixelforgeUsage(CarbonImmutable $start, CarbonImmutable $end): ?PixelforgeUsageReport
    {
        try {
            return $this->pixelforge->usage($start->toDateString(), $end->toDateString());
        } catch (PixelforgeException $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * @param  Collection<int, Generation>  $generations
     * @return Collection<int, ProfitReportDay>
     */
    private function days(CarbonImmutable $start, CarbonImmutable $end, Collection $generations, ?PixelforgeUsageReport $usage): Collection
    {
        $generationsByDay = $generations->groupBy(fn (Generation $generation): string => $generation->completed_at->utc()->toDateString());

        return collect(CarbonPeriodImmutable::create($start, $end)->toArray())
            ->reverse()
            ->map(fn (CarbonInterface $date): ProfitReportDay => $this->day(
                $date->toImmutable(),
                $generationsByDay->get($date->toDateString(), collect()),
                $usage,
            ))
            ->values();
    }

    /** @param  Collection<int, Generation>  $generations */
    private function day(CarbonImmutable $date, Collection $generations, ?PixelforgeUsageReport $usage): ProfitReportDay
    {
        $totals = ProfitTotals::of($generations);
        $theirs = $usage?->on($date);

        return new ProfitReportDay(
            date: $date,
            totals: $totals,
            pixelforge: $theirs === null ? null : PixelforgeUsage::compare($theirs, $totals),
            users: $this->byUser($generations),
        );
    }

    /**
     * @param  Collection<int, Generation>  $generations
     * @return Collection<int, UserProfit>
     */
    private function byUser(Collection $generations): Collection
    {
        return $generations
            ->groupBy('user_id')
            ->map(fn (Collection $userGenerations): UserProfit => new UserProfit(
                $userGenerations->first()->user,
                ProfitTotals::of($userGenerations),
            ))
            ->sortByDesc(fn (UserProfit $userProfit): int => $userProfit->totals->spendInNanodollars)
            ->values();
    }
}
