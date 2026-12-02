<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Storage;
use App\Models\Project;

final class MediaController
{
    public function cover(string $uuid): void
    {
        $p = Project::findByUuid($uuid);
        $path = $p && $p['cover_path'] ? Storage::resolve($uuid, $p['cover_path']) : null;
        if ($path === null) {
            http_response_code(404);
            exit;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        if (!str_starts_with($mime, 'image/')) {
            http_response_code(403);
            exit;
        }
        Storage::stream($path, $mime);
    }
}
