<?php
$pageTitle = $pageTitle ?? 'Quản lý cây xanh';
$currentScript = basename($_SERVER['PHP_SELF']);
$tvuLogoUrl = tvu_asset('tvu-logo');
$isLoggedIn = !empty($_SESSION['user']);
$userFullName = (string) ($_SESSION['user']['ho_ten'] ?? 'Người dùng');
$userRole = (string) ($_SESSION['user']['quyen'] ?? '');
$userInitial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($userFullName, 0, 1, 'UTF-8'), 'UTF-8')
    : strtoupper(substr($userFullName, 0, 1));
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Cây xanh TVU</title>
    <link rel="icon" href="<?= e($tvuLogoUrl) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="style.css?v=50">
    <?php if (in_array($pageTitle, ['Bản đồ khuôn viên', 'Sơ đồ khuôn viên', 'Bản đồ GPS', 'Thêm cây', 'Cập nhật cây', 'Lịch chăm sóc'], true)): ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <?php endif; ?>
</head>
<body class="<?= $isLoggedIn ? 'has-sidebar' : 'is-auth-page' ?>">
<?php if ($isLoggedIn): ?>
<div class="app-shell">
    <div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>
    <aside class="app-sidebar" id="app-sidebar" aria-label="Menu điều hướng chính">
        <a class="sidebar-brand" href="index.php" aria-label="Trang chủ Quản lý cây xanh Đại học Trà Vinh">
            <span class="sidebar-logo-ring">
                <img src="<?= e($tvuLogoUrl) ?>" width="50" height="50" alt="Logo Đại học Trà Vinh">
            </span>
            <span class="sidebar-brand-text">
                <strong>Cây xanh TVU</strong>
                <small>Đại học Trà Vinh</small>
            </span>
        </a>

        <div class="sidebar-section-label">ĐIỀU HƯỚNG</div>
        <nav class="sidebar-nav">
            <a href="index.php" <?= $currentScript === 'index.php' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
                <span>Tổng quan</span>
            </a>
            <a href="trees.php" <?= in_array($currentScript, ['trees.php', 'care.php', 'tree_form.php'], true) ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22v-7"/><path d="M17 15H7l2-5H7.5L12 3l4.5 7H15l2 5Z"/></svg>
                <span>Danh sách cây</span>
            </a>
            <a href="map.php" <?= $currentScript === 'map.php' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" y1="3" x2="9" y2="18"/><line x1="15" y1="6" x2="15" y2="21"/></svg>
                <span>Bản đồ khuôn viên</span>
            </a>
            <a href="report.php" <?= $currentScript === 'report.php' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span>Báo cáo sự cố cây</span>
            </a>
            <?php if ($userRole === 'Quản trị viên'): ?>
            <a href="stats.php" <?= $currentScript === 'stats.php' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                <span>Báo cáo thống kê</span>
            </a>
            <a href="admin.php" <?= $currentScript === 'admin.php' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.79 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>
                <span>Quản trị hệ thống</span>
            </a>
            <?php endif; ?>
        </nav>

        <a class="sidebar-hotline-box" href="tel:<?= e(TVU_HOTLINE_TEL) ?>">
            <span class="hotline-icon" aria-hidden="true">☎</span>
            <div>
                <small>HOTLINE KHẨN CẤP</small>
                <strong><?= e(TVU_HOTLINE_DISPLAY) ?></strong>
            </div>
        </a>

        <div class="sidebar-footer">
            <div class="sidebar-user">
                <span class="sidebar-user-avatar" aria-hidden="true"><?= e($userInitial) ?></span>
                <div class="sidebar-user-info">
                    <strong><?= e($userFullName) ?></strong>
                    <small><?= e($userRole ?: 'Thành viên') ?></small>
                </div>
            </div>
            <div class="sidebar-user-actions">
                <a class="sidebar-btn" href="change_password.php">Đổi mật khẩu</a>
                <a class="sidebar-btn sidebar-btn-danger" href="logout.php">Đăng xuất</a>
            </div>
        </div>
    </aside>

    <div class="app-main">
        <header class="app-topbar">
            <div class="app-topbar-left">
                <button class="sidebar-toggle" id="sidebar-toggle" type="button" aria-label="Mở menu điều hướng" aria-controls="app-sidebar" aria-expanded="false">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <span class="topbar-breadcrumb">
                    <span class="topbar-uni">Đại học Trà Vinh</span>
                    <span class="topbar-sep" aria-hidden="true">/</span>
                    <strong><?= e($pageTitle) ?></strong>
                </span>
            </div>
            <div class="app-topbar-right">
                <a class="topbar-hotline-link" href="tel:<?= e(TVU_HOTLINE_TEL) ?>">☎ Hotline: <?= e(TVU_HOTLINE_DISPLAY) ?></a>
                <span class="topbar-campus-pill">
                    <img src="<?= e($tvuLogoUrl) ?>" width="22" height="22" alt="">
                    <span>Cổng cây xanh TVU</span>
                </span>
            </div>
        </header>
        <main class="container">
<?php else: ?>
<div class="auth-shell">
    <main class="auth-main">
<?php endif; ?>
