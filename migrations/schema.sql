CREATE TABLE IF NOT EXISTS tasks (
    id                    UUID PRIMARY KEY,
    idempotency_key       TEXT NOT NULL,
    customer_id           BIGINT NOT NULL,
    payload               JSONB NOT NULL,
    status                TEXT NOT NULL DEFAULT 'pending',
    result                JSONB,
    raw_output            TEXT,
    error                 TEXT,
    attempts              INT NOT NULL DEFAULT 0,
    created_at            TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at            TIMESTAMPTZ NOT NULL DEFAULT now(),
    processing_started_at TIMESTAMPTZ
);

CREATE INDEX IF NOT EXISTS idx_tasks_idempotency_key ON tasks (idempotency_key);
CREATE INDEX IF NOT EXISTS idx_tasks_status_started  ON tasks (status, processing_started_at);
