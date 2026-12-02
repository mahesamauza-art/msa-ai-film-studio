<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Http;
use App\Core\View;

final class AuditController
{
    public function index(): void
    {
        $action = Http::input('action');
        $page = max(1, (int) Http::input('page', '1'));
        $per = 30;
        $where = '1=1';
        $params = [];
        if ($action !== '' && preg_match('/^[a-z_]{1,80}$/', $action)) {
            $where = 'a.action = ?';
            $params[] = $action;
        }
        $total = (int) Database::value("SELECT COUNT(*) FROM audit_logs a WHERE $where", $params);
        $offset = ($page - 1) * $per;
        View::render('audit/index', [
            'title' => 'Audit Log',
            'rows' => Database::all("SELECT a.*, u.display_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE $where ORDER BY a.id DESC LIMIT $per OFFSET $offset", $params),
            'actions' => array_column(Database::all('SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action'),
            'action' => $action,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'total' => $total,
        ]);
    }
}
