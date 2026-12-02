<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Catalog;
use App\Core\View;

/** Halaman jujur untuk modul yang belum dibangun: menjelaskan fase & cakupan, tanpa tombol palsu. */
final class ModuleController
{
    public function show(string $slug): void
    {
        $m = Catalog::MODULES[$slug] ?? null;
        if ($m === null) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Modul tidak ditemukan']);
            return;
        }
        [$name, $phase, $desc, $features] = $m;
        View::render('module/upcoming', [
            'title' => $name,
            'name' => $name,
            'phase' => $phase,
            'desc' => $desc,
            'features' => $features,
        ]);
    }
}
