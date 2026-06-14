# AI-Driven Feedback Pipeline — Design Spec

**Date:** 2026-06-14
**Status:** ✅ Locked (design) — ready for implementation plan
**Context:** Senior PHP take-home. Constraints: Vanilla PHP 8.2+, no heavy frameworks
(no Laravel/Symfony), fully containerized, async processing, self-hosted LLM via Ollama,
no third-party paid AI APIs. Time budget: ~4 hours.

---

## 1. Goal & Scope

Build a clean microservice that accepts customer feedback over REST, enqueues it,
processes the text asynchronously through a **self-hosted LLM** (Ollama), and persists
**structured insights** to a database.

**Ambition level (locked):** Lean + focused tests. High-quality code throughout, plus 3
critical tests. NOT maximal gold-plating — advanced reliability is documented as production
trade-offs (see §9) rather than built, to guarantee a submission that *runs clean* within
the time budget.

**Code standard (locked):** Every class and every function/method carries a doc comment
explaining purpose, params, and return. `declare(strict_types=1)` in every file.

---

## 2. The MVP Cut-Line (locked)

The honest senior judgment: a working, correct-under-normal-operation system + a sharp
trade-offs section beats a half-built distributed-systems masterpiece in a 4-hour slot.

| ✅ BUILD (cheap + critical) | 📝 DOCUMENT in Trade-offs (expensive) |
|---|---|
| Correct ordering: `INSERT` → then `LPUSH` | Streaming-heartbeat liveness (`ZSET`, score per chunk) |
| **Guarded completion** (atomic conditional `UPDATE`) | Reaper that reconciles `processing` list ↔ heartbeat `ZSET` |
| Idempotency state machine: `reserved` → `committed` | Migration to **Redis Streams** (`XREADGROUP`/`XACK`/`XAUTOCLAIM`) |
| Poison handling: `attempts > N` → dead-letter | Distributed reaper / leader election / Lua-atomic claim |
| Simple reaper with a **generous** visibility timeout | Circuit breaker + backoff on Ollama; full observability |

---

## 3. Architectural Decisions (locked)

| Decision | Choice | Rationale |
|---|---|---|
| Language | Vanilla PHP 8.2+, `strict_types=1` | Spec requirement; show fundamentals |
| Framework | None — hand-rolled Router + DI Container | Spec hint; demonstrates depth |
| Composer deps | `predis/predis`, `vlucas/phpdotenv` only | Minimal, justified |
| Architecture | Layered + Hexagonal (Ports & Adapters) | Domain depends on interfaces, not infra — testable, swappable. **Not MVC** (no View; headless service) |
| Broker | Redis (queue + idempotency keys w/ TTL) | Ephemeral, atomic ops, blocking pop |
| System of record | PostgreSQL (tasks + results) | Durable; tells the "structured insights to a database" story |
| Queue primitive | `BLMOVE queue processing LEFT RIGHT` | Reliable queue; **not** deprecated `BRPOPLPUSH` (gone since Redis 6.2) |
| Queue impl | Hand-rolled list (not Redis Streams) | Demonstrates the mechanics Streams hides; spec hinted at a list. README notes: *"this is hand-rolled Streams; chose a list to show the mechanics."* |
| LLM model | `llama3.1:8b` (configurable via env) | Strong structured-output, balanced speed/quality |
| Structured output | Ollama `format=<JSON Schema>` + few-shot + `temperature:0` + `keep_alive` | Forces valid JSON from a local model — the hard part |

**Container count:** 5 (nginx, php-fpm, redis, postgres, ollama). One above the spec's
minimum because we split ephemeral broker (Redis) from durable record (Postgres) —
a deliberate decision documented in the README so it reads as judgment, not over-engineering.

---

## 4. Data Flow (authoritative sequence)

### Synchronous path (inside the HTTP request, returns 202)
```
1  Client → API      POST /api/v1/feedback  (+ Idempotency-Key header)
2  API → Redis       SET idem:<key> {state:reserved, hash:<payloadHash>} NX EX 86400   (atomic)
3  API → Postgres    INSERT task (status=pending), store original payload
4  API → Redis       SET idem:<key> {state:committed, hash, task_id}                   (after INSERT)
5  API → Redis       LPUSH feedback:queue <task_id>      ← LAST, only after DB is durable
   API → Client      202 Accepted + {task_id} + Location: /api/v1/feedback/<task_id>
```

