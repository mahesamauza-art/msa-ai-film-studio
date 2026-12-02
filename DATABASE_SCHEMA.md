# DATABASE_SCHEMA — MSA AI FILM STUDIO

Engine: InnoDB, charset `utf8mb4_unicode_ci`. Semua tabel memiliki `created_at`/`updated_at`. Perubahan skema hanya lewat file migrasi baru di `database/migrations/` — tidak ada migrasi yang menghapus data.

Status kolom "Fase" = kapan tabel dibuat. Tabel PHASE 1 sudah ada di `001_core.sql`; tabel lain adalah rancangan dan akan dibuat oleh migrasi fasenya.

## PHASE 1 — Core (sudah dibuat)

### `users`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK AI | |
| username | VARCHAR(50) UNIQUE | |
| display_name | VARCHAR(100) | |
| email | VARCHAR(190) NULL | |
| password_hash | VARCHAR(255) | `password_hash()` |
| role | ENUM('owner','admin','editor') | Owner = Anda |
| is_active | TINYINT(1) | |
| last_login_at | DATETIME NULL | |

### `login_attempts`
id, ip_address VARCHAR(45), username VARCHAR(50), attempted_at DATETIME, success TINYINT. Index (ip_address, attempted_at). Dipakai untuk pembatasan percobaan login.

### `projects`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | nama folder di `storage/projects/` |
| title | VARCHAR(200) | |
| slug | VARCHAR(220) | |
| film_type | ENUM('cartoon_2d','animation_3d','realistic','documentary','short_video') | |
| genre | VARCHAR(100) NULL | |
| logline | VARCHAR(500) NULL | |
| synopsis | TEXT NULL | |
| aspect_ratio | ENUM('9:16','16:9','1:1') | |
| target_duration_sec | INT UNSIGNED | |
| language | VARCHAR(20) | default `id` |
| visual_style | VARCHAR(255) NULL | gaya visual global |
| status | ENUM('idea','scripting','pre_production','production','post_production','completed') | |
| current_step | TINYINT | 1–12, langkah alur produksi |
| cover_path | VARCHAR(255) NULL | relatif terhadap folder proyek |
| created_by | INT UNSIGNED FK→users | |
| archived_at | DATETIME NULL | arsip, bukan hapus |

### `audit_logs`
id, user_id NULL FK, action VARCHAR(80), entity_type VARCHAR(50) NULL, entity_id INT NULL, details JSON/TEXT NULL, ip_address, user_agent VARCHAR(255), created_at. Index (created_at), (entity_type, entity_id).

### `settings`
`key` VARCHAR(100) PK, `value` TEXT, updated_at. Pengaturan non-rahasia (mis. model Gemini default). **API key tidak disimpan di sini**, tetapi di `.env`.

### `migrations`
id, filename UNIQUE, applied_at — penanda migrasi yang sudah dijalankan.

## PHASE 2 — AI Scriptwriter (sudah dibuat, `002_scriptwriter.sql`)
- `ai_requests`: id, project_id NULL, provider, model, purpose, status ('success','error'), http_code, input_tokens, output_tokens, duration_ms, error, created_by, created_at. Tidak menyimpan isi prompt maupun API key.
- `scripts`: id, project_id, kind ('idea','outline','script'), version, content (LONGTEXT; JSON untuk idea), direction, source ('ai','manual','revision'), based_on_id, status ('draft','approved'), model_used, ai_request_id, created_by, approved_at, approved_by. UNIQUE(project_id, kind, version). Versi `approved` tidak pernah di-UPDATE isinya.

## PHASE 3 — Aset permanen (lintas proyek)
- `characters`: id, name, description, face, hair, outfit, body_shape, relative_height, visual_age, personality, main_image_path, voice_profile_id NULL, **is_locked**, locked_at, locked_by.
- `character_images`: id, character_id, kind ('main','expression','turnaround'), label, path.
- `locations`: id, name, description, time_of_day, lighting, main_image_path, **is_locked**.
- `props`: id, name, description, main_image_path, **is_locked**.
- `project_characters`, `project_locations`, `project_props`: tabel penghubung (project_id, asset_id).
- Aset disimpan di `storage/library/{characters|locations|props}/{id}/`.

## PHASE 4 — Storyboard & Scene
- `scenes`: id, project_id, scene_number, title, duration_sec, visual_description, dialogue TEXT, narration TEXT, character_action, camera_movement, mood, location_id NULL, image_prompt, video_prompt, reference_image_path, video_path, status ENUM('draft','waiting_approval','approved','generating','completed','revision_required'), revision_note, approved_at, approved_by. UNIQUE(project_id, scene_number).
- `scene_characters`, `scene_props`: penghubung.
- `scene_versions`: id, scene_id, version, snapshot JSON, reason, created_by — revisi satu scene tanpa menyentuh scene lain.

## PHASE 5 — Suara
- `voice_profiles`: id, name, provider ('elevenlabs'), voice_id, model_id, language, stability, similarity_boost, style, speed, is_cloned, clone_consent_note.
- `dialogue_lines`: id, scene_id, character_id NULL, line_order, text, emotion, audio_path, status.
- `audio_assets`: id, project_id, scene_id NULL, type ('dialogue','narration','sfx','music'), path, duration_ms, source.

## PHASE 6 — Flow Assistant
- `flow_jobs`: id, scene_id, prompt_snapshot TEXT, approved_prompt TEXT, camera, duration_sec, status ('prepared','sent_to_flow','uploaded','rejected'), uploaded_video_path, notes.

## PHASE 7–8 — Editor & Export
- `timelines`: id, project_id, aspect_ratio, settings JSON (transisi, volume, musik, subtitle).
- `timeline_items`: id, timeline_id, scene_id, position, trim_in, trim_out, transition.
- `exports`: id, project_id, timeline_id, aspect_ratio, resolution, status ('queued','rendering','done','failed'), output_path, log TEXT, started_at, finished_at.
- `backups`: id, filename, size_bytes, created_by, created_at.
