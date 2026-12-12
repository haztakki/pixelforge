<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'amount_in_dollars' => ['required', 'integer', Rule::in(config()->array('billing.credit_packs_in_dollars'))],
        ];
    }

    public function amountInDollars(): int
    {
        return $this->integer('amount_in_dollars');
    }
}
