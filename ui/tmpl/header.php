<?php
$sections = require __DIR__ . '/../navigation.php';
$activeSection = 'home';
foreach ($sections as $key => $section) {
    foreach ($section['groups'] as $tabs) if (isset($tabs[$active])) $activeSection = $key;
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · KagrenacServer · A Trade of Immersion</title>
    <link rel="icon" type="image/png" href="<?= e($uiBase) ?>/images/kagrenac.png">
    <link rel="stylesheet" href="<?= e($uiBase) ?>/css/style_new.css">
    <link rel="stylesheet" href="<?= e($uiBase) ?>/css/navbar.css">
    <link rel="stylesheet" href="<?= e($uiBase) ?>/css/chim-theme.css">
    <link rel="stylesheet" href="<?= e($uiBase) ?>/css/hub-navigation.css">
    <link rel="stylesheet" href="<?= e($uiBase) ?>/css/style.css">
    <link rel="stylesheet" href="<?= e($uiBase) ?>/css/mca-dashboard.css">
    <script src="<?= e($uiBase) ?>/bulk_manage.js" defer></script>
</head>
<body class="mca-dashboard<?= $activeSection !== 'home' ? ' hub-page' : '' ?>">
<a class="skip" href="#content">Skip to content</a>
<header class="mca-banner">
    <a href="<?= e($uiBase) ?>/index.php"><img src="<?= e($uiBase) ?>/images/kagrenac.png" alt="" width="42" height="42"><span><strong>KAGRENAC</strong><small>A Trade of Immersion</small></span></a>
    <span class="mca-banner-note">SERVER CONSOLE<br><small>MCA integration · Local administration</small></span>
</header>
<div class="mca-shell">
    <nav class="mca-sidebar" aria-label="Main navigation">
        <h2>Kagrenac menu</h2>
        <?php foreach ($sections as $key=>$section): ?>
            <a class="<?= $key === $activeSection ? 'mca-current' : '' ?>" href="<?= e($uiBase . '/' . $section['href']) ?>"<?= $key === $activeSection ? ' aria-current="page"' : '' ?>><span aria-hidden="true"><?= e($section['icon']) ?></span><?= e($section['label']) ?></a>
        <?php endforeach; ?>
    </nav>
    <main class="mca-content" id="content">
        <div class="page-header mca-page-head"><h1><?= e($title) ?></h1></div>
        <?php if ($activeSection !== 'home') require __DIR__ . '/section_navigation.php'; ?>
