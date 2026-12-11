<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final readonly class PixelforgeUsageReport
{
    /** @param  array<string, PixelforgeUsageDay>  $days  keyed by UTC date */
    public function __construct(
        private array $days,
        public PixelforgeUsageDay $total,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  The /v1/usage response.
     *
     * @throws InvalidArgumentException when the response is incomplete
     */
    public static function fromApi(array $payload): self
    {
        $validator = Validator::make($payload, [
            'data' => ['present', 'array'],
            'data.*.date' => ['required', 'date_format:Y-m-d'],
            'data.*.generations' => ['required', 'integer', 'min:0'],
            'data.*.cost_usd' => ['required', 'string'],
            'total.generations' => ['required', 'integer', 'min:0'],
            'total.cost_usd' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            throw new InvalidArgumentException('Incomplete usage report: '.$validator->errors()->first());
        }

        $days = [];

        foreach (Arr::array($payload, 'data') as $row) {
            $days[$row['date']] = self::day($row);
        }

        return new self(days: $days, total: self::day(Arr::array($payload, 'total')));
    }

    public function on(CarbonInterface $date): ?PixelforgeUsageDay
    {
        return $this->days[$date->toDateString()] ?? null;
    }

    /** @param  array<string, mixed>  $row  A validated day or total. */
    private static function day(array $row): PixelforgeUsageDay
    {
        return new PixelforgeUsageDay(
            generationCount: (int) $row['generations'],
            costInNanodollars: Money::fromDecimal((string) $row['cost_usd']),
        );
    }
}
