<?php

declare(strict_types=1);

namespace App\Enums;

enum LedgerEntryType: string
{
    case SignupCredit = 'signup_credit';
    case Grant = 'grant';
    case Purchase = 'purchase';
    case GenerationCharge = 'generation_charge';
}
