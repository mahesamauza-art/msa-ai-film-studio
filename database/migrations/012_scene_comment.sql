-- Komentar netizen: gelembung komentar ditempel saat "Jadi film" (tidak digambar AI). Kolom baru saja, data lama aman.
ALTER TABLE scenes ADD COLUMN IF NOT EXISTS comment_user VARCHAR(80) NULL;
ALTER TABLE scenes ADD COLUMN IF NOT EXISTS comment_text VARCHAR(300) NULL;
ALTER TABLE scenes ADD COLUMN IF NOT EXISTS comment_until DECIMAL(5,2) NULL;
