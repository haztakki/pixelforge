<?php

declare(strict_types=1);

namespace App\Models\Concerns;

trait LocksForUpdate
{
    public function freshForUpdate(): static
    {
        return static::query()
            ->lockForUpdate()
            ->whereKey($this->getKey())
            ->firstOrFail();
    }
}
