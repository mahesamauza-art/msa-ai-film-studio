-- PHASE 7 (awal): render film gabungan dengan FFmpeg
CREATE TABLE IF NOT EXISTS renders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    status ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued',
    options TEXT NULL,
    progress VARCHAR(60) NULL,
    output_path VARCHAR(255) NULL,
    srt_path VARCHAR(255) NULL,
    duration_sec DECIMAL(8,2) NULL,
    size_bytes BIGINT UNSIGNED NULL,
    error TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (project_id, id),
    CONSTRAINT fk_renders_project FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
