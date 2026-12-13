<?php

namespace App\Http\Requests;

use App\Services\ProductionFund;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class DonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Accept "£12,50" or " 15 " the way a person types it. */
    protected function prepareForValidation(): void
    {
        $amount = str_replace(['£', '$', '€', ' '], '', (string) $this->input('amount'));
        $name = Str::squish(preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string) $this->input('name')) ?? '');

        $this->merge([
            'amount' => str_replace(',', '.', $amount),
            'name' => $name === '' ? null : $name,
            'list_me' => $this->boolean('list_me'),
        ]);
    }

    public function rules(ProductionFund $fund): array
    {
        return [
            'amount' => ['bail', 'required', 'regex:/^\d{1,5}(\.\d{1,2})?$/', 'numeric', 'min:'.$fund->min(), 'max:'.$fund->max()],
            'name' => ['nullable', 'string', 'max:40'],
            'list_me' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        $fund = app(ProductionFund::class);
        $range = 'Donations run from '.Number::currency($fund->min(), $fund->currency(), precision: 0)
            .' to '.Number::currency($fund->max(), $fund->currency(), precision: 0).'.';

        return [
            'amount.required' => 'Enter an amount, for example 15 or 12.50.',
            'amount.regex' => 'Enter an amount, for example 15 or 12.50.',
            'amount.numeric' => 'Enter an amount, for example 15 or 12.50.',
            'amount.min' => $range,
            'amount.max' => $range,
            'name.max' => 'Keep the name to 40 characters or fewer.',
        ];
    }

    /** The name is only kept when the donor asked to be listed. */
    public function displayName(): ?string
    {
        return $this->boolean('list_me') ? $this->validated('name') : null;
    }
}
