<?php

namespace App\Modules\Library\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class CollectionRequest extends FormRequest
{
    public static function createRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'image_kind' => ['sometimes', 'required', 'string', 'max:64'],
        ];
    }

    public function rules(): array
    {
        $rules = ['expected_version' => ['required', 'integer', 'min:1']];
        if ($this->isMethod('patch')) {
            $rules += self::createRules();
            array_unshift($rules['name'], 'sometimes');
            $rules['archived'] = ['sometimes', 'boolean'];
            $rules['crop_resolution'] = ['sometimes', 'nullable', 'array', 'list', 'size:2'];
            $rules['crop_resolution.*'] = ['required', 'integer:strict', 'between:1,8192'];
        }

        return $rules;
    }

    protected function passedValidation(): void
    {
        if ($this->isMethod('patch') && count($this->validated()) === 1) {
            throw ValidationException::withMessages(['name' => ['Передайте хотя бы одно изменение.']]);
        }
    }
}
