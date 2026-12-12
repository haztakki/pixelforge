<?php

declare(strict_types=1);

namespace App\Enums;

enum WebhookOutcome: string
{
    case Processed = 'processed';
    case Duplicate = 'duplicate';
    case Ignored = 'ignored';
    case UnknownGeneration = 'unknown_generation';
}
