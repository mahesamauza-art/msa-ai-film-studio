<?php

use App\Core\Auth;
use App\Core\Catalog;
use App\Core\View;

$user = Auth::user();
?><!doctype html>
<html lang="id" class="h-full">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(\App\Core\Csrf::token()) ?>">
<title><?= e($title ?? 'Dashboard') ?> · MSA AI FILM STUDIO</title>
<link rel="icon" href="<?= asset('img/logo.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="h-full bg-ink-950 text-slate-200 antialiased">
<div id="sidebar-backdrop" class="fixed inset-0 z-30 bg-black/60 hidden lg:hidden" data-sidebar-close></div>

<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full lg:translate-x-0 transition-transform duration-300 bg-ink-900/95 backdrop-blur border-r border-white/5 flex flex-col">
    <a href="<?= url('/') ?>" class="flex items-center gap-3 px-5 h-16 border-b border-white/5 shrink-0">
        <img src="<?= asset('img/logo.svg') ?>" alt="" class="w-9 h-9">
        <div class="leading-tight">
            <div class="font-bold tracking-wide text-white text-sm">MSA AI FILM STUDIO</div>
            <div class="text-[10px] uppercase tracking-[0.2em] text-accent-400">Production System</div>
        </div>
    </a>
    <nav class="flex-1 overflow-y-auto py-3 px-3 space-y-0.5 text-sm">
        <?php
        // Halaman di dalam proyek (/projects/{uuid}/storyboard dst.) menyalakan menu langkahnya, bukan "Film Saya"
        $sub = preg_match('#^/projects/[0-9a-f\-]{36}/([a-z\-]+)#', \App\Core\Http::path(), $mm) ? $mm[1] : '';
        $subMap = ['script' => '/scriptwriter', 'storyboard' => '/storyboard', 'scenes' => '/storyboard', 'images' => '/storyboard', 'ai' => '/storyboard',
            'flow' => '/flow', 'voice' => '/voice', 'sound' => '/voice', 'editor' => '/editor', 'export' => '/editor'];
        $subActive = $subMap[$sub] ?? null;
        foreach (Catalog::menu() as $item):
            if (is_string($item)): ?>
                <div class="px-3 pt-4 pb-1 text-[10px] uppercase tracking-widest text-slate-500"><?= e($item) ?></div>
            <?php continue; endif;
            [$label, $path, $iconPath, $alt] = $item;
            $active = $subActive !== null ? $path === $subActive : (is_active_path($path) || (bool) array_filter($alt, fn($x) => is_active_path($x))); ?>
            <a href="<?= url($path) ?>" class="nav-link <?= $active ? 'nav-link-active' : '' ?>">
                <?= icon($iconPath, 'w-[18px] h-[18px] shrink-0') ?>
                <span class="flex-1 truncate"><?= e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="p-3 border-t border-white/5 text-xs text-slate-500">v<?= e(APP_VERSION) ?></div>
</aside>

<div class="lg:pl-64 min-h-full flex flex-col">
    <header class="sticky top-0 z-20 h-16 flex items-center gap-3 px-4 sm:px-6 bg-ink-950/80 backdrop-blur border-b border-white/5">
        <button type="button" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-white/5" data-sidebar-open aria-label="Buka menu">
            <?= icon('M4 6h16M4 12h16M4 18h16') ?>
        </button>
        <h1 class="text-base sm:text-lg font-semibold text-white truncate flex-1"><?= e($title ?? '') ?></h1>
        <a href="<?= url('/projects/create') ?>" class="btn btn-primary hidden sm:inline-flex"><?= icon('M12 5v14M5 12h14', 'w-4 h-4') ?> New Film</a>
        <div class="flex items-center gap-2">
            <div class="hidden md:block text-right leading-tight">
                <div class="text-sm text-white"><?= e($user['display_name'] ?? '') ?></div>
                <div class="text-[11px] text-slate-500 uppercase"><?= e($user['role'] ?? '') ?></div>
            </div>
            <form method="post" action="<?= url('/logout') ?>">
                <?= csrf_field() ?>
                <button class="p-2 rounded-lg hover:bg-white/5 text-slate-400 hover:text-white" title="Keluar" aria-label="Keluar">
                    <?= icon('M15 12H3m0 0l4-4m-4 4l4 4M10 4h8a2 2 0 012 2v12a2 2 0 01-2 2h-8') ?>
                </button>
            </form>
        </div>
    </header>

    <main class="flex-1 p-4 sm:p-6 lg:p-8 fade-in">
        <?php View::partial('flash', ['flash' => $flash]); ?>
        <?= $content ?>
    </main>
</div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
