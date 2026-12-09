# ADR-005: Local Payment (Stripe & Adyen) and S3 (MinIO) Sandboxing

- **Status:** Accepted
- **Date:** 2026-12-09

## Context
Production Stripe, Adyen, and AWS S3 credentials are not available during local development and automated CI pipelines. Mocking these purely inside unit tests hides integration bugs in HTTP serialization, HMAC webhook verification, circuit breaking, and S3 multipart uploads.

## Decision
1. **Payment Sandbox Mock (`services/payment-mock`):** A lightweight Node.js/TypeScript Fastify service simulating Stripe (`/stripe/v1/payment_intents`, `/refunds`) and Adyen (`/adyen/v71/payments`, `/refunds`) APIs, real HMAC-SHA256 webhook signatures, and an interactive simulator UI for success, decline, 3DS, timeout, and refund scenarios.
2. **S3 Mock (MinIO):** Official MinIO container with auto-initialized `ecommerce-media` bucket, accessed via real AWS S3 SDKs (`aws-sdk-go-v2` and `league/flysystem-aws-s3-v3`).

## Consequences
- **Positive:** Switching to production Stripe, Adyen, or AWS S3 requires changing only environment variables (base URLs, keys, and webhook secrets) with zero code changes; CI integration tests exercise real HTTP and S3 wire protocols.
- **Negative:** Adds two lightweight containers to `docker-compose.yml`.
