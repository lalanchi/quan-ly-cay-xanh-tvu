<?php
require __DIR__ . '/config.php';
require_login();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $currentPassword = (string) ($_POST['mat_khau_hien_tai'] ?? '');
    $newPassword = (string) ($_POST['mat_khau_moi'] ?? '');
    $confirmPassword = (string) ($_POST['xac_nhan_mat_khau'] ?? '');

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $error = 'Vui lòng nhập đầy đủ thông tin.';
    } elseif (strlen($newPassword) < 8) {
        $error = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'Xác nhận mật khẩu mới không khớp.';
    } elseif ($newPassword === $currentPassword) {
        $error = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
    } else {
        $pdo = db();
        $statement = $pdo->prepare('SELECT mat_khau FROM nguoi_dung WHERE ma_nd = ?');
        $statement->execute([$_SESSION['user']['ma_nd']]);
        $storedPassword = $statement->fetchColumn();

        $validCurrentPassword = is_string($storedPassword)
            && (password_verify($currentPassword, $storedPassword)
                || hash_equals($storedPassword, $currentPassword));

        if (!$validCurrentPassword) {
            $error = 'Mật khẩu hiện tại không chính xác.';
        } else {
            $update = $pdo->prepare('UPDATE nguoi_dung SET mat_khau = ? WHERE ma_nd = ?');
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $_SESSION['user']['ma_nd']]);
            log_activity('đổi', 'password', (string) $_SESSION['user']['ma_nd'], 'Người dùng tự đổi mật khẩu');
            $success = 'Đổi mật khẩu thành công.';
        }
    }
}

$pageTitle = 'Đổi mật khẩu';
require __DIR__ . '/header.php';
?>
<section class="page-heading">
    <div>
        <div class="eyebrow">TÀI KHOẢN CÁ NHÂN</div>
        <h1>Đổi mật khẩu</h1>
        <p class="muted">Cập nhật mật khẩu đăng nhập của tài khoản hiện tại.</p>
    </div>
</section>

<section class="form-panel password-form">
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label>Mật khẩu hiện tại
            <input type="password" name="mat_khau_hien_tai" autocomplete="current-password" required>
        </label>
        <label>Mật khẩu mới (ít nhất 8 ký tự)
            <input type="password" name="mat_khau_moi" minlength="8" autocomplete="new-password" required>
        </label>
        <label>Xác nhận mật khẩu mới
            <input type="password" name="xac_nhan_mat_khau" minlength="8" autocomplete="new-password" required>
        </label>
        <div class="password-form-actions">
            <button class="button button-primary" type="submit">Cập nhật mật khẩu</button>
            <a class="button button-light" href="index.php">Quay lại trang chủ</a>
        </div>
    </form>
</section>
<?php require __DIR__ . '/footer.php'; ?>
