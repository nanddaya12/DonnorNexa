<?php
/** Main page layout: header, navigation, flash messages, content, footer. */
$authUser = $authUser ?? null;
$unread = $unread ?? 0;
$messages = $messages ?? \DonorNexa\Core\Session::messages();
$scripts = $scripts ?? [];
$pageTitle = ($title ?? '') !== '' ? $title . ' · DonorNexa' : 'DonorNexa · Connecting Donors. Bridging Lives. Saving Hope';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="DonorNexa connects verified hospitals with eligible blood donors in real time.">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%230f172a'/%3E%3Cpath d='M16 8v16M8 16h16' stroke='%23ffffff' stroke-width='2.5' stroke-linecap='round'/%3E%3C/svg%3E">
    <script>
        (function() {
            var theme = localStorage.getItem('dn_theme') || 'light';
            document.documentElement.setAttribute('data-theme', theme);
        })();
    </script>
    <!-- CSS is split per page/area. Order matters (later files override earlier ones). See public/assets/css/README.md -->
    <link rel="stylesheet" href="<?= e(asset('css/00-variables.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/01-base.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/02-navbar.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/03-buttons.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/04-alerts.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/05-home-hero.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/06-emergencies.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/07-home-how-compat.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/08-layout-helpers.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/09-auth-forms.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/10-donor.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/11-hospital.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/12-request-detail.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/13-shared-components.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/14-page-headers.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/15-donor-dashboard-extra.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/16-inventory.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/17-hospital-directory.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/18-avatar-badges.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/19-admin.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/20-footer.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/21-modal.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/22-responsive.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/23-print-motion.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/24-polish.css')) ?>">
</head>
<body data-csrf="<?= e(\DonorNexa\Core\Csrf::token()) ?>" data-api="<?= e(api_url('')) ?>">
<a class="skip-link" href="#main">Skip to main content</a>
<?php require __DIR__ . '/partials/navbar.php'; ?>
<main id="main" class="container">
    <?php require __DIR__ . '/partials/flash.php'; ?>
    <?= $content ?>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($scripts as $src): ?>
<script src="<?= e(asset($src)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
