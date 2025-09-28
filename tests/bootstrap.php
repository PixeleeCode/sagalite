<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Core/SystemClock.php';

function createTestDatabase(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sql = file_get_contents(__DIR__ . '/../migrations/001_init.sql');

    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if ($stmt !== '' && !str_starts_with(trim($stmt), '--')) {
            try {
                $pdo->exec($stmt);
            } catch (PDOException $e) {
                continue;
            }
        }
    }

    try {
        $pdo->query('SELECT 1 FROM sagalite_saga LIMIT 1');
    } catch (PDOException $e) {
        $pdo->exec("
            CREATE TABLE sagalite_saga (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                status TEXT NOT NULL,
                step_index INTEGER NOT NULL DEFAULT 0,
                current_step TEXT,
                attempts INTEGER NOT NULL DEFAULT 0,
                due_at TEXT NULL,
                error TEXT NULL,
                context_ckpt TEXT NOT NULL DEFAULT '{}',
                version INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );
            
            CREATE INDEX idx_sagalite_due ON sagalite_saga(due_at);
            
            CREATE TABLE sagalite_journal (
                saga_id TEXT NOT NULL,
                ts TEXT NOT NULL,
                kind TEXT NOT NULL,
                step TEXT,
                attempt INTEGER,
                data TEXT NOT NULL DEFAULT '{}'
            );
            
            CREATE INDEX idx_sagalite_journal_saga_ts ON sagalite_journal(saga_id, ts);
        ");
    }

    return $pdo;
}
