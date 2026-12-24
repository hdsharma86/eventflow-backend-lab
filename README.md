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