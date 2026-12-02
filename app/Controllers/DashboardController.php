<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\SystemCheck;
use App\Core\View;
use App\Models\Project;

final class DashboardController
{
    public function index(): void
    {
        View::render('dashboard/index', [
            'title' => 'Dashboard',
            'stats' => Project::stats(),
            'recent' => Database::all('SELECT * FROM projects WHERE archived_at IS NULL ORDER BY updated_at DESC LIMIT 6'),
            'activity' => Database::all('SELECT a.*, u.display_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8'),
            'checks' => SystemCheck::run(),
        ]);
    }
}
