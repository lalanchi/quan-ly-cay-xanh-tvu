<?php
require __DIR__ . '/config.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    log_activity('xem', 'dashboard', 'all', 'Xem trang tổng quan');
}

$pdo = db();
$isAdmin = $_SESSION['user']['quyen'] === 'Quản trị viên';
$totalTrees = 0;
$needsCare = 0;
$diseased = 0;
$areaCount = 0;
$assignedTreeCount = 0;
$assignedCareCount = 0;
$hasTreeData = false;
if ($isAdmin) {
    $totalTrees = (int) $pdo->query('SELECT COUNT(*) FROM cay_xanh')->fetchColumn();
    $needsCare = (int) $pdo->query("SELECT COUNT(*) FROM cay_xanh WHERE tinh_trang = 'Cần chăm sóc'")->fetchColumn();
    $diseased = (int) $pdo->query("SELECT COUNT(*) FROM cay_xanh WHERE tinh_trang = 'Bị sâu bệnh'")->fetchColumn();
    $areaCount = (int) $pdo->query('SELECT COUNT(*) FROM khu_vuc')->fetchColumn();
    $hasTreeData = $totalTrees > 0;
    $recent = $pdo->query('SELECT ls.ngay_thuc_hien, ls.hinh_thuc, c.ma_cay, lc.ten_loai_cay, nd.ho_ten FROM lich_su_cham_soc ls JOIN cay_xanh c ON c.ma_cay = ls.ma_cay JOIN loai_cay lc ON lc.ma_loai_cay = c.ma_loai_cay LEFT JOIN nguoi_dung nd ON nd.ma_nd = ls.ma_nd_thuc_hien ORDER BY ls.ngay_thuc_hien DESC, ls.ma_lich DESC LIMIT 5')->fetchAll();
} else {
    $userId = (string) $_SESSION['user']['ma_nd'];
    $assignedTrees = $pdo->prepare('SELECT COUNT(*) FROM cay_xanh WHERE ma_nd_phu_trach=?');
    $assignedTrees->execute([$userId]);
    $assignedTreeCount = (int) $assignedTrees->fetchColumn();
    $careCount = $pdo->prepare('SELECT COUNT(*) FROM lich_su_cham_soc ls JOIN cay_xanh c ON c.ma_cay=ls.ma_cay WHERE c.ma_nd_phu_trach=?');
    $careCount->execute([$userId]);
    $assignedCareCount = (int) $careCount->fetchColumn();
    $recentCare = $pdo->prepare('SELECT ls.ngay_thuc_hien, ls.hinh_thuc, c.ma_cay, lc.ten_loai_cay, nd.ho_ten FROM lich_su_cham_soc ls JOIN cay_xanh c ON c.ma_cay = ls.ma_cay JOIN loai_cay lc ON lc.ma_loai_cay = c.ma_loai_cay LEFT JOIN nguoi_dung nd ON nd.ma_nd = ls.ma_nd_thuc_hien WHERE c.ma_nd_phu_trach=? ORDER BY ls.ngay_thuc_hien DESC, ls.ma_lich DESC LIMIT 5');
    $recentCare->execute([$userId]);
    $recent = $recentCare->fetchAll();
}
$pendingReports = 0;
try {
    $pendingReports = (int) $pdo->query("SELECT COUNT(*) FROM bao_cao_su_co WHERE trang_thai = 'Chờ xử lý'")->fetchColumn();
} catch (Throwable $e) {
    $pendingReports = 0;
}
$pageTitle = 'Tổng quan';
$tvuLogoUrl = tvu_asset('tvu-logo');
$campusHeroUrl = tvu_campus_photo();
$campusWalkwayUrl = tvu_walkway_photo();
require __DIR__ . '/header.php';
?>
<section class="dash-hero">
    <div class="dash-hero-copy">
        <div class="dash-hero-kicker">
            <img src="<?= e($tvuLogoUrl) ?>" width="42" height="42" alt="Logo Đại học Trà Vinh">
            <span>ĐẠI HỌC TRÀ VINH · HỆ THỐNG CÂY XANH</span>
        </div>
        <h1>Kính chào, <?= e($_SESSION['user']['ho_ten'] ?? 'bạn') ?></h1>
        <p>Theo dõi hiện trạng sinh trưởng, tuổi cây, vị trí GPS trên OpenStreetMap và lịch sử chăm sóc cây xanh trong khuôn viên Đại học Trà Vinh.</p>
        <div class="dash-hero-actions">
            <a class="button button-primary" href="trees.php">Tra cứu hồ sơ cây <span aria-hidden="true">→</span></a>
            <a class="button button-light" href="map.php">Bản đồ OpenStreetMap</a>
            <a class="button button-light" href="report.php">Báo cáo sự cố</a>
            <?php if ($isAdmin): ?>
                <a class="button button-emerald" href="tree_form.php">+ Thêm cây mới</a>
            <?php endif; ?>
        </div>
    </div>
    <figure class="dash-hero-photo">
        <img src="<?= e($campusHeroUrl) ?>" onerror="this.hidden=true;this.closest('figure').classList.add('photo-unavailable');" alt="Ảnh toàn cảnh Đại học Trà Vinh">
        <figcaption>
            <span class="hero-photo-tag">ĐẠI HỌC XANH TVU</span>
            <strong>Khuôn viên Đại học Trà Vinh</strong>
            <small><a class="photo-credit" href="https://commons.wikimedia.org/wiki/File:%C4%90%E1%BA%A1i_h%E1%BB%8Dc_Tr%C3%A0_Vinh.jpg" target="_blank" rel="noopener noreferrer">Ảnh: TruongVienNinh · Wikimedia Commons (CC0)</a></small>
        </figcaption>
    </figure>