**Idempotency state machine (the key is itself stateful):**
- key absent → reserve (step 2), proceed.
- key `committed`, **same** payload hash → **replay**: return existing `task_id` (202).
- key `committed`, **different** hash → `409 Conflict`.
- key `reserved` (in the window between steps 2–4) → `409` + `Retry-After` *"in-flight, retry"*
  — never a broken replay on a task that does not exist yet.

**Ordering rule (bug we caught & fixed):** `LPUSH` comes **after** the Postgres row is
committed. Enqueue-first lets a worker `BLMOVE` the id and query Postgres before the row
exists → `task not found`. **Push to the queue only after state is durable.**

### Asynchronous path (separate worker process — slow, the LLM)
```
6  worker ← Redis     BLMOVE feedback:queue → feedback:processing  (blocking, no polling)
7  worker → Postgres  guarded claim: UPDATE ... SET status='processing', attempts=attempts+1,
                        processing_started_at=now()
                       WHERE id=:id AND status IN ('pending','processing')
                       (0 rows ⇒ already terminal ⇒ ACK and drop)
8  worker → Ollama    POST /api/generate  format=<schema>, temperature:0, keep_alive
                       → validate JSON (enums + urgency 1..5 range)  → retry on invalid
9  worker → Postgres  GUARDED completion (atomic, lock-free, idempotent):
                       UPDATE ... SET status='completed', result=:r, updated_at=now()
                       WHERE id=:id AND status IN ('pending','processing')
                       (0 rows ⇒ another worker already finished ⇒ drop result)
10 worker → Redis     LREM feedback:processing <task_id>     ← the ACK that closes the loop
```

### Background safety loop (reaper — MVP form)
```
↺  Reaper scans feedback:processing; an item whose processing_started_at is older than a
   GENEROUS visibility timeout (> max expected Ollama generation incl. cold start) is
   returned to feedback:queue.
   Poison guard: attempts > MAX_ATTEMPTS → status='failed' + raw saved → dead-letter, NOT requeued.
```
> **Why guarded UPDATE, not check-then-act:** "read status, then write" has a TOCTOU race
> between two workers. A single conditional `UPDATE` with `WHERE status IN (...)` is atomic —
> the database arbitrates. Because delivery is **at-least-once**, completion *must* be
> idempotent; this is how.

---

## 5. The Catches (and how each is handled)

| # | Risk | Handling | Build / Doc |
|---|---|---|---|
| 1 | Concurrent identical requests | Atomic `SET ... NX` (not SELECT+INSERT) | Build |
| 2 | Same key + different payload | `409 Conflict` (compare stored hash) | Build |
| 3 | Same key + same payload | Replay: return existing `task_id` (202) | Build |
| 4 | Key reserved-but-not-committed window | `409` + Retry-After "in-flight" | Build |
| 5 | Enqueue/DB ordering race | `LPUSH` strictly after Postgres commit | Build |
| 6 | Worker crash mid-process | `BLMOVE` to `processing`; reaper requeues | Build |
| 7 | At-least-once → double processing | **Guarded `UPDATE`** completion (idempotent, lock-free) | Build |
| 8 | Poison message infinite loop | `attempts` counter → dead-letter, no requeue | Build |
| 9 | LLM returns invalid JSON | Validate vs schema (enum + 1–5 range) → retry → `failed` + raw | Build |
| 10 | Postgres `server has gone away` in daemon | ping/reconnect before each job | Build |
| 11 | PHP daemon memory growth | self-restart after N jobs (or supervisor) | Build |
| 12 | Prompt injection via `feedback_text` | text as **data not instructions**; `format=schema`; server-side validation | Build |
| 13 | Ollama cold start (CPU on Win/Docker) | 120s timeout + retry + healthcheck; entrypoint pre-pulls model | Build |
| 14 | Payload too large | size limit → `413` | Build |
| 15 | Unknown `task_id` on GET | `404` | Build |
| 16 | Containers can't reach each other | service names (`ollama:11434`), healthchecks, `depends_on: service_healthy` | Build |
| 17 | Uncaught exception leaks stack trace | central Kernel handler → clean JSON `500` | Build |
| 18 | Blind reaper requeues a slow-but-live job | **streaming-heartbeat** (ZSET, score per chunk) | Doc |
| 19 | `BLMOVE`+`ZADD` non-atomic → orphan claim | reaper reconciles `processing` list ↔ ZSET | Doc |

---

## 6. API Contract

