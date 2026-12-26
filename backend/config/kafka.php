<?php

return [

    'host' => env('KAFKA_HOST', 'kafka'),

    'port' => (int) env('KAFKA_PORT', 29092),

    'connection_timeout' => (float) env(
        'KAFKA_CONNECTION_TIMEOUT',
        3
    ),

];