</section>
<?php if ($isAdmin && $pendingReports > 0): ?>
<div class="alert alert-error">
    Hiện có <strong><?= number_format($pendingReports) ?></strong> báo cáo sự cố cây xanh đang chờ xử lý.
    <a class="text-link" href="admin.php?tab=reports">Xem và xử lý ngay →</a>
</div>
<?php endif; ?>

<?php if ($isAdmin): ?>
<section class="metric-grid" aria-label="Số liệu tổng quan">
    <article class="metric metric-green">
        <div class="metric-head">
            <span>Tổng số cây</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22v-7"/><path d="M17 15H7l2-5H7.5L12 3l4.5 7H15l2 5Z"/></svg>
            </span>
        </div>
        <strong><?= $hasTreeData ? number_format($totalTrees) : '—' ?></strong>
        <small><?= $hasTreeData ? 'Hồ sơ đang được quản lý' : 'Chưa có hồ sơ cây xanh' ?></small>
    </article>
    <article class="metric metric-yellow">
        <div class="metric-head">
            <span>Cần chăm sóc</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </span>
        </div>
        <strong><?= $needsCare > 0 ? number_format($needsCare) : '—' ?></strong>
        <small><?= $needsCare > 0 ? 'Cây cần được kiểm tra' : 'Chưa ghi nhận trường hợp' ?></small>
    </article>
    <article class="metric metric-red">
        <div class="metric-head">
            <span>Bị sâu bệnh</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </span>
        </div>
        <strong><?= $diseased > 0 ? number_format($diseased) : '—' ?></strong>
        <small><?= $diseased > 0 ? 'Cây cần được xử lý' : 'Chưa ghi nhận trường hợp' ?></small>
    </article>
    <article class="metric metric-blue">
        <div class="metric-head">
            <span>Khu vực quản lý</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></svg>
            </span>
        </div>
        <strong><?= $areaCount > 0 ? number_format($areaCount) : '—' ?></strong>
        <small><?= $areaCount > 0 ? 'Khu vực trong hệ thống' : 'Chưa có dữ liệu khu vực' ?></small>
    </article>
</section>
<?php endif; ?>

<?php if (!$isAdmin): ?>
<section class="employee-summary" aria-label="Tổng quan công việc nhân viên">
    <article class="employee-summary-card">
        <span>Cây bạn đang phụ trách</span>
        <strong><?= number_format($assignedTreeCount) ?></strong>
        <a class="text-link" href="trees.php">Mở danh sách cây <span aria-hidden="true">→</span></a>
    </article>
    <article class="employee-summary-card">
        <span>Lượt chăm sóc của cây bạn phụ trách</span>
        <strong><?= number_format($assignedCareCount) ?></strong>
        <small>Tổng lịch sử chăm sóc trong cơ sở dữ liệu</small>
    </article>
    <p class="employee-summary-note">Mở chi tiết từng cây để xem ghi chú quản trị và vị trí GPS.</p>
