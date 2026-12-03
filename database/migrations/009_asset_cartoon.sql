-- Foto asli → kartun 2D di Character/Location/Prop Studio (job AI untuk aset pustaka, tanpa proyek)
ALTER TABLE ai_jobs MODIFY project_id INT UNSIGNED NULL;
ALTER TABLE ai_jobs ADD COLUMN IF NOT EXISTS asset_id INT UNSIGNED NULL AFTER scene_id;
ALTER TABLE ai_jobs ADD INDEX IF NOT EXISTS idx_asset (asset_id);
INSERT IGNORE INTO settings (`key`, value) VALUES ('cartoon_style', '2D cartoon animation style, clean bold outlines, warm cel shading, consistent proportions, Indonesian village setting');
