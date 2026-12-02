-- PHASE 3: perpustakaan aset permanen (karakter, lokasi, properti) lintas proyek.

CREATE TABLE IF NOT EXISTS assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('character','location','prop') NOT NULL,
    name VARCHAR(120) NOT NULL,
    summary VARCHAR(300) NULL,
    attributes TEXT NULL,                 -- JSON: field tetap per jenis aset
    main_image_id INT UNSIGNED NULL,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    locked_at DATETIME NULL,
    locked_by INT UNSIGNED NULL,
    source ENUM('manual','outline','ai_image') NOT NULL DEFAULT 'manual',
    created_by INT UNSIGNED NULL,
    archived_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_type (type, archived_at),
    INDEX idx_name (name),
    CONSTRAINT fk_assets_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- File tidak pernah dihapus; "hapus dari galeri" hanya menyembunyikan (archived_at).
CREATE TABLE IF NOT EXISTS asset_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    kind ENUM('main','expression','angle','reference') NOT NULL DEFAULT 'reference',
    label VARCHAR(120) NULL,
    path VARCHAR(255) NOT NULL,           -- relatif terhadap storage/library/{type}/{asset_id}/
    mime VARCHAR(50) NOT NULL,
    created_by INT UNSIGNED NULL,
    archived_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_asset (asset_id),
    CONSTRAINT fk_ai_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_assets (
    project_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (project_id, asset_id),
    INDEX idx_asset (asset_id),
    CONSTRAINT fk_pa_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_pa_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Snapshot sebelum setiap perubahan, agar desain lama selalu bisa dilihat kembali.
CREATE TABLE IF NOT EXISTS asset_revisions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    snapshot TEXT NOT NULL,
    reason VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_asset (asset_id),
    CONSTRAINT fk_ar_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`) VALUES ('gemini_model_fallback', '');
