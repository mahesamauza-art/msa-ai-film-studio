<?php
declare(strict_types=1);

use App\Controllers\AiController;
use App\Controllers\EditorController;
use App\Controllers\FlowController;
use App\Controllers\SoundController;
use App\Controllers\VoiceController;
use App\Controllers\ApiConnectionsController;
use App\Controllers\AssetController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\InstallController;
use App\Controllers\MediaController;
use App\Controllers\ModuleController;
use App\Controllers\ProjectController;
use App\Controllers\SceneController;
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
$r->post('/projects/{uuid}/script/{kind:outline|script}/manual', [ScriptwriterController::class, 'manual']);
$r->post('/projects/{uuid}/script/{id}/revise', [ScriptwriterController::class, 'revise']);
$r->post('/projects/{uuid}/script/{id}/save', [ScriptwriterController::class, 'save']);
$r->post('/projects/{uuid}/script/{id}/approve', [ScriptwriterController::class, 'approve']);
$r->get('/projects/{uuid}/script/{id}/download', [ScriptwriterController::class, 'download']);

// Aset proyek (PHASE 3)
$r->post('/projects/{uuid}/assets/attach', [ProjectController::class, 'attachAssets']);
$r->post('/projects/{uuid}/assets/import', [AssetController::class, 'importFromOutline']);
$r->post('/projects/{uuid}/assets/{id}/detach', [AssetController::class, 'detach']);
$r->get('/media/asset/{id:\d+}/{img:\d+}', [AssetController::class, 'media']);

// Character Studio / Location Studio / Prop Library (PHASE 3)
$S = '{slug:characters|locations|props}';
$r->get("/$S", [AssetController::class, 'index']);
$r->get("/$S/create", [AssetController::class, 'create']);
$r->post("/$S", [AssetController::class, 'store']);
$r->get("/$S/{id:\d+}", [AssetController::class, 'show']);
$r->get("/$S/{id:\d+}/edit", [AssetController::class, 'edit']);
$r->post("/$S/{id:\d+}", [AssetController::class, 'update']);
$r->post("/$S/{id:\d+}/images", [AssetController::class, 'uploadImage']);
$r->post("/$S/{id:\d+}/images/{img:\d+}/main", [AssetController::class, 'setMain']);
$r->post("/$S/{id:\d+}/images/{img:\d+}/hide", [AssetController::class, 'hideImage']);
$r->post("/$S/{id:\d+}/lock", [AssetController::class, 'lock']);
$r->post("/$S/{id:\d+}/unlock", [AssetController::class, 'unlock']);
$r->post("/$S/{id:\d+}/archive", [AssetController::class, 'archive']);
$r->post("/$S/{id:\d+}/restore", [AssetController::class, 'restore']);
$r->post("/$S/{id:\d+}/attach", [AssetController::class, 'attach']);
$r->post("/$S/{id:\d+}/describe", [AssetController::class, 'describe']);
$r->post("/$S/{id:\d+}/cartoon", [AssetController::class, 'cartoon']);
$r->get('/ai/jobs/{id:\d+}', [AiController::class, 'jobAny']);

// Storyboard, Scene Manager, Image Studio (PHASE 4)
$r->get('/{mode:storyboard|scenes|images}', [SceneController::class, 'picker']);
$r->get('/projects/{uuid}/storyboard', [SceneController::class, 'storyboard']);
$r->get('/projects/{uuid}/scenes', [SceneController::class, 'index']);
$r->post('/projects/{uuid}/scenes/breakdown', [SceneController::class, 'breakdown']);
$r->post('/projects/{uuid}/scenes/reopen', [SceneController::class, 'reopenAll']);
$r->post('/projects/{uuid}/scenes/insert', [SceneController::class, 'insert']);
$r->get('/projects/{uuid}/scenes/import', [SceneController::class, 'importForm']);
$r->post('/projects/{uuid}/scenes/import', [SceneController::class, 'import']);
$r->post('/projects/{uuid}/scenes/assistant', [SceneController::class, 'assistant']);
$r->get('/projects/{uuid}/scenes/{id:\d+}', [SceneController::class, 'show']);
$r->post('/projects/{uuid}/scenes/{id:\d+}', [SceneController::class, 'save']);
$r->post('/projects/{uuid}/scenes/{id:\d+}/rebuild', [SceneController::class, 'rebuild']);
$r->post('/projects/{uuid}/scenes/{id:\d+}/status', [SceneController::class, 'status']);
$r->post('/projects/{uuid}/scenes/{id:\d+}/image', [SceneController::class, 'uploadImage']);
$r->post('/projects/{uuid}/scenes/{id:\d+}/image/ai', [SceneController::class, 'generateImage']);
$r->post('/projects/{uuid}/scenes/{id:\d+}/image/review', [SceneController::class, 'reviewImage']);
$r->post('/projects/{uuid}/scenes/{id:\d+}/comment', [SceneController::class, 'comment']);
$r->post('/projects/{uuid}/scenes/{id:\d+}/image/{img:\d+}/use', [SceneController::class, 'useImage']);
$r->get('/media/scene/{id:\d+}/{img:\d+}', [SceneController::class, 'media']);

