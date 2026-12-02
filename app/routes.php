<?php
declare(strict_types=1);

use App\Controllers\ApiConnectionsController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\InstallController;
use App\Controllers\MediaController;
use App\Controllers\ModuleController;
use App\Controllers\ProjectController;
use App\Controllers\ScriptwriterController;
use App\Controllers\SettingsController;
use App\Core\Router;

$r = new Router();

// Instalasi lewat browser (tertutup otomatis setelah Owner dibuat)
$r->get('/install', [InstallController::class, 'show'], ['auth' => false]);
$r->post('/install', [InstallController::class, 'store'], ['auth' => false]);

// Autentikasi
$r->get('/login', [AuthController::class, 'showLogin'], ['auth' => false]);
$r->post('/login', [AuthController::class, 'login'], ['auth' => false]);
$r->post('/logout', [AuthController::class, 'logout']);

// Dashboard
$r->get('/', [DashboardController::class, 'index']);

// Proyek
$r->get('/projects', [ProjectController::class, 'index']);
$r->get('/projects/create', [ProjectController::class, 'create']);
$r->post('/projects', [ProjectController::class, 'store']);
$r->get('/projects/{uuid}', [ProjectController::class, 'show']);
$r->get('/projects/{uuid}/edit', [ProjectController::class, 'edit']);
$r->post('/projects/{uuid}', [ProjectController::class, 'update']);
$r->post('/projects/{uuid}/step', [ProjectController::class, 'updateStep']);
$r->post('/projects/{uuid}/cover', [ProjectController::class, 'uploadCover']);
$r->post('/projects/{uuid}/archive', [ProjectController::class, 'archive']);
$r->post('/projects/{uuid}/restore', [ProjectController::class, 'restore']);

// Media proyek (dilayani lewat PHP, bukan langsung dari folder)
$r->get('/media/{uuid}/cover', [MediaController::class, 'cover']);

// AI Scriptwriter (PHASE 2)
$r->get('/scriptwriter', [ScriptwriterController::class, 'index']);
$r->get('/projects/{uuid}/script', [ScriptwriterController::class, 'show']);
$r->post('/projects/{uuid}/script/idea', [ScriptwriterController::class, 'generateIdea']);
$r->post('/projects/{uuid}/script/idea/{id}/apply', [ScriptwriterController::class, 'applyIdea']);
$r->post('/projects/{uuid}/script/{kind}/generate', [ScriptwriterController::class, 'generate']);
$r->post('/projects/{uuid}/script/{id}/revise', [ScriptwriterController::class, 'revise']);
$r->post('/projects/{uuid}/script/{id}/save', [ScriptwriterController::class, 'save']);
$r->post('/projects/{uuid}/script/{id}/approve', [ScriptwriterController::class, 'approve']);
$r->get('/projects/{uuid}/script/{id}/download', [ScriptwriterController::class, 'download']);

// Modul fase berikutnya
$r->get('/module/{slug}', [ModuleController::class, 'show']);

// Sistem
$r->get('/api-connections', [ApiConnectionsController::class, 'index']);
$r->post('/api-connections/gemini/test', [ApiConnectionsController::class, 'testGemini']);
$r->post('/api-connections/gemini/model', [ApiConnectionsController::class, 'saveGeminiModel']);
$r->get('/settings', [SettingsController::class, 'index']);
$r->post('/settings/general', [SettingsController::class, 'saveGeneral']);
$r->post('/settings/password', [SettingsController::class, 'changePassword']);
$r->post('/settings/backup', [SettingsController::class, 'createBackup']);
$r->get('/settings/backup/{name}', [SettingsController::class, 'downloadBackup']);
$r->get('/audit-log', [AuditController::class, 'index']);

return $r;
