<?php

namespace App\Http\Requests\Admin;

use App\Models\Share;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShareRequest extends FormRequest
{
    public const EXPIRY = ['never' => null, '1h' => '1 hour', '1d' => '1 day', '1w' => '1 week', '1m' => '1 month'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** A file or photo share: the existing one being edited, or a new one made from an upload. */
    public function isFileShare(): bool
    {
        $share = $this->route('share');

        return $share instanceof Share ? $share->isFile() : $this->input('type') === 'file';
    }

    public function rules(): array
    {
        $shared = [
            'type' => ['sometimes', Rule::in(['text', 'file'])],
            'title' => ['nullable', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'min:4', 'max:100'],
            'remove_password' => ['boolean'],
            'keep' => ['boolean'],
            'expiry' => ['nullable', Rule::in(array_keys(self::EXPIRY))],
        ];

        if (! $this->isFileShare()) {
            return $shared + [
                'content' => ['required', 'string', 'max:500000'],
                'language' => ['required', Rule::in(Share::LANGUAGES)],
                'burn_after_read' => ['boolean'],
            ];
        }

        $upload = $this->route('share') ? [] : [
            'upload_id' => ['required', 'uuid'],
            'file_name' => ['required', 'string', 'max:250'],
            'file_size' => ['required', 'integer', 'min:1'],
        ];

        return $shared + $upload + ['max_downloads' => ['nullable', 'integer', 'min:1', 'max:1000000']];
    }

    public function attributes(): array
    {
        return ['max_downloads' => 'download limit'];
    }
}
