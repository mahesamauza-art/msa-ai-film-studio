-- PHASE 4: Storyboard & Scene Manager. Hanya menambah tabel.

CREATE TABLE IF NOT EXISTS scenes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    script_id INT UNSIGNED NULL,              -- versi naskah sumber
    scene_number SMALLINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    duration_sec SMALLINT UNSIGNED NOT NULL DEFAULT 8,
    location_asset_id INT UNSIGNED NULL,
    heading VARCHAR(255) NULL,                -- baris judul adegan dari naskah
    visual_description TEXT NULL,
    character_action TEXT NULL,
    camera TEXT NULL,
    mood VARCHAR(200) NULL,
    sound TEXT NULL,
    dialogue TEXT NULL,                       -- JSON [{speaker, emotion, line}] — disalin persis dari naskah
    narration TEXT NULL,
    image_prompt TEXT NULL,
    video_prompt TEXT NULL,
    image_id INT UNSIGNED NULL,
    video_path VARCHAR(255) NULL,             -- PHASE 6
    status ENUM('draft','waiting_approval','approved','generating','completed','revision_required') NOT NULL DEFAULT 'draft',
    revision_note TEXT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    approved_at DATETIME NULL,
    approved_by INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_scene (project_id, scene_number),
    INDEX idx_status (project_id, status),
    CONSTRAINT fk_scenes_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_scenes_location FOREIGN KEY (location_asset_id) REFERENCES assets(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scene_assets (
    scene_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (scene_id, asset_id),
    CONSTRAINT fk_sa_scene FOREIGN KEY (scene_id) REFERENCES scenes(id) ON DELETE CASCADE,
    CONSTRAINT fk_sa_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scene_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scene_id INT UNSIGNED NOT NULL,
    path VARCHAR(255) NOT NULL,               -- relatif terhadap storage/projects/{uuid}/images/
    mime VARCHAR(50) NOT NULL,
    source ENUM('upload','ai') NOT NULL DEFAULT 'upload',
    prompt_used TEXT NULL,
    created_by INT UNSIGNED NULL,
    archived_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_scene (scene_id),
    CONSTRAINT fk_si_scene FOREIGN KEY (scene_id) REFERENCES scenes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Snapshot sebelum setiap perubahan pada satu scene (scene lain tidak tersentuh).
CREATE TABLE IF NOT EXISTS scene_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scene_id INT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    snapshot MEDIUMTEXT NOT NULL,
    reason VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_scene (scene_id),
    CONSTRAINT fk_sv_scene FOREIGN KEY (scene_id) REFERENCES scenes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
