<?php
declare(strict_types=1);

/**
 * @var string $pageTitle
 * @var string $activeNav
 * @var array  $navCounts
 */
$pageTitle =$pageTitle ?? 'Müze Kataloğu';
$activeNav =$activeNav ?? 'muzeler';
$flash     = get_flash();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — Müze Kataloğu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-icon" aria-hidden="true">🏛️</span>
                <span class="brand-text">Müze Kataloğu</span>
            </a>
            <nav class="nav" aria-label="Ana menü">
                <a href="index.php" class="nav-link <?= $activeNav === 'muzeler' ? 'active' : '' ?>">
                    Müzeler <span class="badge"><?= $navCounts['muzeler'] ?? 0 ?></span>
                </a>
                <a href="ulkeler.php" class="nav-link <?= $activeNav === 'ulkeler' ? 'active' : '' ?>">
                    Ülkeler <span class="badge"><?= $navCounts['ulkeler'] ?? 0 ?></span>
                </a>
                <a href="sehirler.php" class="nav-link <?= $activeNav === 'sehirler' ? 'active' : '' ?>">
                    Şehirler <span class="badge"><?= $navCounts['sehirler'] ?? 0 ?></span>
                </a>
                <a href="turler.php" class="nav-link <?= $activeNav === 'turler' ? 'active' : '' ?>">
                    Türler <span class="badge"><?= $navCounts['turler'] ?? 0 ?></span>
                </a>
            </nav>
        </div>
    </header>

    <main class="container main-content">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <span><?= e($flash['message']) ?></span>
                <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Kapat">&times;</button>
            </div>
        <?php endif; ?>