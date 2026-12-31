<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FileUploadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Dropzone (uploadMultiple) sends the files as file[].
     *
     * @return array
     */
    public function rules()
    {
        return [
            'file' => [
                'required',
                'array',
                'max:'.config('general.uploads.max_files'),
            ],
            'file.*' => [
                'file',
                'max:'.config('general.max_upload_size'),
                // Both: what the file contains, and what it's called.
                'mimes:'.implode(',', config('general.uploads.types')),
                'extensions:'.implode(',', config('general.uploads.types')),
            ],
        ];
    }
}
