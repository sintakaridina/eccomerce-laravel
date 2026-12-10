# E-Commerce Platform — Laravel 12 Edition (`ecommerce-laravel`)

Production-grade high-traffic e-commerce platform built with **Laravel 12 / PHP 8.4 (Modular Monolith Clean Architecture)**, **Polyglot PostgreSQL 17 + MySQL 8.4**, **Redis 7**, **Stripe & Adyen Payment Sandbox Mock**, **MinIO S3 Mock**, **Nuxt UI Shop Frontend**, **Sentry Observability**, and **Jenkins + Docker CI/CD**.

## Quick Start (Docker Compose)

```bash
docker compose up --build
```

| Service | URL |
| :--- | :--- |
| **Nuxt UI Shop Storefront** | http://localhost:3000 |
| **Laravel REST API (`/api/v1`)** | http://localhost:8080 |
| **Payment Sandbox Simulator (Stripe & Adyen)** | http://localhost:4001 |
| **MinIO S3 Console** (`minioadmin` / `minioadmin`) | http://localhost:9001 |

## Running Tests

```bash
# 1. Laravel Unit Tests (via Docker)
docker compose build api
docker compose run --rm api vendor/bin/phpunit --testsuite Unit

# 2. Payment Mock Tests
cd services/payment-mock && node --test tests/payment-mock.test.ts

# 3. Full Integration Tests
docker compose up -d postgres mysql redis minio minio-init payment-mock api
docker compose exec -T -e RUN_INTEGRATION_TESTS=1 api vendor/bin/phpunit --testsuite Integration
```

## Running Local Jenkins CI/CD

```bash
docker compose -f docker-compose.jenkins.yml up --build -d
```

Open `http://localhost:8090` → **New Item** → **Pipeline** → **Pipeline script from SCM (Git)** → Repository URL `/workspace` (or your Git remote URL), Script Path `Jenkinsfile` → **Build Now**.

## Documentation
- [OpenAPI 3.1 Contract](docs/openapi.yaml)
- [Database ERD & Indexing Guide](docs/ERD.md)
- [System Architecture & High-Traffic Caching](docs/ARCHITECTURE.md)
- [Payment Test Cards & Promo Codes](docs/PAYMENT_TEST_CARDS.md)
- [Git Branching, Jenkins CI/CD & VPS Deployment Guide](docs/CICD_VPS_DEPLOY.md)
- [Architecture Decision Records (ADRs)](docs/ADR/)
