# Payment Sandbox & Test Cards Guide

This document lists the dummy test cards, promo codes, and webhook simulator flows available in local development and CI environments.

## 1. Stripe Test Cards

| Scenario | Card Number | Expiry | CVC | Expected Flow & Outcome |
| :--- | :--- | :--- | :--- | :--- |
| **Success (Visa)** | `4242 4242 4242 4242` | `12/28` | `424` | Dispatches signed `payment_intent.succeeded` webhook → Order transitions to `paid`, reserved stock is committed |
| **Declined** | `4000 0000 0000 0002` | `12/28` | `111` | Dispatches signed `payment_intent.payment_failed` webhook → Order transitions to `cancelled`, reserved stock is released back to `stock_available` |
| **Pending / 3DS** | `4000 0000 0000 3220` | `12/28` | `322` | Order stays `pending_payment`; approve, decline, or refund manually at `http://localhost:4001` (or wait 15m for automatic unpaid order expiry) |

## 2. Adyen Test Cards

| Scenario | Card Number | Expiry | CVC | Expected Flow & Outcome |
| :--- | :--- | :--- | :--- | :--- |
| **Authorised (Visa)** | `4111 1111 1111 1111` | `03/30` | `737` | Dispatches HMAC-signed `AUTHORISATION` (`success=true`) notification → Order transitions to `paid`, reserved stock is committed |
| **Refused** | `4111 1111 1111 0000` | `03/30` | `000` | Dispatches HMAC-signed `AUTHORISATION` (`success=false`) notification → Order transitions to `cancelled`, reserved stock is released |
| **Pending / 3DS** | `5500 0000 0000 0004` | `03/30` | `737` | Order stays `pending_payment`; approve, decline, or refund manually at `http://localhost:4001` |

## 3. Cart Promo Codes

| Code | Discount |
| :--- | :--- |
| `WELCOME10` | 10% off subtotal |
| `NUXT15` | 15% off subtotal |
| `SAVE20` | 20% off subtotal |

## 4. Manual Webhook & Fault Injection Simulator (`http://localhost:4001`)

Open `http://localhost:4001` in your browser to:
- Inspect all initiated Stripe & Adyen payments.
- Manually trigger **Approve**, **Decline**, or **Refund** signed HMAC-SHA256 webhooks.
- Toggle **Fault Injection (HTTP 500)** to verify backend exponential retry, compensating stock release, and circuit breaker protection.
