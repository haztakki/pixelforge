<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\HasLabel;

enum ImageSize: string implements HasLabel
{
    case Square = '1024x1024';
    case Landscape = '1536x1024';
    case Portrait = '1024x1536';

    public function label(): string
    {
        return $this->name;
    }
}
