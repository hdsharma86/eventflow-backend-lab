# EventFlow — Event-Driven Backend Lab

A hands-on backend engineering project designed to explore event-driven architecture, distributed systems, caching, message queues, event streaming, infrastructure monitoring and application performance using Laravel, Vue.js and Docker.

## Project Overview

EventFlow is an experimental order management platform focused on understanding how modern backend systems communicate, scale, handle failures and process asynchronous workloads.

Rather than focusing exclusively on traditional CRUD operations, this project explores the engineering challenges involved in building reliable, scalable and maintainable backend applications.

The project is being developed incrementally, with practical experiments, automated tests, infrastructure monitoring and technical documentation.

## Dashboard Preview

![EventFlow System Overview](docs/screenshots/system-overview.png)

## Project Objectives

- Understand containerized application architecture using Docker.
- Implement efficient caching strategies using Redis.
- Explore asynchronous background processing using RabbitMQ.
- Understand event-driven architecture using Apache Kafka.
- Implement reliable communication between application components.
- Explore infrastructure monitoring and observability.
- Understand fault isolation and graceful degradation.
- Compare database and cache performance.
- Implement reliable event processing patterns.
- Maintain clean, modular and testable application architecture.

## Technology Stack

| Technology | Purpose | Status |
|---|---|---|
| PHP 8.4 | Backend programming language | Implemented |
| Laravel 13 | Backend application framework | Implemented |
| Vue.js 3 | Frontend application | Implemented |
| Vue Router | Client-side routing | Implemented |
| Tailwind CSS 4 | User interface styling | Implemented |
| Vite | Frontend build tooling | Implemented |
| MySQL 8.4 | Relational database | Implemented |
| Redis 8 | Caching and in-memory data storage | Implemented |
| RabbitMQ | Message queuing and background processing | Planned |
| Apache Kafka | Event streaming and distributed communication | Planned |
| Docker | Application containerization | Implemented |
| Docker Compose | Local infrastructure orchestration | Implemented |
| PHPUnit | Automated application testing | Test suite added |
| GitHub Actions | Continuous integration | Planned |

## System Architecture

### Current Architecture

```mermaid
flowchart TD
    A["Vue.js Application"]
    B["Laravel REST API"]
    C[("MySQL")]
    D[("Redis")]
    E["Transactional Outbox"]
    F["Apache Kafka"]
    G["Inventory Consumer"]
    H["Analytics Consumer"]
    I["Notification Consumer"]
    J["RabbitMQ"]
    K["Background Workers"]
    L["Email Notifications"]
    M["Invoice Generation"]

    A --> B
    B --> C
    B --> D
    C --> E
    E --> F
    F --> G
    F --> H
    F --> I
    I --> J
    J --> K
    K --> L
    K --> M
```



## RabbitMQ Lab

An interactive messaging and reliability laboratory built using
Laravel, Vue.js, RabbitMQ, Redis and Docker.

The lab combines native AMQP programming with an interactive
monitoring dashboard to demonstrate distributed messaging
and asynchronous processing patterns.

### Native RabbitMQ Implementation

- AMQP connections and channels
- Message producers and consumers
- Virtual hosts
- Durable and temporary queues
- Direct, fanout, topic and headers exchanges
- Routing keys and bindings
- Manual acknowledgements
- Consumer prefetch
- Horizontal worker scaling
- Publisher confirms
- Mandatory publishing
- Dead-letter exchanges and queues
- Retry mechanisms
- Redis-backed idempotency
- Consumer failure and recovery
- Message prioritization
- RPC request-response pattern

### Interactive Dashboard

- Broker health and connectivity
- Exchange explorer
- Queue monitoring
- Binding explorer
- Message publishing playground
- Consumer monitoring
- Message rate statistics
- Live architecture and topology explorer

### Reliability Experiments

| Experiment | Learning Objective |
|---|---|
| Acknowledgement | Understand ACK, NACK and message requeueing |
| Dead Letter | Handle rejected and expired messages |
| Retry | Recover from temporary processing failures |
| Idempotency | Prevent duplicate business operations |
| Consumer Recovery | Recover unacknowledged messages |
| Message Priority | Compare FIFO and priority-based delivery |

### Message Flow

```mermaid
flowchart TD
    A[Laravel Producer] --> B[RabbitMQ Exchange]
    B -->|Routing Key| C[Orders Queue]
    B -->|Routing Key| D[Payments Queue]
    B -->|Routing Key| E[Notifications Queue]
    C --> F[Order Consumer]
    D --> G[Payment Consumer]
    E --> H[Notification Consumer]
    F --> I[Acknowledgement]
    G --> I
    H --> I
```

### Automated Integration Testing

The RabbitMQ integration suite communicates with real Docker
services and validates broker connectivity, message delivery,
reliability behaviour and REST API integration.

Latest local test results:

- Tests: 16 passed
- Assertions: 55
- Execution time: 8.09 seconds

Run the integration tests:

```bash
docker compose exec app php artisan test --filter=RabbitMQLabIntegrationTest
```

### Engineering Concepts

- Asynchronous processing
- Service decoupling
- Distributed messaging
- Horizontal scalability
- Fault tolerance
- At-least-once delivery patterns
- Eventual consistency
- Idempotent message processing
- Infrastructure observability

### Implementation Scope

This laboratory is designed for backend engineering education,
hands-on experimentation and technical interview preparation.
It demonstrates messaging patterns in a local Docker environment
rather than claiming to be a production-ready RabbitMQ cluster.
