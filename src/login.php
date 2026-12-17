<?php
require __DIR__ . '/config.php';

if (!empty($_SESSION['user'])) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['ten_dang_nhap'] ?? ''));
    $password = (string) ($_POST['mat_khau'] ?? '');
    $statement = db()->prepare('SELECT ma_nd, ten_dang_nhap, mat_khau, ho_ten, quyen FROM nguoi_dung WHERE ten_dang_nhap = ? LIMIT 1');
    $statement->execute([$username]);
    $user = $statement->fetch();

    if ($user && (password_verify($password, $user['mat_khau']) || hash_equals((string) $user['mat_khau'], $password))) {
        if (!password_get_info($user['mat_khau'])['algo']) {
            $upgrade = db()->prepare('UPDATE nguoi_dung SET mat_khau = ? WHERE ma_nd = ?');
            $upgrade->execute([password_hash($password, PASSWORD_DEFAULT), $user['ma_nd']]);
        }
        session_regenerate_id(true);
        unset($user['mat_khau']);
        $_SESSION['user'] = $user;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['_created_at'] = time();
        $_SESSION['_last_activity_at'] = time();
        redirect('index.php');
    }
    $error = 'Tên đăng nhập hoặc mật khẩu không chính xác.';
}

$pageTitle = 'Đăng nhập';
$tvuLogoUrl = tvu_asset('tvu-logo');
$campusHeroUrl = tvu_campus_photo();
$campusWalkwayUrl = tvu_walkway_photo();
require __DIR__ . '/header.php';
?>
<section class="auth-split">
    <aside class="auth-showcase" id="portal-intro">
        <img class="auth-showcase-bg" src="<?= e($campusHeroUrl) ?>" onerror="this.hidden=true;this.closest('.auth-showcase').classList.add('photo-unavailable');" alt="Ảnh toàn cảnh Đại học Trà Vinh">
        <div class="auth-showcase-overlay" aria-hidden="true"></div>

        <div class="auth-showcase-inner">
            <div class="auth-uni-header">
                <span class="auth-logo-ring">
                    <img src="<?= e($tvuLogoUrl) ?>" width="60" height="60" alt="Logo Đại học Trà Vinh">
                </span>
                <div>
                    <strong>ĐẠI HỌC TRÀ VINH</strong>
                    <small>HỆ THỐNG QUẢN LÝ CÂY XANH NỘI BỘ</small>
                </div>
            </div>

            <div class="auth-showcase-copy">
                <span class="auth-green-badge">🌿 MÔ HÌNH ĐẠI HỌC XANH BỀN VỮNG</span>
                <h1>Không gian xanh học đường<br><span>Đại học Trà Vinh</span></h1>
                <p>Nền tảng số hóa theo dõi hiện trạng sinh trưởng, định vị GPS từng vị trí cây và ghi nhận công tác chăm sóc định kỳ trên toàn khuôn viên nhà trường.</p>

                <div class="auth-feature-grid">
                    <div class="auth-feature-item">
                        <strong>Hồ sơ cây xanh</strong>
                        <small>Tra cứu loài cây, tình trạng &amp; phụ trách</small>
                    </div>
                    <div class="auth-feature-item">
                        <strong>Bản đồ khuôn viên</strong>
                        <small>Định vị trực quan theo tọa độ GPS</small>
                    </div>
                    <div class="auth-feature-item">
                        <strong>Lịch sử chăm sóc</strong>
                        <small>Theo dõi tưới nước, bón phân, cắt tỉa</small>
                    </div>
                    <div class="auth-feature-item">
                        <strong>Thống kê khu vực</strong>
                        <small>Báo cáo tổng hợp toàn khuôn viên</small>
                    </div>
                </div>
            </div>

            <div class="auth-mini-gallery">
                <img src="<?= e($campusWalkwayUrl) ?>" onerror="this.hidden=true;this.closest('.auth-mini-gallery').classList.add('photo-unavailable');" alt="Sinh viên vận động dưới tán cây xanh trong khuôn viên Đại học Trà Vinh">
                <div>
                    <strong>Khuôn viên Xanh — Sạch — Đẹp</strong>
                    <small><a class="photo-credit" href="<?= e(TVU_WALKWAY_PHOTO_SOURCE) ?>" target="_blank" rel="noopener noreferrer">Ảnh: Dương Ngọc Vân Khanh · TVU (2025)</a></small>
                </div>
            </div>
        </div>
    </aside>

    <section class="auth-form-side" id="support" aria-label="Biểu mẫu đăng nhập">
        <form class="auth-card" method="post">
            <div class="auth-card-head">
                <img class="auth-card-logo" src="<?= e($tvuLogoUrl) ?>" width="72" height="72" alt="Logo Đại học Trà Vinh">
                <div class="eyebrow">CỔNG THÔNG TIN NỘI BỘ</div>
                <h2>Đăng nhập hệ thống</h2>
                <p class="muted">Sử dụng tài khoản cán bộ hoặc nhân viên chăm sóc được cấp để tiếp tục.</p>
            </div>

            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <label>Tên đăng nhập
                <input name="ten_dang_nhap" autocomplete="username" placeholder="Nhập tên đăng nhập" required autofocus>
            </label>
            <label>Mật khẩu
                <input type="password" name="mat_khau" autocomplete="current-password" placeholder="Nhập mật khẩu" required>
            </label>
            <button class="button button-primary button-wide" type="submit">Đăng nhập hệ thống →</button>

            <div class="auth-public-actions">
                <a class="button button-emerald button-wide" href="report.php">⚠ Báo cáo cây ngã đổ / sâu bệnh</a>
                <a class="auth-hotline-link" href="tel:<?= e(TVU_HOTLINE_TEL) ?>">☎ Hotline gọi khẩn cấp: <strong><?= e(TVU_HOTLINE_DISPLAY) ?></strong></a>
            </div>

            <div class="auth-support-note">
                <strong>Hỗ trợ tài khoản</strong>
                <p>Liên hệ quản trị viên hệ thống nếu bạn chưa được cấp tài khoản hoặc cần đặt lại mật khẩu.</p>
            </div>
            <div class="auth-card-foot">© Đại học Trà Vinh</div>
        </form>
    </section>
</section>
<?php require __DIR__ . '/footer.php'; ?>