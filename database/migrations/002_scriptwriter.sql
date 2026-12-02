-- PHASE 2: AI Scriptwriter + log pemakaian AI. Hanya menambah tabel.

CREATE TABLE IF NOT EXISTS ai_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NULL,
    provider VARCHAR(30) NOT NULL,
    model VARCHAR(100) NOT NULL,
    purpose VARCHAR(50) NOT NULL,
    status ENUM('success','error') NOT NULL,
    http_code SMALLINT NULL,
    input_tokens INT UNSIGNED NULL,
    output_tokens INT UNSIGNED NULL,
    duration_ms INT UNSIGNED NULL,
    error VARCHAR(500) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created (created_at),
    INDEX idx_project (project_id),
    CONSTRAINT fk_ai_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
    CONSTRAINT fk_ai_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Satu baris = satu versi. kind: idea (JSON ide), outline, script.
-- Versi berstatus 'approved' terkunci: AI tidak pernah mengubahnya; revisi = versi baru.
CREATE TABLE IF NOT EXISTS scripts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    kind ENUM('idea','outline','script') NOT NULL,
    version INT UNSIGNED NOT NULL,
    content LONGTEXT NOT NULL,
    direction TEXT NULL,
    source ENUM('ai','manual','revision') NOT NULL DEFAULT 'ai',
    based_on_id INT UNSIGNED NULL,
    status ENUM('draft','approved') NOT NULL DEFAULT 'draft',
    model_used VARCHAR(100) NULL,
    ai_request_id BIGINT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    approved_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_version (project_id, kind, version),
    INDEX idx_project_kind (project_id, kind),
    CONSTRAINT fk_scripts_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_scripts_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`) VALUES ('gemini_models_cache', '');