### `POST /api/v1/feedback`
- **Headers:** `Content-Type: application/json`, `Idempotency-Key: <string>` (required)
- **Body:** `{ "customer_id": 1234, "feedback_text": "..." }`
- **Validation:** content-type, key present, `customer_id` int, `feedback_text` non-empty + size cap
- **Responses:** `202` {task_id} + Location · `400` validation · `409` key conflict / in-flight · `413` too large

### `GET /api/v1/feedback/{task_id}`
- **Responses:** `200` {status, payload, result?} · `404` unknown
- `status ∈ {pending, processing, completed, failed}`. On `completed`: original payload + AI result.

### AI Result Schema (enforced via Ollama `format` + server-side validation)
```json
{
  "sentiment": "positive | negative | neutral",
  "category": "bug | billing | feature_request | ui_ux",
  "urgency_score": 1,
  "summary": "Brief 1-sentence abstraction"
}
```

---

## 7. Storage — `tasks` (Postgres)

`id (uuid PK)`, `idempotency_key (text, indexed)`, `customer_id (bigint)`,
`payload (jsonb)`, `status (text)`, `result (jsonb null)`, `raw_output (text null)`,
`error (text null)`, `attempts (int default 0)`,
`created_at`, `updated_at`, `processing_started_at (timestamptz null)`.

Schema applied via Postgres `docker-entrypoint-initdb.d` (auto-run on first boot).

---

## 8. Repository Layout

```
public/index.php            front controller (API entry)
bin/worker.php              background daemon entry
src/
  Http/        Router, Request, Response, Kernel, Controllers/
  Queue/       QueueInterface, RedisQueue
  Idempotency/ IdempotencyStore
  Domain/      Task, TaskStatus, FeedbackAnalyzer
  Persistence/ TaskRepository (interface), PostgresTaskRepository
  Ai/          AiClient (interface), OllamaClient, Schema, PromptBuilder
  Support/     Container (hand-rolled DI), Config, Logger
docker/        php.Dockerfile, nginx.conf, ollama-entrypoint.sh
migrations/    schema.sql
tests/         IdempotencyRaceTest, SchemaValidationTest, QueueReliabilityTest
docker-compose.yml   .env.example   composer.json   README.md
```

**Ports/adapters** mean tests inject `InMemoryQueue` / `FakeAiClient` — no live infra needed.

---

## 9. Tests (3, focused)

1. **Idempotency race** — two concurrent identical POSTs → exactly one task created.
2. **Schema validation** — broken LLM output → retry → `failed` with raw preserved.
3. **Queue reliability** — worker crash mid-flight → message survives (BLMOVE + reaper requeue).

---

## 10. Trade-offs & What I'd Add for Production (README section)

Deliberately **out of scope** for a 4-hour take-home, documented to show judgment:

- **Streaming-heartbeat liveness.** A blind visibility timer requeues slow-but-live jobs
  (Ollama cold start 30s+, long generation). Fix: `"stream": true`, refresh a `ZSET` score
  (`ZADD`) on each NDJSON chunk → proves liveness *and* progress. ACK becomes `LREM` + `ZREM`.
  *Caveat:* a heartbeat can't beat while the worker is blocked on a synchronous socket —
  streaming is what makes the beat possible mid-call.
- **Reaper that reconciles two structures.** `BLMOVE` (blocking, can't be in Lua) + `ZADD`
  are not atomic → a crash between them orphans a claim (in `processing` list, absent from
  ZSET). The reaper must requeue on *both* "stale ZSET score" *and* "in processing list but
  missing from ZSET."
- **Redis Streams** (`XREADGROUP` + `XACK` + `XAUTOCLAIM`) provide consumer groups, ack, and
  reclaim natively. *Note:* `XAUTOCLAIM` reclaims by **idle-time since delivery** — the same
  blind timer; you still need periodic self-`XCLAIM` to emulate a heartbeat. The heartbeat
  insight is fundamental, not list-specific.
- Atomic multi-op via **Lua scripts**; **circuit breaker / backoff** on Ollama outages;
  full **observability** (correlation IDs, structured logs, Prometheus, `/health` + `/ready`);
  **horizontal scaling** (multiple workers, distributed reaper w/ lock, leader election);
  dedicated **DLQ** queue; **Outbox pattern** for absolute DB↔queue atomicity.

---

## 11. Deliverables

- Clean git repo (excluding `vendor/`).
- Fully working `docker-compose.yml` with network bridging + healthchecks.
- README: how to spin up, how the model is pulled/initialized on setup, sample `curl` for the full lifecycle, the trade-offs section above.
- Doc comment on every class and function (locked standard).
