# AI-Driven Feedback Pipeline

Vanilla PHP 8.2 microservice that ingests customer feedback over REST, processes it
asynchronously through a **self-hosted** Ollama LLM, and stores structured insights in
PostgreSQL. No frameworks, no paid AI APIs.

## Architecture

5 containers on one bridge network (`feedback-net`):

- **nginx** → **php-fpm** — the REST API (returns `202` immediately)
- **redis** — reliable queue (`BLMOVE`) + idempotency keys
- **postgres** — durable system of record (tasks + results)
- **worker** — PHP daemon: reserve → analyze (Ollama) → complete → ack, + reaper
- **ollama** — local LLM (`llama3.1:8b`), pulled automatically on first boot

> **Why Redis *and* Postgres** (one above the spec minimum): Redis is the ephemeral broker,
> Postgres the durable record. Splitting them keeps the queue fast and the data safe.

## Run it

```bash
cp .env.example .env
docker compose up --build
```

First boot pulls `llama3.1:8b` (several GB) — watch `docker compose logs -f ollama` until
you see "Model ready". The API is on `http://localhost:8080`.

## Lifecycle (curl)

```bash
# 1) Submit feedback (202 + task_id). Idempotency-Key is required.
curl -i -X POST http://localhost:8080/api/v1/feedback \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: demo-001' \
  -d '{"customer_id":1234,"feedback_text":"Your app crashes every time I open the cart screen on v2.1."}'

# 2) Poll status (pending → processing → completed)
curl -s http://localhost:8080/api/v1/feedback/<task_id> | jq

# 3) Replay: same key + same body → same task_id, no duplicate
curl -i -X POST http://localhost:8080/api/v1/feedback \
  -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-001' \
  -d '{"customer_id":1234,"feedback_text":"Your app crashes every time I open the cart screen on v2.1."}'

# Conflict: same key + different body → 409
curl -i -X POST http://localhost:8080/api/v1/feedback \
  -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-001' \
  -d '{"customer_id":1234,"feedback_text":"different text"}'
```

Completed response includes the original payload and:

```json
{ "sentiment": "negative", "category": "bug", "urgency_score": 4, "summary": "..." }
```

## Tests

```bash
composer install
vendor/bin/phpunit
```

Covered: idempotency state machine, schema validation/retry, queue reliability (crash → reaper → complete).

## Reliability design

- **Idempotency** — atomic `SET NX`; key is a state machine (`reserved` → `committed`).
  Same key+payload replays; different payload `409`; in-flight window `409 + Retry-After`.
- **Ordering** — `LPUSH` only *after* the Postgres row is committed (no task-not-found race).
- **At-least-once** — completion is a guarded conditional `UPDATE` (idempotent, lock-free).
- **Crash safety** — `BLMOVE` to a processing list; a DB-timed reaper requeues stuck jobs.
- **Poison messages** — `attempts > MAX_ATTEMPTS` → `failed` (dead-letter), never re-looped.
- **Daemon hygiene** — `SIGTERM`/`SIGINT` graceful shutdown, PDO reconnect, periodic recycle.
- **Prompt injection** — feedback is delimited DATA; Ollama's `format=<schema>` constrains
  the model output to the JSON schema regardless of feedback content, neutralising structural
  injection at the transport layer; server-side schema validation adds a second guard.
  A further hardening would be a random nonce in the `<<<FEEDBACK` delimiter (e.g.
  `<<<FEEDBACK_a3f9b2`) so feedback containing the literal delimiter string cannot break out.

## Trade-offs & what I'd add for production

This is a hand-rolled reliable queue. In production I'd evolve it:

- **Streaming-heartbeat liveness.** A blind visibility timer can requeue a slow-but-live job
  (Ollama cold start). Fix: stream the generation and refresh a `ZSET` score per chunk; ACK
  becomes `LREM`+`ZREM`. A heartbeat can't beat while blocked on a synchronous socket —
  streaming is what makes the beat possible.
- **Reaper reconciliation.** `BLMOVE`+`ZADD` aren't atomic; the reaper must requeue on both
  "stale score" and "in processing list but missing from the ZSET".
- **Redis Streams** (`XREADGROUP`/`XACK`/`XAUTOCLAIM`) give this natively — *but* `XAUTOCLAIM`
  reclaims by idle-time (the same blind timer), so periodic self-`XCLAIM` is still needed. The
  heartbeat insight is fundamental, not list-specific. I chose a list to demonstrate the mechanics.
- Lua-atomic multi-ops; circuit breaker/backoff on Ollama; full observability (correlation
  IDs, metrics, `/health`+`/ready`); horizontal workers with a distributed/leader-elected reaper;
  a dedicated DLQ; the Outbox pattern for absolute DB↔queue atomicity.
