<?php

return [

    /*
    |--------------------------------------------------------------------------
    | RabbitMQ Connection
    |--------------------------------------------------------------------------
    */

    'host' => env('RABBITMQ_HOST', 'rabbitmq'),

    'port' => (int) env('RABBITMQ_PORT', 5672),

    'user' => env('RABBITMQ_USER'),

    'password' => env('RABBITMQ_PASSWORD'),

    'vhost' => env('RABBITMQ_VHOST', '/'),

    /*
    |--------------------------------------------------------------------------
    | Connection Settings
    |--------------------------------------------------------------------------
    */

    'connection_timeout' => (float) env(
        'RABBITMQ_CONNECTION_TIMEOUT',
        5
    ),

    'read_write_timeout' => (float) env(
        'RABBITMQ_READ_WRITE_TIMEOUT',
        65
    ),

    'heartbeat' => (int) env(
        'RABBITMQ_HEARTBEAT',
        30
    ),

    /*
    |--------------------------------------------------------------------------
    | Management API
    |--------------------------------------------------------------------------
    */

    'management' => [

        'scheme' => env(
            'RABBITMQ_MANAGEMENT_SCHEME',
            'http'
        ),

        'host' => env(
            'RABBITMQ_MANAGEMENT_HOST',
            env('RABBITMQ_HOST', 'rabbitmq')
        ),

        'port' => (int) env(
            'RABBITMQ_MANAGEMENT_PORT',
            15672
        ),

        'timeout' => (int) env(
            'RABBITMQ_MANAGEMENT_TIMEOUT',
            5
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | Consumer Configuration
    |--------------------------------------------------------------------------
    */

    'consumer' => [

        'prefetch_count' => max(
            1,
            (int) env('RABBITMQ_PREFETCH_COUNT', 1)
        ),

        'processing_delay' => max(
            0,
            (int) env('RABBITMQ_PROCESSING_DELAY', 5)
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | Publisher Configuration
    |--------------------------------------------------------------------------
    */

    'publisher' => [

        'confirmation_timeout' => (int) env(
            'RABBITMQ_CONFIRMATION_TIMEOUT',
            5
        ),

        'mandatory' => true,

        'persistent' => true,

    ],

    /*
    |--------------------------------------------------------------------------
    | EventFlow Lab Configuration
    |--------------------------------------------------------------------------
    */

    'lab' => [

        'resource_prefix' => 'eventflow.',

        'maximum_batch_size' => 100,

        'maximum_inspection_limit' => 100,

        'retry_delays' => [
            5000,
            15000,
            30000,
        ],

    ],

];
