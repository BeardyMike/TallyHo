<?php
use App\Support\Security;
$isDarkStage = !empty($darkStage);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Security::e($csrfToken) ?>">
    <title><?= Security::e($pageTitle ?? 'TallyHo') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= Security::e($appConfig['base_url']) ?>/assets/css/tallyho.css">
</head>
<body class="<?= $isDarkStage ? 'theme-stage' : 'theme-light' ?>" data-base-url="<?= Security::e($appConfig['base_url']) ?>">
    <header class="topbar">
        <div class="topbar-inner">
            <a href="<?= Security::e($appConfig['base_url']) ?>/" class="brand">
                <span class="brand-mark"></span>
                <span class="brand-name">TallyHo</span>
            </a>
            <nav class="topbar-nav">
                <a href="<?= Security::e($appConfig['base_url']) ?>/" class="nav-link">Join</a>
                <a href="<?= Security::e($appConfig['base_url']) ?>/host" class="nav-link">Host Console</a>
            </nav>
        </div>
    </header>
    <main class="container">
        <?php require $viewFile; ?>
    </main>
    <script src="<?= Security::e($appConfig['base_url']) ?>/assets/js/qr-mini.js"></script>
    <script src="<?= Security::e($appConfig['base_url']) ?>/assets/js/tallyho-live.js"></script>
</body>
</html>
