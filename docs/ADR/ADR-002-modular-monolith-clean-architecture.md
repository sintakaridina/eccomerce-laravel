# ADR-002: Modular Monolith with Clean / Hexagonal Architecture

- **Status:** Accepted
- **Date:** 2026-12-09

## Context
We must deliver two separate repositories (`ecommerce-laravel` and `ecommerce-go`) that uphold strict clean code, human readability, high testability, and future scalability without introducing premature distributed-systems overhead.

## Decision
Both repositories follow a **Modular Monolith** organized into 8 bounded domain modules (`Catalog`, `Search`, `Customer`, `Cart`, `Checkout`, `Order`, `Payment`, `Media`), each strictly layered into:
1. `Domain` (entities, value objects, errors, interfaces)
2. `Application` (use cases, DTOs)
3. `Infrastructure` (DB repos, Redis, S3, Payment gateways, Sentry, Logger)
4. `Delivery / HTTP` (handlers/controllers, middleware, validation, RFC 7807 errors)

## Consequences
- **Positive:** Business rules are 100% framework-agnostic and unit-testable in milliseconds; clear module boundaries make extracting any module (e.g., Payment or Search) into a standalone microservice straightforward later; cognitive load for human engineers stays low.
- **Negative:** Requires explicit interfaces and DTO mapping between layers, slightly increasing initial file count compared to active-record MVC.
