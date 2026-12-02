<!doctype html>
<html lang="id" class="h-full">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Masuk') ?> · MSA AI FILM STUDIO</title>
<link rel="icon" href="<?= asset('img/logo.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="h-full bg-ink-950 text-slate-200 antialiased cinematic-bg">
<main class="min-h-full flex items-center justify-center p-4 fade-in">
    <div class="w-full max-w-md">
        <?php \App\Core\View::partial('flash', ['flash' => $flash]); ?>
        <?= $content ?>
    </div>
</main>
</body>
</html>
