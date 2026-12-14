<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FileRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:2000'],
            'password' => ['nullable', 'string', 'min:4', 'max:100'],
            'remove_password' => ['boolean'],
            'expiry' => ['nullable', Rule::in(array_keys(ShareRequest::EXPIRY))],
            'max_files' => ['required', 'integer', 'min:1', 'max:100'],
            'max_total_mb' => ['required', 'integer', 'min:1', 'max:'.(int) config('site.shares.request_max_total_mb')],
            'closed' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['max_files' => 'file limit', 'max_total_mb' => 'size limit'];
    }
}
