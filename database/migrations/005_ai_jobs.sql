-- Produksi otomatis via AIport (gambar & video adegan). Hanya menambah tabel.

CREATE TABLE IF NOT EXISTS ai_jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    scene_id INT UNSIGNED NULL,
    provider VARCHAR(30) NOT NULL DEFAULT 'aiport',
    kind ENUM('image','video') NOT NULL,
    model VARCHAR(100) NOT NULL,
    remote_job_id VARCHAR(120) NULL,
    status ENUM('pending','processing','done','failed','imported') NOT NULL DEFAULT 'pending',
    estimated_idr INT UNSIGNED NOT NULL DEFAULT 0,
    credits_used INT UNSIGNED NULL,           -- biaya sebenarnya dari AIport
    refunded TINYINT(1) NOT NULL DEFAULT 0,
    params TEXT NULL,                         -- JSON parameter (tanpa API key)
    result_url TEXT NULL,
    local_path VARCHAR(255) NULL,
    error VARCHAR(500) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_project (project_id),
    INDEX idx_scene (scene_id),
    INDEX idx_status (status),
    CONSTRAINT fk_aj_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_aj_scene FOREIGN KEY (scene_id) REFERENCES scenes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache URL unggahan referensi (agar foto aset tidak diunggah ulang & tidak ditagih ulang).
CREATE TABLE IF NOT EXISTS aiport_uploads (
    file_hash CHAR(40) NOT NULL PRIMARY KEY,
    url TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`) VALUES
    ('aiport_image_model', 'nano-banana-2.1-img2img'),
    ('aiport_image_resolution', '1k'),
    ('aiport_video_model', 'minimax-h3-multimodal'),
    ('aiport_video_resolution', '720p');
