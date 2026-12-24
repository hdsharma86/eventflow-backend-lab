<?php

namespace App\Http\Requests\Api\V1\Redis;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RedisUpdateTtlRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'key' => $this->route('key'),
        ]);
    }

    public function rules(): array
    {
        return [
            'key' => [
                'required',
                'string',
                'regex:/\A[a-zA-Z0-9:_-]{1,150}\z/',
            ],

            'seconds' => [
                'present',
                'nullable',
                'integer',
                'min:1',
                'max:2592000',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $seconds = $this->input('seconds');

                if (
                    is_string($seconds)
                    && trim($seconds) === ''
                ) {
                    $validator->errors()->add(
                        'seconds',
                        'Use null to remove expiration or provide a valid integer.'
                    );
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'key.required' =>
                'The Redis key is required.',

            'key.regex' =>
                'The Redis key contains invalid characters.',

            'seconds.present' =>
                'The seconds field must be provided.',

            'seconds.integer' =>
                'The expiration duration must be an integer.',

            'seconds.min' =>
                'The expiration duration must be at least 1 second.',

            'seconds.max' =>
                'The expiration duration must not exceed 30 days.',
        ];
    }

    public function redisKey(): string
    {
        return $this->validated('key');
    }

    public function seconds(): ?int
    {
        $seconds = $this->validated('seconds');

        return $seconds === null
            ? null
            : (int) $seconds;
    }
}
