<?php
declare(strict_types=1);

namespace App\Core;

final class Audit
{
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        try {
            Database::insert('audit_logs', [
                'user_id' => $_SESSION['user_id'] ?? null,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => Http::ip(),
                'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Audit gagal: ' . $e->getMessage());
        }
    }

    public static function label(string $action): string
    {
        return [
            'login' => 'Masuk',
            'logout' => 'Keluar',
            'login_failed' => 'Login gagal',
            'login_blocked' => 'Login diblokir',
            'project_created' => 'Proyek dibuat',
            'project_updated' => 'Proyek diperbarui',
            'project_archived' => 'Proyek diarsipkan',
            'project_restored' => 'Proyek dipulihkan',
            'project_cover_uploaded' => 'Cover diunggah',
            'password_changed' => 'Password diganti',
            'settings_updated' => 'Pengaturan diubah',
            'backup_created' => 'Backup dibuat',
            'backup_downloaded' => 'Backup diunduh',
            'admin_created' => 'Admin dibuat',
            'install_code_failed' => 'Kode setup salah',
            'script_generated' => 'Naskah dibuat AI',
            'script_revised' => 'Naskah direvisi AI',
            'script_edited' => 'Naskah disunting',
            'script_approved' => 'Naskah disetujui',
            'gemini_tested' => 'Tes koneksi Gemini',
            'asset_created' => 'Aset dibuat',
            'asset_updated' => 'Aset diubah',
            'asset_image_uploaded' => 'Foto aset diunggah',
            'asset_locked' => 'Aset dikunci',
            'asset_unlocked' => 'Kunci aset dibuka',
            'asset_archived' => 'Aset diarsipkan',
            'asset_restored' => 'Aset dipulihkan',
            'asset_attached' => 'Aset dipasang ke proyek',
            'asset_detached' => 'Aset dilepas dari proyek',
            'asset_imported' => 'Aset diimpor dari outline',
            'asset_ai_described' => 'Aset diisi AI dari foto',
            'scenes_breakdown' => 'Naskah dipecah jadi adegan',
            'scene_updated' => 'Adegan disunting',
            'scene_status' => 'Status adegan diubah',
            'scene_image' => 'Gambar adegan ditambahkan',
            'ai_job_submitted' => 'Pekerjaan AIport dikirim',
            'ai_budget_set' => 'Anggaran AI diatur',
            'render_started' => 'Render film dimulai',
            'asset_cartoon' => 'Foto dijadikan kartun 2D',
            'export_started' => 'Ekspor dimulai',
            'voice_line' => 'Suara dialog disimpan',
            'audio_track' => 'Musik/SFX ditambahkan',
            'scene_video_upload' => 'Video adegan diunggah',
        ][$action] ?? $action;
    }
}
