<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\HasLabel;

enum ImageQuality: string implements HasLabel
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public function label(): string
    {
        return $this->name;
    }
}
