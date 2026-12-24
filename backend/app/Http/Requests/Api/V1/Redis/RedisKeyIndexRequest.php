<?php

namespace App\Http\Requests\Api\V1\Redis;

use Illuminate\Foundation\Http\FormRequest;

class RedisKeyIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cursor' => [
                'sometimes',
                'required',
                'string',
                'regex:/\A[0-9]{1,20}\z/',
            ],

            'count' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                'max:100',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'cursor.regex' => 'The Redis cursor must contain between 1 and 20 digits.',

            'count.integer' => 'The count must be an integer.',

            'count.min' => 'The count must be at least 1.',

            'count.max' => 'The count must not exceed 100.',
        ];
    }

    public function cursor(): string
    {
        return (string) $this->validated('cursor', '0');
    }

    public function scanCount(): int
    {
        return (int) $this->validated('count', 20);
    }
}
