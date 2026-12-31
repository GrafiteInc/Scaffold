<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImageUploadRequest extends FormRequest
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
     * @return array
     */
    public function rules()
    {
        return [
            'image' => [
                'required',
                'image',
                'max:'.config('general.max_upload_size'),
                'mimes:'.implode(',', config('general.uploads.image_types')),
                'extensions:'.implode(',', config('general.uploads.image_types')),
                Rule::dimensions()
                    ->maxWidth(config('general.uploads.max_image_dimension'))
                    ->maxHeight(config('general.uploads.max_image_dimension')),
            ],
        ];
    }
}
