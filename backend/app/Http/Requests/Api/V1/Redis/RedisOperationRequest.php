<?php

namespace App\Http\Requests\Api\V1\Redis;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RedisOperationRequest extends FormRequest
{
    private const ALLOWED_OPERATIONS = [
        'SET'   => 1,
        'GET'   => 0,
        'INCR'  => 0,
        'DECR'  => 0,
        'HSET'  => 2,
        'HGET'  => 1,
        'LPUSH' => 1,
        'RPUSH' => 1,
        'SADD'  => 1,
        'SREM'  => 1,
        'ZADD'  => 2,
        'ZREM'  => 1,
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $command = $this->input('command');

        if (is_string($command)) {
            $this->merge([
                'command' => strtoupper(trim($command)),
            ]);
        }

        if ($this->missing('arguments')) {
            $this->merge([
                'arguments' => [],
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'command' => [
                'required',
                'string',
                Rule::in(
                    array_keys(self::ALLOWED_OPERATIONS)
                ),
            ],

            'key' => [
                'required',
                'string',
                'regex:/\A[a-zA-Z0-9:_-]{1,150}\z/',
            ],

            'arguments' => [
                'present',
                'array',
                'list',
                'max:2',
            ],

            'arguments.*' => [
                'string',
                function ($attribute, $value, $fail) {
                    if (
                        is_string($value)
                        && strlen($value) > 4096
                    ) {
                        $fail(
                            'Each argument must not exceed 4096 bytes.'
                        );
                    }
                },
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $command = $this->input('command');

                $arguments = $this->input(
                    'arguments',
                    []
                );

                $expected = self::ALLOWED_OPERATIONS[
                    $command
                ];

                if (count($arguments) !== $expected) {
                    $validator->errors()->add(
                        'arguments',
                        "Command {$command} requires "
                        . "{$expected} argument(s)."
                    );

                    return;
                }

                if ($command === 'ZADD') {
                    $score = $arguments[0];

                    if (
                        !is_numeric($score)
                        || !is_finite((float) $score)
                    ) {
                        $validator->errors()->add(
                            'arguments.0',
                            'The score must be a finite number.'
                        );
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'command.required' =>
                'Please select a Redis command.',

            'command.in' =>
                'The selected Redis command is not allowed.',

            'key.required' =>
                'Please enter a Redis key.',

            'key.regex' =>
                'The key must contain 1 to 150 permitted characters.',

            'arguments.array' =>
                'Arguments must be provided as an array.',

            'arguments.list' =>
                'Arguments must be provided as an ordered list.',

            'arguments.max' =>
                'A maximum of two arguments is allowed.',

            'arguments.*.string' =>
                'Each argument must be a string.',
        ];
    }

    public function command(): string
    {
        return $this->validated('command');
    }

    public function redisKey(): string
    {
        return $this->validated('key');
    }

    public function arguments(): array
    {
        return $this->validated('arguments', []);
    }
}