</section>
<?php endif; ?>

<section class="dash-columns">
    <div class="dash-card">
        <div class="section-heading">
            <div>
                <div class="eyebrow">CẬP NHẬT HOẠT ĐỘNG</div>
                <h2><?= $isAdmin ? 'Lịch chăm sóc gần đây' : 'Lịch chăm sóc trên cây bạn phụ trách' ?></h2>
            </div>
            <a class="text-link" href="trees.php">Xem tất cả <span aria-hidden="true">→</span></a>
        </div>
        <div class="table-wrap table-flat">
            <table>
                <thead><tr><th>Ngày</th><th>Mã cây</th><th>Loại cây</th><th>Hoạt động</th><th>Người thực hiện</th></tr></thead>
                <tbody>
                <?php if (!$recent): ?><tr><td colspan="5" class="empty">Chưa có hoạt động chăm sóc.</td></tr><?php endif; ?>
                <?php foreach ($recent as $item): ?>
                <tr>
                    <td><?= e($item['ngay_thuc_hien']) ?></td>
                    <td><a class="text-link" href="care.php?ma_cay=<?= rawurlencode($item['ma_cay']) ?>"><?= e($item['ma_cay']) ?></a></td>
                    <td><?= e($item['ten_loai_cay']) ?></td>
                    <td><span class="activity-chip"><?= e($item['hinh_thuc']) ?></span></td>
                    <td><?= e($item['ho_ten'] ?? 'Chưa xác định') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="dash-side-stack">
        <figure class="dash-walkway-card">
            <img src="<?= e($campusWalkwayUrl) ?>" onerror="this.hidden=true;this.closest('figure').classList.add('photo-unavailable');" alt="Sinh viên vận động dưới tán cây xanh trong khuôn viên Đại học Trà Vinh">
            <figcaption>
                <span class="hero-photo-tag">HOẠT ĐỘNG GIỮA THIÊN NHIÊN</span>
                <strong>Sinh viên vận động dưới tán cây</strong>
                <small><a class="photo-credit" href="<?= e(TVU_WALKWAY_PHOTO_SOURCE) ?>" target="_blank" rel="noopener noreferrer">Ảnh: Dương Ngọc Vân Khanh · TVU (2025)</a></small>
            </figcaption>
        </figure>
        <div class="dash-card">
            <div class="section-heading">
                <div>
                    <div class="eyebrow">TRUY CẬP NHANH</div>
                    <h2>Tác vụ thường dùng</h2>
                </div>
            </div>
            <div class="quick-stack">
                <a class="quick-row" href="trees.php">
                    <span class="quick-row-title"><strong>Danh sách cây xanh</strong><small>Tra cứu hồ sơ và cập nhật chăm sóc</small></span>
                    <span aria-hidden="true">→</span>
                </a>
                <a class="quick-row" href="map.php">
                    <span class="quick-row-title"><strong>Bản đồ OpenStreetMap</strong><small>Xem vị trí GPS của toàn bộ cây trong khuôn viên</small></span>
                    <span aria-hidden="true">→</span>
                </a>
                <a class="quick-row" href="report.php">
                    <span class="quick-row-title"><strong>Báo cáo sự cố cây xanh</strong><small>Gửi thông tin cây ngã đổ, sâu bệnh, gãy cành</small></span>
                    <span aria-hidden="true">→</span>
                </a>
                <?php if ($isAdmin): ?>
                <a class="quick-row" href="tree_form.php">
                    <span class="quick-row-title"><strong>Thêm hồ sơ cây mới</strong><small>Nhập thông tin và tọa độ GPS</small></span>
                    <span aria-hidden="true">→</span>
                </a>
                <a class="quick-row" href="stats.php">
                    <span class="quick-row-title"><strong>Báo cáo thống kê</strong><small>Phân tích sức khỏe cây theo khu vực</small></span>
                    <span aria-hidden="true">→</span>
                </a>
                <a class="quick-row" href="admin.php">
                    <span class="quick-row-title"><strong>Quản trị hệ thống</strong><small>Quản lý tài khoản, loài cây, khu vực</small></span>
                    <span aria-hidden="true">→</span>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>