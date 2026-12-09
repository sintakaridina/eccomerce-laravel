# ADR-003: High-Traffic Redis Caching & Protection Patterns

- **Status:** Accepted
- **Date:** 2026-12-09

## Context
During flash sales and high-traffic browsing, naive caching suffers from three classic failure modes:
- **Cache Stampede (Thundering Herd):** Hundreds of concurrent requests miss the same expired hot product key and hammer PostgreSQL simultaneously.
- **Cache Avalanche:** Bulk-loaded keys expire at the exact same second.
- **Cache Penetration:** Malicious or broken clients request non-existent slugs repeatedly, bypassing the cache.
- **Blocking Invalidation:** Calling `KEYS *` in Redis blocks the single-threaded event loop.

## Decision
We implement a unified Redis 7 caching layer with:
1. **Versioned Namespace Invalidation (`catalog:version`)** — `INCR` invalidates all catalog/search keys in $O(1)$.
2. **Singleflight / Distributed Mutex Lock** — coalesces concurrent misses on hot keys.
3. **Random ±15% TTL Jitter** — spreads expirations smoothly.
4. **Negative Caching (`__NULL__`, TTL 30s)** — absorbs repeated 404 lookups.
5. **Atomic Sliding-Window Rate Limiting** — protects auth, search, and checkout endpoints.

## Consequences
- **Positive:** Predictable sub-5ms p95 latency on catalog reads and resilient behavior under flash-sale traffic spikes.
- **Negative:** Slight staleness window (up to TTL) for non-versioned keys and minor memory overhead for versioned old keys until natural LRU/TTL eviction.
