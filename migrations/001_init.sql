-- Etat minimal exécutable (table "chaude")
CREATE TABLE IF NOT EXISTS sagalite_saga
(
    id VARCHAR(26) PRIMARY KEY, -- ULID/UUIDv7 compact recommandé
    name VARCHAR(120) NOT NULL,
    status VARCHAR(20) NOT NULL, -- PENDING|RUNNING|COMPENSATING|COMPLETED|COMPENSATED|FAILED|CANCELLED
    step_index INT NOT NULL DEFAULT 0,
    current_step VARCHAR(120),
    attempts INT NOT NULL DEFAULT 0, -- tentatives de la step courante
    due_at DATETIME NULL,
    error TEXT NULL,
    context_ckpt TEXT NOT NULL DEFAULT '{}', -- JSON compact (flags/idempotence clés)
    version INT NOT NULL DEFAULT 0, -- lock optimiste
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_sagalite_due ON sagalite_saga(due_at);

-- Journal détaillé (append-only)
CREATE TABLE IF NOT EXISTS sagalite_journal
(
    saga_id VARCHAR(26) NOT NULL,
    ts DATETIME NOT NULL,
    kind VARCHAR(24) NOT NULL, -- STEP_START|STEP_DONE|STEP_FAIL|COMP_START|COMP_DONE|COMP_FAIL|STATUS
    step VARCHAR(120),
    attempt INT,
    data TEXT NOT NULL DEFAULT '{}', -- JSON
    PRIMARY KEY (saga_id, ts, kind, step)
);
CREATE INDEX IF NOT EXISTS idx_sagalite_journal_saga_ts ON sagalite_journal(saga_id, ts);
