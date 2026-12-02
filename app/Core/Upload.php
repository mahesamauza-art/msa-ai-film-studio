<?php
declare(strict_types=1);

namespace App\Core;

/** Validasi & penyimpanan upload: ukuran, ekstensi whitelist, MIME asli, nama acak. */
final class Upload
{
    public const IMAGE = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public const VIDEO = [
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
    ];

    public const AUDIO = [
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/ogg' => 'ogg',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/aac' => 'aac',
        'audio/webm' => 'webm',
        'audio/flac' => 'flac',
        'audio/x-flac' => 'flac',
    ];

    /**
     * @return array{ok:bool, error?:string, path?:string, name?:string, mime?:string}
     */
    public static function store(array $file, array $allowed, int $maxMb, string $destDir): array
    {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['ok' => false, 'error' => 'Upload tidak valid.'];
        }
        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'Tidak ada file yang dipilih.'];
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'error' => 'File melebihi batas ukuran server (cek upload_max_filesize di php.ini).'];
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Upload gagal (kode ' . (int) $file['error'] . ').'];
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            return ['ok' => false, 'error' => 'Sumber file tidak sah.'];
        }
        if ($file['size'] > $maxMb * 1024 * 1024) {
            return ['ok' => false, 'error' => "Ukuran file maksimal {$maxMb} MB."];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!isset($allowed[$mime])) {
            return ['ok' => false, 'error' => 'Jenis file tidak diizinkan (' . htmlspecialchars($mime) . ').'];
        }
        $ext = $allowed[$mime];
        $origExt = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if ($origExt !== '' && !in_array($origExt, array_merge(array_values($allowed), ['jpeg']), true)) {
            return ['ok' => false, 'error' => 'Ekstensi file tidak cocok.'];
        }
        if (str_starts_with($mime, 'image/') && @getimagesize($file['tmp_name']) === false) {
            return ['ok' => false, 'error' => 'File gambar rusak atau tidak valid.'];
        }
        if (!is_dir($destDir)) {
            mkdir($destDir, 0775, true);
        }
        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $destDir . '/' . $name)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file.'];
        }
        return ['ok' => true, 'path' => $destDir . '/' . $name, 'name' => $name, 'mime' => $mime];
    }
}