// Film Editor (PHASE 7 awal)
$r->get('/{mode:editor|voice|sound|flow|export}', [EditorController::class, 'picker']);
$r->get('/projects/{uuid}/editor', [EditorController::class, 'show']);
$r->post('/projects/{uuid}/editor/render', [EditorController::class, 'render']);
$r->get('/projects/{uuid}/editor/renders/{id:\d+}', [EditorController::class, 'status']);
$r->get('/media/render/{id:\d+}', [EditorController::class, 'media']);
$r->get('/projects/{uuid}/export', [EditorController::class, 'exports']);
$r->post('/projects/{uuid}/export', [EditorController::class, 'export']);

// Voice Studio (PHASE 5)
$r->get('/projects/{uuid}/voice', [VoiceController::class, 'show']);
$r->post('/projects/{uuid}/voice/refresh', [VoiceController::class, 'refreshVoices']);
$r->post('/projects/{uuid}/voice/assign', [VoiceController::class, 'assign']);
$r->post('/projects/{uuid}/voice/generate-all', [VoiceController::class, 'generateAll']);
$r->post('/projects/{uuid}/voice/import-pack', [VoiceController::class, 'importPack']);
$r->post('/projects/{uuid}/voice/{scene:\d+}/{index:\d+}/generate', [VoiceController::class, 'generate']);
$r->post('/projects/{uuid}/voice/{scene:\d+}/{index:\d+}/upload', [VoiceController::class, 'upload']);
$r->get('/media/voice/{id:\d+}', [VoiceController::class, 'media']);

// Sound Studio (PHASE 5)
$r->get('/projects/{uuid}/sound', [SoundController::class, 'show']);
$r->post('/projects/{uuid}/sound/music', [SoundController::class, 'uploadMusic']);
$r->post('/projects/{uuid}/sound/sfx/{scene:\d+}', [SoundController::class, 'uploadSfx']);
$r->post('/projects/{uuid}/sound/volumes', [SoundController::class, 'volumes']);
$r->post('/projects/{uuid}/sound/sfx-auto/{scene:\d+}', [SoundController::class, 'generateSfx']);
$r->post('/projects/{uuid}/sound/sfx-all', [SoundController::class, 'generateAllSfx']);
$r->post('/projects/{uuid}/sound/{id:\d+}/remove', [SoundController::class, 'remove']);
$r->get('/media/track/{id:\d+}', [SoundController::class, 'media']);

// Flow Assistant (PHASE 6)
$r->get('/projects/{uuid}/flow', [FlowController::class, 'show']);
$r->post('/projects/{uuid}/flow/{scene:\d+}/upload', [FlowController::class, 'upload']);

// Produksi otomatis via AIport
$r->post('/projects/{uuid}/ai/budget', [AiController::class, 'budget']);
$r->post('/projects/{uuid}/ai/mode', [AiController::class, 'mode']);
$r->post('/projects/{uuid}/ai/consistency', [AiController::class, 'consistency']);
$r->get('/projects/{uuid}/ai/confirm', [AiController::class, 'confirm']);
$r->post('/projects/{uuid}/ai/run', [AiController::class, 'run']);
$r->post('/projects/{uuid}/ai/gemini-batch', [AiController::class, 'geminiBatch']);
$r->get('/projects/{uuid}/ai/jobs/{id:\d+}', [AiController::class, 'job']);
$r->post('/projects/{uuid}/ai/jobs/{id:\d+}/reimport', [AiController::class, 'reimport']);
$r->get('/media/scene-video/{id:\d+}', [AiController::class, 'video']);

// Modul fase berikutnya
$r->get('/module/{slug}', [ModuleController::class, 'show']);

// Sistem
$r->get('/api-connections', [ApiConnectionsController::class, 'index']);
$r->post('/api-connections/gemini/test', [ApiConnectionsController::class, 'testGemini']);
$r->post('/api-connections/gemini/model', [ApiConnectionsController::class, 'saveGeminiModel']);
$r->post('/api-connections/gemini/video', [ApiConnectionsController::class, 'saveGeminiVideo']);
$r->post('/api-connections/aiport', [ApiConnectionsController::class, 'saveAiport']);
$r->post('/api-connections/aiport/balance', [ApiConnectionsController::class, 'aiportBalance']);
$r->get('/settings', [SettingsController::class, 'index']);
$r->post('/settings/general', [SettingsController::class, 'saveGeneral']);
$r->post('/settings/password', [SettingsController::class, 'changePassword']);
$r->post('/settings/backup', [SettingsController::class, 'createBackup']);
$r->get('/settings/backup/{name}', [SettingsController::class, 'downloadBackup']);
$r->get('/audit-log', [AuditController::class, 'index']);

return $r;
