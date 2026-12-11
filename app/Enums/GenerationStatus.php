<?php

declare(strict_types=1);

namespace App\Enums;

enum GenerationStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Rejected = 'rejected';

    public function canChangeTo(self $next): bool
    {
        // We gave up on it, but Pixelforge did create it, so Pixelforge's outcome wins.
        if ($this === self::Rejected) {
            return $next->isPixelforgeOutcome();
        }

        if ($this->isTerminal()) {
            return false;
        }

        return $next->stage() >= $this->stage();
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::Rejected], true);
    }

    public function isPixelforgeOutcome(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    public function canTryAgain(): bool
    {
        return $this === self::Failed || $this === self::Rejected;
    }

    /** @return list<self> */
    public static function inFlight(): array
    {
        return [self::Pending, self::Queued, self::Processing];
    }

    private function stage(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed, self::Rejected => 3,
        };
    }
}
