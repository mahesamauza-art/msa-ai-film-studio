-- Video Gemini (Veo): nama operasi bisa panjang
ALTER TABLE ai_jobs MODIFY remote_job_id VARCHAR(255) NULL;

INSERT IGNORE INTO settings (`key`, value) VALUES
    ('gemini_video_model', 'veo-3.1-lite-generate-preview'),
    ('gemini_video_resolution', '720p'),
    ('usd_idr_rate', '16700');
