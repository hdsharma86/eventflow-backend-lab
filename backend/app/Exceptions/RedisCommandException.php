<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class RedisCommandException extends RuntimeException
{
    public function __construct(
        private readonly string $command,
        private readonly string $redisError,
        ?Throwable $previous = null
    ) {
        parent::__construct(
            "Redis command {$command} failed: {$redisError}",
            0,
            $previous
        );
    }

    public function getCommand(): string
    {
        return $this->command;
    }

    public function getRedisError(): string
    {
        return $this->redisError;
    }

    public function getErrorType(): string
    {
        $error = strtoupper(
            trim($this->redisError)
        );

        if (str_starts_with($error, 'WRONGTYPE')) {
            return 'WRONGTYPE';
        }

        if (str_starts_with($error, 'ERR')) {
            return 'ERR';
        }

        return 'UNKNOWN';
    }

    public function getUserMessage(): string
    {
        return match ($this->getErrorType()) {
            'WRONGTYPE' =>
                'The selected command is incompatible with the Redis key type.',

            'ERR' =>
                'Redis rejected the command. Please check the key and arguments.',

            default =>
                'The Redis command could not be executed.',
        };
    }
}
