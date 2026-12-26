<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use PhpAmqpLib\Wire\AMQPTable;
use Illuminate\Support\Facades\Redis;

class RabbitMQReliabilityService
{
    public function __construct(
        private readonly RabbitMQConnectionFactory $factory
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Run acknowledgement experiment
    |--------------------------------------------------------------------------
    */

    public function runAcknowledgement(
        string $action
    ): array {
        $allowedActions = [
            'ack',
            'nack_requeue',
            'nack_discard',
        ];

        if (!in_array($action, $allowedActions, true)) {
            throw new InvalidArgumentException(
                'Invalid acknowledgement experiment.'
            );
        }

        $startedAt = hrtime(true);

        $experimentId = (string) Str::uuid();

        $queueName =
            "eventflow.lab.reliability.{$experimentId}";

        $steps = [];

        $recordStep = function (
            string $event,
            string $description,
            array $data = []
        ) use (&$steps, $startedAt): void {
            $steps[] = [
                'event' => $event,

                'description' => $description,

                'data' => $data,

                'elapsed_ms' => round(
                    (hrtime(true) - $startedAt) / 1_000_000,
                    3
                ),
            ];
        };

        $result = $this->factory->withChannel(
            function (AMQPChannel $channel) use (
                $action,
                $experimentId,
                $queueName,
                $recordStep
            ): array {

                /*
                |--------------------------------------------------------------------------
                | Create isolated temporary queue
                |--------------------------------------------------------------------------
                */

                $channel->queue_declare(
                    $queueName,
                    false, // Passive
                    false, // Durable
                    true,  // Exclusive
                    true   // Auto-delete
                );

                $recordStep(
                    'queue.created',
                    'Temporary exclusive queue created.',
                    [
                        'queue' => $queueName,
                        'exclusive' => true,
                        'durable' => false,
                        'auto_delete' => true,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Create and publish message
                |--------------------------------------------------------------------------
                */

                $payload = [
                    'event' => 'reliability.experiment',
                    'experiment_id' => $experimentId,
                    'action' => $action,
                    'created_at' => now()->toIso8601String(),
                ];

                $message = new AMQPMessage(
                    json_encode(
                        $payload,
                        JSON_THROW_ON_ERROR
                    ),
                    [
                        'content_type' => 'application/json',

                        'delivery_mode' =>
                            AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,

                        'message_id' => $experimentId,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Publish through default exchange
                |--------------------------------------------------------------------------
                */

                $channel->basic_publish(
                    $message,
                    '',
                    $queueName
                );

                $recordStep(
                    'message.published',
                    'Publish command sent to the default exchange.',
                    [
                        'message_id' => $experimentId,
                        'routing_key' => $queueName,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Retrieve message with manual acknowledgement
                |--------------------------------------------------------------------------
                */

                $delivery = $this->waitForMessage(
                    $channel,
                    $queueName
                );

                if ($delivery === null) {
                    throw new RuntimeException(
                        'Experiment message was not delivered.'
                    );
                }

                $deliveryTag = $delivery->getDeliveryTag();

                $recordStep(
                    'message.delivered',
                    'Message retrieved with manual acknowledgement.',
                    [
                        'delivery_tag' => $deliveryTag,

                        'redelivered' =>
                            $delivery->isRedelivered(),

                        'ack_required' => true,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Execute selected acknowledgement action
                |--------------------------------------------------------------------------
                */

                switch ($action) {
                    case 'ack':
                        $channel->basic_ack(
                            $deliveryTag,
                            false
                        );

                        $recordStep(
                            'message.acknowledged',
                            'Consumer ACK sent to RabbitMQ.'
                        );

                        break;

                    case 'nack_requeue':
                        $channel->basic_nack(
                            $deliveryTag,
                            false,
                            true
                        );

                        $recordStep(
                            'message.nacked',
                            'Consumer NACK sent with requeue enabled.',
                            [
                                'requeue' => true,
                            ]
                        );

                        break;

                    case 'nack_discard':
                        $channel->basic_nack(
                            $deliveryTag,
                            false,
                            false
                        );

                        $recordStep(
                            'message.nacked',
                            'Consumer NACK sent without requeue.',
                            [
                                'requeue' => false,
                                'dead_letter_exchange' => null,
                            ]
                        );

                        break;
                }

                /*
                |--------------------------------------------------------------------------
                | Verify broker behaviour
                |--------------------------------------------------------------------------
                */

                $nextDelivery = $action === 'nack_requeue'
                    ? $this->waitForMessage(
                        $channel,
                        $queueName
                    )
                    : $channel->basic_get(
                        $queueName,
                        false
                    );

                $messageAvailable = $nextDelivery !== null;

                $redelivered =
                    $nextDelivery?->isRedelivered();

                $sameMessage = $nextDelivery !== null
                    && $nextDelivery->get('message_id')
                        === $experimentId;

                $verified = match ($action) {
                    'ack',
                    'nack_discard' => !$messageAvailable,

                    'nack_requeue' => $messageAvailable
                        && $sameMessage
                        && $redelivered === true,
                };

                $recordStep(
                    'message.verification',
                    match ($action) {
                        'ack' => 'Checked queue after ACK.',

                        'nack_requeue' =>
                            'Checked whether the same message was redelivered.',

                        'nack_discard' =>
                            'Checked queue after NACK without requeue.',
                    },
                    [
                        'message_available' => $messageAvailable,
                        'redelivered' => $redelivered,
                        'same_message' => $sameMessage,
                        'verified' => $verified,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Clean up any remaining delivery
                |--------------------------------------------------------------------------
                */

                if ($nextDelivery !== null) {
                    $channel->basic_ack(
                        $nextDelivery->getDeliveryTag(),
                        false
                    );

                    $recordStep(
                        'message.cleanup',
                        'Remaining experiment delivery acknowledged.'
                    );
                }

                return [
                    'verified' => $verified,

                    'status' => $verified
                        ? 'passed'
                        : 'failed',

                    'verification' => [
                        'message_available' => $messageAvailable,
                        'redelivered' => $redelivered,
                        'same_message' => $sameMessage,
                    ],
                ];
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Connection closed by connection factory
        |--------------------------------------------------------------------------
        */

        $recordStep(
            'experiment.completed',
            'Managed connection closed. Exclusive queue does not persist.'
        );

        return [
            'experiment_id' => $experimentId,

            'experiment' => 'acknowledgement',

            'action' => $action,

            'queue' => $queueName,

            ...$result,

            'steps' => $steps,

            'duration_ms' => round(
                (hrtime(true) - $startedAt) / 1_000_000,
                3
            ),

            'completed_at' => now()->toIso8601String(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Wait for experiment message
    |--------------------------------------------------------------------------
    */

    private function waitForMessage(
        AMQPChannel $channel,
        string $queue,
        int $attempts = 10
    ): ?AMQPMessage {
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $message = $channel->basic_get(
                $queue,
                false
            );

            if ($message !== null) {
                return $message;
            }

            usleep(50_000);
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Run dead-letter experiment
    |--------------------------------------------------------------------------
    */

    public function runDeadLetter(
        string $reason
    ): array {
        if (!in_array($reason, ['rejected', 'expired'], true)) {
            throw new InvalidArgumentException(
                'Invalid dead-letter experiment reason.'
            );
        }

        $startedAt = hrtime(true);

        $experimentId = (string) Str::uuid();

        $prefix =
            "eventflow.lab.reliability.{$experimentId}";

        $sourceQueue = "{$prefix}.source";

        $deadLetterExchange = "{$prefix}.dlx";

        $deadLetterQueue = "{$prefix}.dlq";

        $routingKey = 'failed';

        $ttl = $reason === 'expired' ? 1000 : null;

        $steps = [];

        $recordStep = function (
            string $event,
            string $description,
            array $data = []
        ) use (&$steps, $startedAt): void {
            $steps[] = [
                'event' => $event,

                'description' => $description,

                'data' => $data,

                'elapsed_ms' => round(
                    (hrtime(true) - $startedAt) / 1_000_000,
                    3
                ),
            ];
        };

        $result = $this->factory->withChannel(
            function (AMQPChannel $channel) use (
                $reason,
                $experimentId,
                $sourceQueue,
                $deadLetterExchange,
                $deadLetterQueue,
                $routingKey,
                $ttl,
                $recordStep
            ): array {

                /*
                |--------------------------------------------------------------------------
                | Declare temporary dead-letter exchange
                |--------------------------------------------------------------------------
                */

                $channel->exchange_declare(
                    $deadLetterExchange,
                    'direct',
                    false,
                    false,
                    true
                );

                try {
                    $recordStep(
                        'exchange.created',
                        'Dead-letter exchange declared.',
                        [
                            'exchange' => $deadLetterExchange,
                            'type' => 'direct',
                        ]
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Declare dead-letter queue
                    |--------------------------------------------------------------------------
                    */

                    $channel->queue_declare(
                        $deadLetterQueue,
                        false,
                        false,
                        true,
                        true
                    );

                    $channel->queue_bind(
                        $deadLetterQueue,
                        $deadLetterExchange,
                        $routingKey
                    );

                    $recordStep(
                        'dead_letter_queue.created',
                        'Dead-letter queue created and bound to the exchange.',
                        [
                            'queue' => $deadLetterQueue,
                            'routing_key' => $routingKey,
                        ]
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Configure source queue
                    |--------------------------------------------------------------------------
                    */

                    $arguments = new AMQPTable([
                        'x-dead-letter-exchange' =>
                            $deadLetterExchange,

                        'x-dead-letter-routing-key' =>
                            $routingKey,
                    ]);

                    $channel->queue_declare(
                        $sourceQueue,
                        false,
                        false,
                        true,
                        true,
                        false,
                        $arguments
                    );

                    $recordStep(
                        'source_queue.created',
                        'Source queue configured with dead-letter routing.',
                        [
                            'queue' => $sourceQueue,

                            'dead_letter_exchange' =>
                                $deadLetterExchange,

                            'dead_letter_routing_key' =>
                                $routingKey,
                        ]
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Create experiment message
                    |--------------------------------------------------------------------------
                    */

                    $payload = [
                        'event' => 'reliability.dead_letter',
                        'experiment_id' => $experimentId,
                        'expected_reason' => $reason,
                        'created_at' => now()->toIso8601String(),
                    ];

                    $properties = [
                        'message_id' => $experimentId,

                        'content_type' => 'application/json',

                        'delivery_mode' =>
                            AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,
                    ];

                    if ($ttl !== null) {
                        $properties['expiration'] = (string) $ttl;
                    }

                    $message = new AMQPMessage(
                        json_encode(
                            $payload,
                            JSON_THROW_ON_ERROR
                        ),
                        $properties
                    );

                    $channel->basic_publish(
                        $message,
                        '',
                        $sourceQueue
                    );

                    $recordStep(
                        'message.published',
                        'Experiment message published to the source queue.',
                        [
                            'message_id' => $experimentId,
                            'ttl_ms' => $ttl,
                        ]
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Trigger dead-lettering
                    |--------------------------------------------------------------------------
                    */

                    if ($reason === 'rejected') {
                        $delivery = $this->waitForMessage(
                            $channel,
                            $sourceQueue
                        );

                        if ($delivery === null) {
                            throw new RuntimeException(
                                'Source message was not delivered.'
                            );
                        }

                        $recordStep(
                            'message.delivered',
                            'Message retrieved with manual acknowledgement.',
                            [
                                'delivery_tag' =>
                                    $delivery->getDeliveryTag(),
                            ]
                        );

                        $channel->basic_nack(
                            $delivery->getDeliveryTag(),
                            false,
                            false
                        );

                        $recordStep(
                            'message.rejected',
                            'NACK sent without requeue.',
                            [
                                'requeue' => false,
                            ]
                        );

                    } else {
                        $recordStep(
                            'message.expiration_pending',
                            'Waiting for the message TTL to expire.',
                            [
                                'ttl_ms' => $ttl,
                            ]
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Retrieve dead-lettered message
                    |--------------------------------------------------------------------------
                    */

                    $deadMessage = $this->waitForMessage(
                        $channel,
                        $deadLetterQueue,
                        60
                    );

                    $headers = [];

                    $receivedMessageId = null;

                    $observedReason = null;

                    $observedSourceQueue = null;

                    $deadLetterCount = null;

                    $receivedPayload = null;

                    if ($deadMessage !== null) {
                        $receivedMessageId =
                            $deadMessage->get('message_id');

                        $receivedPayload = json_decode(
                            $deadMessage->getBody(),
                            true,
                            512,
                            JSON_THROW_ON_ERROR
                        );

                        if (
                            $deadMessage->has('application_headers')
                        ) {
                            $headers = $deadMessage
                                ->get('application_headers')
                                ->getNativeData();
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | Read broker dead-letter history
                        |--------------------------------------------------------------------------
                        */

                        foreach ($headers['x-death'] ?? [] as $death) {
                            if (!is_array($death)) {
                                continue;
                            }

                            if (
                                ($death['queue'] ?? null)
                                === $sourceQueue
                            ) {
                                $observedReason =
                                    $death['reason'] ?? null;

                                $observedSourceQueue =
                                    $death['queue'] ?? null;

                                $deadLetterCount =
                                    $death['count'] ?? null;

                                break;
                            }
                        }

                        $recordStep(
                            'dead_letter.received',
                            'Message retrieved from the dead-letter queue.',
                            [
                                'queue' => $deadLetterQueue,
                                'reason' => $observedReason,
                                'count' => $deadLetterCount,
                            ]
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Verify experiment
                    |--------------------------------------------------------------------------
                    */

                    $sameMessage =
                        $receivedMessageId === $experimentId;

                    $verified =
                        $deadMessage !== null
                        && $sameMessage
                        && $observedReason === $reason
                        && $observedSourceQueue === $sourceQueue;

                    $recordStep(
                        'dead_letter.verification',
                        'Verified message identity and broker dead-letter reason.',
                        [
                            'message_received' =>
                                $deadMessage !== null,

                            'same_message' => $sameMessage,

                            'expected_reason' => $reason,

                            'observed_reason' => $observedReason,

                            'verified' => $verified,
                        ]
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Acknowledge experimental DLQ message
                    |--------------------------------------------------------------------------
                    */

                    if ($deadMessage !== null) {
                        $channel->basic_ack(
                            $deadMessage->getDeliveryTag(),
                            false
                        );

                        $recordStep(
                            'message.cleanup',
                            'Experimental dead-letter delivery acknowledged.'
                        );
                    }

                    return [
                        'verified' => $verified,

                        'status' => $verified
                            ? 'passed'
                            : 'failed',

                        'verification' => [
                            'message_received' =>
                                $deadMessage !== null,

                            'same_message' => $sameMessage,

                            'expected_reason' => $reason,

                            'observed_reason' => $observedReason,

                            'source_queue' => $observedSourceQueue,

                            'dead_letter_count' => $deadLetterCount,
                        ],

                        'message' => [
                            'message_id' => $receivedMessageId,

                            'payload' => $receivedPayload,

                            'headers' => $headers,
                        ],
                    ];

                } finally {
                    if ($channel->is_open()) {
                        $channel->exchange_delete(
                            $deadLetterExchange
                        );
                    }
                }
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Managed connection cleanup
        |--------------------------------------------------------------------------
        */

        $recordStep(
            'experiment.completed',
            'Temporary exchange cleanup completed and managed connection closed.'
        );

        return [
            'experiment_id' => $experimentId,

            'experiment' => 'dead_letter',

            'reason' => $reason,

            'ttl_ms' => $ttl,

            'topology' => [
                'source_queue' => $sourceQueue,

                'dead_letter_exchange' => $deadLetterExchange,

                'dead_letter_queue' => $deadLetterQueue,

                'routing_key' => $routingKey,
            ],

            ...$result,

            'steps' => $steps,

            'duration_ms' => round(
                (hrtime(true) - $startedAt) / 1_000_000,
                3
            ),

            'completed_at' => now()->toIso8601String(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Run delayed retry experiment
    |--------------------------------------------------------------------------
    */

    public function runRetry(
        int $successOnAttempt = 3
    ): array {
        if (!in_array(
            $successOnAttempt,
            [0, 1, 2, 3],
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid retry experiment configuration.'
            );
        }

        $startedAt = hrtime(true);

        $experimentId = (string) Str::uuid();

        $prefix =
            "eventflow.lab.reliability.{$experimentId}";

        $mainQueue = "{$prefix}.main";
        $retryQueue = "{$prefix}.retry";
        $failureQueue = "{$prefix}.failure";

        $maxAttempts = 3;

        $retryDelay = 1000;

        $steps = [];

        $recordStep = function (
            string $event,
            string $description,
            array $data = []
        ) use (&$steps, $startedAt): void {
            $steps[] = [
                'event' => $event,

                'description' => $description,

                'data' => $data,

                'elapsed_ms' => round(
                    (hrtime(true) - $startedAt) / 1_000_000,
                    3
                ),
            ];
        };

        $result = $this->factory->withChannel(
            function (AMQPChannel $channel) use (
                $experimentId,
                $mainQueue,
                $retryQueue,
                $failureQueue,
                $maxAttempts,
                $retryDelay,
                $successOnAttempt,
                $recordStep
            ): array {

                /*
                |--------------------------------------------------------------------------
                | Create final failure queue
                |--------------------------------------------------------------------------
                */

                $channel->queue_declare(
                    $failureQueue,
                    false,
                    false,
                    true,
                    true
                );

                /*
                |--------------------------------------------------------------------------
                | Create main processing queue
                |--------------------------------------------------------------------------
                */

                $channel->queue_declare(
                    $mainQueue,
                    false,
                    false,
                    true,
                    true,
                    false,
                    new AMQPTable([
                        'x-dead-letter-exchange' => '',

                        'x-dead-letter-routing-key' =>
                            $retryQueue,
                    ])
                );

                /*
                |--------------------------------------------------------------------------
                | Create retry queue
                |--------------------------------------------------------------------------
                */

                $channel->queue_declare(
                    $retryQueue,
                    false,
                    false,
                    true,
                    true,
                    false,
                    new AMQPTable([
                        'x-message-ttl' => $retryDelay,

                        'x-dead-letter-exchange' => '',

                        'x-dead-letter-routing-key' =>
                            $mainQueue,
                    ])
                );

                $recordStep(
                    'topology.created',
                    'Main, retry and failure queues created.',
                    [
                        'main_queue' => $mainQueue,

                        'retry_queue' => $retryQueue,

                        'failure_queue' => $failureQueue,

                        'retry_delay_ms' => $retryDelay,

                        'max_attempts' => $maxAttempts,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Publish initial message
                |--------------------------------------------------------------------------
                */

                $payload = [
                    'event' => 'reliability.retry',
                    'experiment_id' => $experimentId,
                    'operation' => 'send_order_email',
                ];

                $message = new AMQPMessage(
                    json_encode(
                        $payload,
                        JSON_THROW_ON_ERROR
                    ),
                    [
                        'message_id' => $experimentId,

                        'content_type' => 'application/json',

                        'delivery_mode' =>
                            AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,
                    ]
                );

                $channel->basic_publish(
                    $message,
                    '',
                    $mainQueue
                );

                $recordStep(
                    'message.published',
                    'Initial message published to the processing queue.',
                    [
                        'message_id' => $experimentId,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Execution state
                |--------------------------------------------------------------------------
                */

                $attempts = [];

                $processed = false;

                $retryLimitReached = false;

                $failureQueueVerified = false;

                $allRetryHopsVerified = true;

                $actualAttempts = 0;

                /*
                |--------------------------------------------------------------------------
                | Process message with bounded retries
                |--------------------------------------------------------------------------
                */

                for (
                    $attempt = 1;
                    $attempt <= $maxAttempts;
                    $attempt++
                ) {
                    $delivery = $this->waitForMessage(
                        $channel,
                        $mainQueue,
                        60
                    );

                    if ($delivery === null) {
                        throw new RuntimeException(
                            "Message unavailable on attempt {$attempt}."
                        );
                    }

                    $actualAttempts = $attempt;

                    $deliveryTag = $delivery->getDeliveryTag();

                    $receivedMessageId =
                        $delivery->get('message_id');

                    $sameMessage =
                        $receivedMessageId === $experimentId;

                    $headers = $delivery->has('application_headers')
                        ? $delivery->get('application_headers')
                            ->getNativeData()
                        : [];

                    $deadLetterHistory =
                        $headers['x-death'] ?? [];

                    /*
                    |--------------------------------------------------------------------------
                    | Verify completed retry cycles
                    |--------------------------------------------------------------------------
                    */

                    $rejectedCount = 0;

                    $expiredCount = 0;

                    foreach ($deadLetterHistory as $death) {
                        if (!is_array($death)) {
                            continue;
                        }

                        if (
                            ($death['queue'] ?? null) === $mainQueue
                            && ($death['reason'] ?? null) === 'rejected'
                        ) {
                            $rejectedCount = (int) ($death['count'] ?? 0);
                        }

                        if (
                            ($death['queue'] ?? null) === $retryQueue
                            && ($death['reason'] ?? null) === 'expired'
                        ) {
                            $expiredCount = (int) ($death['count'] ?? 0);
                        }
                    }

                    $retryHopVerified =
                        $sameMessage
                        && $rejectedCount === ($attempt - 1)
                        && $expiredCount === ($attempt - 1);

                    $allRetryHopsVerified =
                        $allRetryHopsVerified && $retryHopVerified;

                    $recordStep(
                        'processing.attempt',
                        "Processing attempt {$attempt}.",
                        [
                            'attempt' => $attempt,

                            'message_id' => $receivedMessageId,

                            'same_message' => $sameMessage,

                            'rejected_count' => $rejectedCount,

                            'expired_count' => $expiredCount,

                            'retry_hop_verified' => $retryHopVerified,

                            'x-death' => $deadLetterHistory,
                        ]
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Simulate successful business processing
                    |--------------------------------------------------------------------------
                    */

                    $successfulAttempt =
                        $successOnAttempt > 0
                        && $attempt === $successOnAttempt;

                    if ($successfulAttempt) {
                        $channel->basic_ack(
                            $deliveryTag,
                            false
                        );

                        $processed = true;

                        $attempts[] = [
                            'attempt' => $attempt,
                            'status' => 'processed',
                            'message_id' => $receivedMessageId,
                            'rejected_count' => $rejectedCount,
                            'expired_count' => $expiredCount,
                        ];

                        $recordStep(
                            'message.processed',
                            'Simulated processing succeeded and ACK was sent.',
                            [
                                'attempt' => $attempt,
                            ]
                        );

                        break;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Retry limit reached
                    |--------------------------------------------------------------------------
                    */

                    if ($attempt >= $maxAttempts) {
                        $retryLimitReached = true;

                        $recordStep(
                            'retry.exhausted',
                            'Maximum processing attempts reached.',
                            [
                                'max_attempts' => $maxAttempts,
                            ]
                        );

                        $failureProperties = [
                            'message_id' => $receivedMessageId,

                            'content_type' => 'application/json',

                            'delivery_mode' =>
                                AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,
                        ];

                        if ($delivery->has('application_headers')) {
                            $failureProperties['application_headers'] =
                                $delivery->get('application_headers');
                        }

                        $failureMessage = new AMQPMessage(
                            $delivery->getBody(),
                            $failureProperties
                        );

                        /*
                        |--------------------------------------------------------------------------
                        | Route exhausted message to final failure queue
                        |--------------------------------------------------------------------------
                        */

                        $channel->basic_publish(
                            $failureMessage,
                            '',
                            $failureQueue
                        );

                        $terminalDelivery = $this->waitForMessage(
                            $channel,
                            $failureQueue,
                            20
                        );

                        $failureQueueVerified =
                            $terminalDelivery !== null
                            && $terminalDelivery->get('message_id')
                                === $experimentId;

                        if (!$failureQueueVerified) {
                            throw new RuntimeException(
                                'Unable to verify final failure delivery.'
                            );
                        }

                        $channel->basic_ack(
                            $deliveryTag,
                            false
                        );

                        $channel->basic_ack(
                            $terminalDelivery->getDeliveryTag(),
                            false
                        );

                        $attempts[] = [
                            'attempt' => $attempt,
                            'status' => 'exhausted',
                            'message_id' => $receivedMessageId,
                            'rejected_count' => $rejectedCount,
                            'expired_count' => $expiredCount,
                        ];

                        $recordStep(
                            'message.failed',
                            'Final failure queue delivery verified.',
                            [
                                'queue' => $failureQueue,

                                'message_id' => $experimentId,

                                'verified' => $failureQueueVerified,
                            ]
                        );

                        break;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Reject and route message to retry queue
                    |--------------------------------------------------------------------------
                    */

                    $channel->basic_nack(
                        $deliveryTag,
                        false,
                        false
                    );

                    $attempts[] = [
                        'attempt' => $attempt,
                        'status' => 'retrying',
                        'message_id' => $receivedMessageId,
                        'rejected_count' => $rejectedCount,
                        'expired_count' => $expiredCount,
                    ];

                    $recordStep(
                        'message.retry_scheduled',
                        'Message rejected for delayed retry.',
                        [
                            'attempt' => $attempt,

                            'next_attempt' => $attempt + 1,

                            'delay_ms' => $retryDelay,

                            'retry_queue' => $retryQueue,
                        ]
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Verify final outcome
                |--------------------------------------------------------------------------
                */

                $expectedOutcomeReached =
                    $successOnAttempt === 0

                        ? $retryLimitReached
                            && $failureQueueVerified
                            && $actualAttempts === $maxAttempts

                        : $processed
                            && $actualAttempts === $successOnAttempt;

                $verified =
                    $expectedOutcomeReached
                    && $allRetryHopsVerified;

                $recordStep(
                    'retry.verification',
                    'Verified retry cycles and final experiment outcome.',
                    [
                        'verified' => $verified,

                        'processed' => $processed,

                        'actual_attempts' => $actualAttempts,

                        'all_retry_hops_verified' =>
                            $allRetryHopsVerified,
                    ]
                );

                return [
                    'verified' => $verified,

                    'status' => $verified
                        ? 'passed'
                        : 'failed',

                    'outcome' => $processed
                        ? 'processed'
                        : 'exhausted',

                    'statistics' => [
                        'actual_attempts' => $actualAttempts,

                        'retries' => max(
                            0,
                            $actualAttempts - 1
                        ),

                        'retry_limit_reached' =>
                            $retryLimitReached,

                        'failure_queue_verified' =>
                            $failureQueueVerified,

                        'all_retry_hops_verified' =>
                            $allRetryHopsVerified,
                    ],

                    'attempts' => $attempts,
                ];
            }
        );

        $recordStep(
            'experiment.completed',
            'Managed connection closed and temporary queues cleaned up.'
        );

        return [
            'experiment_id' => $experimentId,

            'experiment' => 'delayed_retry',

            'configuration' => [
                'max_attempts' => $maxAttempts,

                'retry_delay_ms' => $retryDelay,

                'success_on_attempt' => $successOnAttempt,
            ],

            'topology' => [
                'main_queue' => $mainQueue,
                'retry_queue' => $retryQueue,
                'failure_queue' => $failureQueue,
            ],

            ...$result,

            'steps' => $steps,

            'duration_ms' => round(
                (hrtime(true) - $startedAt) / 1_000_000,
                3
            ),

            'completed_at' => now()->toIso8601String(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Run idempotency experiment
    |--------------------------------------------------------------------------
    */

    public function runIdempotency(
        bool $enabled = true,
        int $copies = 3
    ): array {
        if ($copies < 2 || $copies > 10) {
            throw new InvalidArgumentException(
                'Message copies must be between 2 and 10.'
            );
        }

        $startedAt = hrtime(true);

        $experimentId = (string) Str::uuid();

        $eventId = (string) Str::uuid();

        $queueName =
            "eventflow.lab.reliability.{$experimentId}.idempotency";

        $redisKey =
            "rabbitmq:idempotency:{$experimentId}";

        $initialStock = 100;

        $quantity = 2;

        $keyTtl = 300;

        $steps = [];

        $recordStep = function (
            string $event,
            string $description,
            array $data = []
        ) use (&$steps, $startedAt): void {
            $steps[] = [
                'event' => $event,

                'description' => $description,

                'data' => $data,

                'elapsed_ms' => round(
                    (hrtime(true) - $startedAt) / 1_000_000,
                    3
                ),
            ];
        };

        /*
        |--------------------------------------------------------------------------
        | Connect to Redis lab database
        |--------------------------------------------------------------------------
        */

        $redis = Redis::connection('lab');

        /*
        |--------------------------------------------------------------------------
        | Initialize isolated inventory state
        |--------------------------------------------------------------------------
        */

        $redis->eval(
            <<<'LUA'
            redis.call('HSET', KEYS[1], 'stock', ARGV[1])

            redis.call('EXPIRE', KEYS[1], ARGV[2])

            return 1
            LUA,
            1,
            $redisKey,
            $initialStock,
            $keyTtl
        );

        $recordStep(
            'redis.initialized',
            'Experimental inventory initialized in Redis.',
            [
                'key' => $redisKey,
                'stock' => $initialStock,
                'ttl_seconds' => $keyTtl,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Atomic idempotency script
        |--------------------------------------------------------------------------
        */

        $script = <<<'LUA'
            local key = KEYS[1]

            local eventId = ARGV[1]

            local quantity = tonumber(ARGV[2])

            local enabled = ARGV[3] == '1'

            local marker = 'processed:' .. eventId

            local stock = tonumber(
                redis.call('HGET', key, 'stock')
            )

            if not stock then
                return redis.error_reply(
                    'Experiment inventory is missing'
                )
            end

            -- Prevent duplicate processing

            if enabled
                and redis.call('HEXISTS', key, marker) == 1
            then
                return {0, stock, stock}
            end

            if stock < quantity then
                return redis.error_reply(
                    'Insufficient experimental stock'
                )
            end

            local updatedStock = stock - quantity

            -- Business update and processed marker
            -- are written together.

            if enabled then
                redis.call(
                    'HSET',
                    key,
                    'stock',
                    updatedStock,
                    marker,
                    '1'
                )
            else
                redis.call(
                    'HSET',
                    key,
                    'stock',
                    updatedStock
                )
            end

            return {1, stock, updatedStock}
            LUA;

        /*
        |--------------------------------------------------------------------------
        | Execute RabbitMQ experiment
        |--------------------------------------------------------------------------
        */

        $result = $this->factory->withChannel(
            function (AMQPChannel $channel) use (
                $redis,
                $redisKey,
                $script,
                $queueName,
                $eventId,
                $enabled,
                $copies,
                $quantity,
                $initialStock,
                $recordStep
            ): array {

                /*
                |--------------------------------------------------------------------------
                | Declare temporary queue
                |--------------------------------------------------------------------------
                */

                $channel->queue_declare(
                    $queueName,
                    false,
                    false,
                    true,
                    true
                );

                $recordStep(
                    'queue.created',
                    'Temporary idempotency experiment queue created.',
                    [
                        'queue' => $queueName,
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | Publish duplicate business events
                |--------------------------------------------------------------------------
                */

                $payload = [
                    'event' => 'order.created',

                    'event_id' => $eventId,

                    'product_id' => 101,

                    'quantity' => $quantity,
                ];

                for ($index = 1; $index <= $copies; $index++) {
                    $message = new AMQPMessage(
                        json_encode(
                            $payload,
                            JSON_THROW_ON_ERROR
                        ),
                        [
                            'message_id' => $eventId,

                            'content_type' => 'application/json',

                            'delivery_mode' =>
                                AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,
                        ]
                    );

                    $channel->basic_publish(
                        $message,
                        '',
                        $queueName
                    );

                    $recordStep(
                        'message.published',
                        "Published copy {$index} of the same event.",
                        [
                            'copy' => $index,

                            'event_id' => $eventId,
                        ]
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Process delivered messages
                |--------------------------------------------------------------------------
                */

                $deliveries = [];

                $processed = 0;

                $duplicatesSkipped = 0;

                for ($index = 1; $index <= $copies; $index++) {
                    $delivery = $this->waitForMessage(
                        $channel,
                        $queueName
                    );

                    if ($delivery === null) {
                        throw new RuntimeException(
                            "Message copy {$index} was not delivered."
                        );
                    }

                    $messageId = $delivery->get('message_id');

                    $body = json_decode(
                        $delivery->getBody(),
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    if (
                        $messageId !== $eventId
                        || ($body['event_id'] ?? null) !== $eventId
                        || ($body['quantity'] ?? null) !== $quantity
                    ) {
                        throw new RuntimeException(
                            'Unexpected experiment message.'
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Execute atomic Redis operation
                    |--------------------------------------------------------------------------
                    */

                    $redisResult = $redis->eval(
                        $script,
                        1,
                        $redisKey,
                        $body['event_id'],
                        $body['quantity'],
                        $enabled ? '1' : '0'
                    );

                    if (
                        !is_array($redisResult)
                        || count($redisResult) !== 3
                    ) {
                        throw new RuntimeException(
                            'Invalid Redis script response.'
                        );
                    }

                    $applied = (int) $redisResult[0] === 1;

                    $stockBefore = (int) $redisResult[1];

                    $stockAfter = (int) $redisResult[2];

                    if ($applied) {
                        $processed++;
                    } else {
                        $duplicatesSkipped++;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Acknowledge after Redis processing
                    |--------------------------------------------------------------------------
                    */

                    $channel->basic_ack(
                        $delivery->getDeliveryTag(),
                        false
                    );

                    $deliveries[] = [
                        'delivery' => $index,

                        'message_id' => $messageId,

                        'status' => $applied
                            ? 'processed'
                            : 'duplicate_skipped',

                        'stock_before' => $stockBefore,

                        'stock_after' => $stockAfter,

                        'stock_deducted' =>
                            $stockBefore - $stockAfter,

                        'ack_sent' => true,
                    ];

                    $recordStep(
                        $applied
                            ? 'event.processed'
                            : 'event.duplicate_skipped',

                        $applied
                            ? 'Inventory update applied.'
                            : 'Duplicate event detected and skipped.',

                        [
                            'delivery' => $index,

                            'event_id' => $messageId,

                            'stock_before' => $stockBefore,

                            'stock_after' => $stockAfter,

                            'ack_sent' => true,
                        ]
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Verify actual Redis inventory state
                |--------------------------------------------------------------------------
                */

                $storedStock = $redis->hget(
                    $redisKey,
                    'stock'
                );

                if (
                    $storedStock === false
                    || $storedStock === null
                ) {
                    throw new RuntimeException(
                        'Unable to verify Redis inventory.'
                    );
                }

                $finalStock = (int) $storedStock;

                $correctStock = $initialStock - $quantity;

                $expectedProcessed = $enabled
                    ? 1
                    : $copies;

                $expectedSkipped = $enabled
                    ? $copies - 1
                    : 0;

                $expectedStock = $initialStock
                    - ($expectedProcessed * $quantity);

                $markerExists = (bool) $redis->hexists(
                    $redisKey,
                    "processed:{$eventId}"
                );

                $verified =
                    $finalStock === $expectedStock
                    && $processed === $expectedProcessed
                    && $duplicatesSkipped === $expectedSkipped
                    && $markerExists === $enabled;

                $recordStep(
                    'inventory.verified',
                    'Actual Redis inventory compared with expected result.',
                    [
                        'expected_stock' => $expectedStock,

                        'actual_stock' => $finalStock,

                        'correct_business_stock' => $correctStock,

                        'verified' => $verified,
                    ]
                );

                return [
                    'verified' => $verified,

                    'status' => $verified
                        ? 'passed'
                        : 'failed',

                    'statistics' => [
                        'messages_published' => $copies,

                        'messages_received' => count($deliveries),

                        'processed' => $processed,

                        'duplicates_skipped' => $duplicatesSkipped,

                        'initial_stock' => $initialStock,

                        'correct_business_stock' => $correctStock,

                        'expected_stock' => $expectedStock,

                        'final_stock' => $finalStock,

                        'total_deducted' =>
                            $initialStock - $finalStock,

                        'excess_deduction' => max(
                            0,
                            $correctStock - $finalStock
                        ),

                        'processed_marker_exists' => $markerExists,

                        'inventory_correct' =>
                            $finalStock === $correctStock,
                    ],

                    'deliveries' => $deliveries,
                ];
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Record experiment completion
        |--------------------------------------------------------------------------
        */

        $recordStep(
            'experiment.completed',
            'RabbitMQ connection closed. Redis state retained temporarily.'
        );

        return [
            'experiment_id' => $experimentId,

            'experiment' => 'idempotency',

            'event_id' => $eventId,

            'queue' => $queueName,

            'redis_key' => $redisKey,

            'redis_connection' => 'lab',

            'redis_ttl_seconds' => $redis->ttl($redisKey),

            'configuration' => [
                'idempotency_enabled' => $enabled,

                'message_copies' => $copies,

                'quantity_per_event' => $quantity,
            ],

            ...$result,

            'steps' => $steps,

            'duration_ms' => round(
                (hrtime(true) - $startedAt) / 1_000_000,
                3
            ),

            'completed_at' => now()->toIso8601String(),
        ];
    }

    public function runRecovery(): array
    {
        $startedAt = hrtime(true);

        $experimentId = (string) Str::uuid();

        $messageId = (string) Str::uuid();

        $queue = "eventflow.lab.reliability.recovery.{$experimentId}";

        $steps = [];

        $record = function (
            string $event,
            string $description,
            array $data = []
        ) use (&$steps, $startedAt): void {
            $steps[] = [
                'event' => $event,
                'description' => $description,
                'data' => $data,
                'elapsed_ms' => round(
                    (hrtime(true) - $startedAt) / 1_000_000,
                    3
                ),
            ];
        };

        return $this->factory->withChannel(
            function (AMQPChannel $channel) use (
                $experimentId,
                $messageId,
                $queue,
                $record,
                &$steps,
                $startedAt
            ): array {
                $channel->queue_declare(
                    queue: $queue,
                    passive: false,
                    durable: true,
                    exclusive: false,
                    auto_delete: false,
                    nowait: false,
                    arguments: new AMQPTable([
                        'x-expires' => 120000,
                    ])
                );

                try {
                    $record(
                        'queue_created',
                        'Temporary recovery queue created.',
                        ['queue' => $queue]
                    );

                    $message = new AMQPMessage(
                        json_encode([
                            'event' => 'order.created',
                            'order_id' => 1001,
                            'message_id' => $messageId,
                        ], JSON_THROW_ON_ERROR),
                        [
                            'message_id' => $messageId,
                            'content_type' => 'application/json',
                        ]
                    );

                    $channel->basic_publish(
                        $message,
                        '',
                        $queue
                    );

                    $record(
                        'message_published',
                        'Order event published to RabbitMQ.',
                        ['message_id' => $messageId]
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Worker A receives without acknowledgement
                    |--------------------------------------------------------------------------
                    */

                    $firstDelivery = $this->factory->withChannel(
                        function (AMQPChannel $worker) use (
                            $queue,
                            $record
                        ): array {
                            $delivery = $this->waitForMessage(
                                $worker,
                                $queue
                            );

                            if ($delivery === null) {
                                throw new RuntimeException(
                                    'Worker A did not receive a message.'
                                );
                            }

                            $result = [
                                'worker' => 'Worker A',
                                'message_id' => $delivery->get(
                                    'message_id'
                                ),
                                'redelivered' => $delivery->isRedelivered(),
                                'acknowledged' => false,
                            ];

                            $record(
                                'worker_a_received',
                                'Worker A received the message without sending ACK.',
                                $result
                            );

                            // Deliberately do not acknowledge.
                            // The managed connection will close.

                            return $result;
                        }
                    );

                    $record(
                        'worker_a_disconnected',
                        'Worker A connection closed with an unacknowledged message.'
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Worker B receives the recovered message
                    |--------------------------------------------------------------------------
                    */

                    $secondDelivery = $this->factory->withChannel(
                        function (AMQPChannel $worker) use (
                            $queue,
                            $record
                        ): array {
                            $delivery = $this->waitForMessage(
                                $worker,
                                $queue
                            );

                            if ($delivery === null) {
                                throw new RuntimeException(
                                    'Worker B did not receive the recovered message.'
                                );
                            }

                            $result = [
                                'worker' => 'Worker B',
                                'message_id' => $delivery->get(
                                    'message_id'
                                ),
                                'redelivered' => $delivery->isRedelivered(),
                                'acknowledged' => false,
                            ];

                            $record(
                                'message_redelivered',
                                'Worker B received the message.',
                                $result
                            );

                            $worker->basic_ack(
                                $delivery->getDeliveryTag()
                            );

                            $result['acknowledged'] = true;

                            $record(
                                'message_acknowledged',
                                'Worker B sent an acknowledgement.'
                            );

                            return $result;
                        }
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Verify recovery
                    |--------------------------------------------------------------------------
                    */

                    $queueState = $channel->queue_declare(
                        $queue,
                        true
                    );

                    $readyMessages = (int) $queueState[1];

                    $verification = [
                        'same_message' =>
                            $firstDelivery['message_id'] === $messageId
                            && $secondDelivery['message_id'] === $messageId,

                        'first_delivery_not_redelivered' =>
                            !$firstDelivery['redelivered'],

                        'first_delivery_unacknowledged' =>
                            !$firstDelivery['acknowledged'],

                        'message_redelivered' =>
                            $secondDelivery['redelivered'],

                        'recovery_acknowledged' =>
                            $secondDelivery['acknowledged'],

                        'queue_empty' => $readyMessages === 0,
                    ];

                    $verified = !in_array(
                        false,
                        $verification,
                        true
                    );

                    $record(
                        'verification_completed',
                        $verified
                            ? 'Message recovery successfully verified.'
                            : 'Message recovery verification failed.',
                        $verification
                    );

                    return [
                        'experiment_id' => $experimentId,
                        'experiment' => 'consumer_recovery',

                        'queue' => $queue,

                        'message_id' => $messageId,

                        'first_delivery' => $firstDelivery,

                        'second_delivery' => $secondDelivery,

                        'verification' => $verification,

                        'verified' => $verified,

                        'status' => $verified
                            ? 'passed'
                            : 'failed',

                        'steps' => $steps,

                        'duration_ms' => round(
                            (hrtime(true) - $startedAt) / 1_000_000,
                            3
                        ),

                        'completed_at' => now()->toISOString(),
                    ];

                } finally {
                    if ($channel->is_open()) {
                        $channel->queue_delete($queue);
                    }
                }
            }
        );
    }

    public function runPriority(): array
    {
        $startedAt = hrtime(true);

        $experimentId = (string) Str::uuid();

        $prefix = "eventflow.lab.reliability.priority.{$experimentId}";

        $fifoQueue = "{$prefix}.fifo";

        $priorityQueue = "{$prefix}.priority";

        $messages = [
            [
                'id' => 'A',
                'task' => 'Generate sales report',
                'priority' => 1,
            ],
            [
                'id' => 'B',
                'task' => 'Process critical alert',
                'priority' => 5,
            ],
            [
                'id' => 'C',
                'task' => 'Update inventory',
                'priority' => 2,
            ],
            [
                'id' => 'D',
                'task' => 'Process payment',
                'priority' => 4,
            ],
            [
                'id' => 'E',
                'task' => 'Send order notification',
                'priority' => 3,
            ],
        ];

        return $this->factory->withChannel(
            function (AMQPChannel $channel) use (
                $experimentId,
                $fifoQueue,
                $priorityQueue,
                $messages,
                $startedAt
            ): array {

                /*
                |--------------------------------------------------------------------------
                | Declare standard FIFO queue
                |--------------------------------------------------------------------------
                */

                $channel->queue_declare(
                    queue: $fifoQueue,
                    passive: false,
                    durable: false,
                    exclusive: true,
                    auto_delete: true,
                    arguments: new AMQPTable([
                        'x-queue-type' => 'classic',
                    ])
                );

                /*
                |--------------------------------------------------------------------------
                | Declare priority-enabled queue
                |--------------------------------------------------------------------------
                */

                $channel->queue_declare(
                    queue: $priorityQueue,
                    passive: false,
                    durable: false,
                    exclusive: true,
                    auto_delete: true,
                    arguments: new AMQPTable([
                        'x-queue-type' => 'classic',
                        'x-max-priority' => 5,
                    ])
                );

                /*
                |--------------------------------------------------------------------------
                | Publish identical messages
                |--------------------------------------------------------------------------
                */

                foreach ([$fifoQueue, $priorityQueue] as $queue) {
                    foreach ($messages as $message) {
                        $channel->basic_publish(
                            new AMQPMessage(
                                json_encode(
                                    $message,
                                    JSON_THROW_ON_ERROR
                                ),
                                [
                                    'message_id' =>
                                        "{$experimentId}:{$message['id']}",

                                    'content_type' => 'application/json',

                                    'priority' => $message['priority'],
                                ]
                            ),
                            '',
                            $queue
                        );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Ensure messages have reached both queues
                |--------------------------------------------------------------------------
                */

                foreach ([$fifoQueue, $priorityQueue] as $queue) {
                    $ready = 0;

                    for ($attempt = 0; $attempt < 20; $attempt++) {
                        $state = $channel->queue_declare(
                            $queue,
                            true
                        );

                        $ready = (int) $state[1];

                        if ($ready === count($messages)) {
                            break;
                        }

                        usleep(50000);
                    }

                    if ($ready !== count($messages)) {
                        throw new RuntimeException(
                            "Messages did not reach queue: {$queue}"
                        );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Retrieve messages using manual acknowledgement
                |--------------------------------------------------------------------------
                */

                $consume = function (string $queue) use (
                    $channel,
                    $messages
                ): array {
                    $deliveries = [];

                    for ($index = 0; $index < count($messages); $index++) {
                        $delivery = $this->waitForMessage(
                            $channel,
                            $queue
                        );

                        if ($delivery === null) {
                            throw new RuntimeException(
                                "Missing message from queue: {$queue}"
                            );
                        }

                        $payload = json_decode(
                            $delivery->getBody(),
                            true,
                            512,
                            JSON_THROW_ON_ERROR
                        );

                        $deliveries[] = [
                            'position' => $index + 1,
                            'id' => $payload['id'],
                            'task' => $payload['task'],
                            'priority' => (int) $delivery->get('priority'),
                        ];

                        $channel->basic_ack(
                            $delivery->getDeliveryTag()
                        );
                    }

                    return $deliveries;
                };

                $fifoDeliveries = $consume($fifoQueue);

                $priorityDeliveries = $consume($priorityQueue);

                /*
                |--------------------------------------------------------------------------
                | Verify delivery order
                |--------------------------------------------------------------------------
                */

                $expectedPriority = $messages;

                usort(
                    $expectedPriority,
                    fn (array $a, array $b): int =>
                        $b['priority'] <=> $a['priority']
                );

                $verification = [
                    'fifo_order_preserved' =>
                        array_column($fifoDeliveries, 'id')
                        === array_column($messages, 'id'),

                    'priority_order_verified' =>
                        array_column($priorityDeliveries, 'id')
                        === array_column($expectedPriority, 'id'),

                    'all_messages_received' =>
                        count($fifoDeliveries) === count($messages)
                        && count($priorityDeliveries) === count($messages),

                    'fifo_queue_empty' =>
                        (int) $channel->queue_declare($fifoQueue, true)[1] === 0,

                    'priority_queue_empty' =>
                        (int) $channel->queue_declare($priorityQueue, true)[1] === 0,
                ];

                $verified = !in_array(
                    false,
                    $verification,
                    true
                );

                return [
                    'experiment_id' => $experimentId,

                    'experiment' => 'message_priority',

                    'queues' => [
                        'fifo' => $fifoQueue,
                        'priority' => $priorityQueue,
                    ],

                    'configuration' => [
                        'queue_type' => 'classic',
                        'max_priority' => 5,
                        'message_count' => count($messages),
                    ],

                    'published' => $messages,

                    'fifo_deliveries' => $fifoDeliveries,

                    'priority_deliveries' => $priorityDeliveries,

                    'verification' => $verification,

                    'verified' => $verified,

                    'status' => $verified
                        ? 'passed'
                        : 'failed',

                    'duration_ms' => round(
                        (hrtime(true) - $startedAt) / 1_000_000,
                        3
                    ),

                    'completed_at' => now()->toISOString(),
                ];
            }
        );
    }
}
