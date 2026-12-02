-- PHASE 5: suara dialog per baris (ElevenLabs / rekaman sendiri) + musik & SFX
CREATE TABLE IF NOT EXISTS voice_lines (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    scene_id INT UNSIGNED NOT NULL,
    line_index SMALLINT UNSIGNED NOT NULL,
    speaker VARCHAR(60) NOT NULL,
    text_hash CHAR(40) NOT NULL,
    source ENUM('elevenlabs','upload') NOT NULL,
    voice_id VARCHAR(64) NULL,
    path VARCHAR(255) NOT NULL,
    duration_sec DECIMAL(7,2) NULL,
    chars INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archived_at DATETIME NULL,
    INDEX (scene_id, line_index, archived_at),
    CONSTRAINT fk_vl_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_vl_scene FOREIGN KEY (scene_id) REFERENCES scenes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audio_tracks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    scene_id INT UNSIGNED NULL,
    kind ENUM('music','sfx') NOT NULL,
    label VARCHAR(150) NULL,
    path VARCHAR(255) NOT NULL,
    volume TINYINT UNSIGNED NOT NULL DEFAULT 30,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archived_at DATETIME NULL,
    INDEX (project_id, kind, archived_at),
    CONSTRAINT fk_at_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_at_scene FOREIGN KEY (scene_id) REFERENCES scenes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE scenes ADD COLUMN IF NOT EXISTS video_volume TINYINT UNSIGNED NOT NULL DEFAULT 100;

INSERT IGNORE INTO settings (`key`, value) VALUES ('elevenlabs_model', 'eleven_multilingual_v2');
