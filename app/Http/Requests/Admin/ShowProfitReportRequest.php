<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ShowProfitReportRequest extends FormRequest
{
    private const int DEFAULT_RANGE_IN_DAYS = 14;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ];
    }

    public function endDate(): CarbonImmutable
    {
        $today = CarbonImmutable::today('UTC');
        $requested = $this->validated('end');

        return $requested === null
            ? $today
            : CarbonImmutable::parse($requested, 'UTC')->min($today);
    }

    public function startDate(): CarbonImmutable
    {
        $end = $this->endDate();
        $earliest = $end->subDays(config()->integer('pixelforge.usage_max_range_in_days') - 1);
        $requested = $this->validated('start');

        $start = $requested === null
            ? $end->subDays(self::DEFAULT_RANGE_IN_DAYS - 1)
            : CarbonImmutable::parse($requested, 'UTC');

        return $start
            ->max($earliest)
            ->min($end);
    }
}
