-- Pemeriksa Gambar AI: hasil QC anatomi/kontak tangan per gambar adegan (kolom baru saja, data lama aman)
ALTER TABLE scene_images ADD COLUMN IF NOT EXISTS review_status VARCHAR(10) NULL;
ALTER TABLE scene_images ADD COLUMN IF NOT EXISTS review_notes TEXT NULL;
ALTER TABLE scene_images ADD COLUMN IF NOT EXISTS review_cost_idr INT UNSIGNED NULL;
ALTER TABLE scene_images ADD COLUMN IF NOT EXISTS reviewed_at DATETIME NULL;
