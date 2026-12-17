<?php
require __DIR__ . '/config.php';
require_admin();

$pdo = db();
$tab = (string) ($_GET['tab'] ?? 'users');
if (!in_array($tab, ['users', 'species', 'areas', 'trees', 'reports', 'activity'], true)) {
    $tab = 'users';
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    log_activity('xem', 'admin', $tab, 'Mở trang quản trị');
}
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $tab = (string) ($_POST['tab'] ?? 'users');

    try {
        if (!in_array($tab, ['users', 'species', 'areas', 'reports'], true)) {
            throw new InvalidArgumentException('Danh mục quản trị không hợp lệ.');
        }
        if (!in_array($action, ['save', 'delete', 'update_report', 'delete_report'], true)) {
            throw new InvalidArgumentException('Thao tác quản trị không hợp lệ.');
        }
        $pdo->beginTransaction();
        if ($tab === 'users') {
            $username = trim((string) ($_POST['ten_dang_nhap'] ?? ''));
            $name = trim((string) ($_POST['ho_ten'] ?? ''));
            $role = trim((string) ($_POST['quyen'] ?? ''));
            $password = (string) ($_POST['mat_khau'] ?? '');
            $id = trim((string) ($_POST['ma_nd'] ?? ''));

            if ($action === 'save') {
                if (!preg_match('/\A[a-zA-Z0-9_.-]{3,30}\z/', $username)) {
                    throw new InvalidArgumentException('Tên đăng nhập chỉ gồm 3-30 ký tự chữ, số, dấu ., _ hoặc -.');
                }
                if ($name === '' || mb_strlen($name) > 60) {
                    throw new InvalidArgumentException('Họ tên phải từ 1 đến 60 ký tự.');
                }
                if (!in_array($role, ['Quản trị viên', 'Nhân viên chăm sóc'], true)) {
                    throw new InvalidArgumentException('Vai trò không hợp lệ.');
                }
                if ($id === '') {
                    $next = (int) $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(ma_nd, 3) AS UNSIGNED)), 0) + 1 FROM nguoi_dung WHERE ma_nd LIKE 'ND%'")->fetchColumn();
                    $id = 'ND' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
                    if (strlen($id) > 5 || $password === '') {
                        throw new InvalidArgumentException('Mật khẩu không được để trống.');
                    }
                    if (strlen($password) < 8) {
                        throw new InvalidArgumentException('Mật khẩu phải có ít nhất 8 ký tự.');
                    }
                    $statement = $pdo->prepare('INSERT INTO nguoi_dung (ma_nd, ten_dang_nhap, mat_khau, ho_ten, quyen) VALUES (?, ?, ?, ?, ?)');
                    $statement->execute([$id, $username, password_hash($password, PASSWORD_DEFAULT), $name, $role]);
                    log_activity('thêm', 'user', $id, 'Tạo tài khoản ' . $username);
                    $success = 'Đã thêm tài khoản.';
                } else {
                    $existingUser = $pdo->prepare('SELECT quyen FROM nguoi_dung WHERE ma_nd=? FOR UPDATE');
                    $existingUser->execute([$id]);
                    $currentRole = $existingUser->fetchColumn();
                    if (!is_string($currentRole)) {
                        throw new InvalidArgumentException('Không tìm thấy tài khoản cần cập nhật.');
                    }
                    if ($id === $_SESSION['user']['ma_nd'] && $role !== 'Quản trị viên') {
                        throw new InvalidArgumentException('Không thể tự hạ quyền tài khoản đang đăng nhập.');
                    }
                    if ($currentRole === 'Quản trị viên' && $role !== 'Quản trị viên') {
                        $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM nguoi_dung WHERE quyen='Quản trị viên'")->fetchColumn();
                        if ($adminCount <= 1) {
                            throw new InvalidArgumentException('Hệ thống cần ít nhất một tài khoản quản trị viên.');
                        }
                    }
                    $statement = $pdo->prepare('UPDATE nguoi_dung SET ten_dang_nhap=?, ho_ten=?, quyen=? WHERE ma_nd=?');
                    $statement->execute([$username, $name, $role, $id]);
                    if ($password !== '') {
                        if (strlen($password) < 8) {
                            throw new InvalidArgumentException('Mật khẩu phải có ít nhất 8 ký tự.');
                        }
                        $statement = $pdo->prepare('UPDATE nguoi_dung SET mat_khau=? WHERE ma_nd=?');
                        $statement->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                    }
                    log_activity('sửa', 'user', $id, 'Cập nhật tài khoản ' . $username);
                    $success = 'Đã cập nhật tài khoản.';
                }
            } elseif ($action === 'delete') {
                if ($id === $_SESSION['user']['ma_nd']) {
                    throw new InvalidArgumentException('Không thể xóa tài khoản đang đăng nhập.');
                }
                $existingUser = $pdo->prepare('SELECT quyen FROM nguoi_dung WHERE ma_nd=? FOR UPDATE');
                $existingUser->execute([$id]);
                $currentRole = $existingUser->fetchColumn();
                if (!is_string($currentRole)) {
                    throw new InvalidArgumentException('Không tìm thấy tài khoản cần xóa.');
                }
                if ($currentRole === 'Quản trị viên') {
                    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM nguoi_dung WHERE quyen='Quản trị viên'")->fetchColumn();
                    if ($adminCount <= 1) {
                        throw new InvalidArgumentException('Không thể xóa tài khoản quản trị viên cuối cùng.');
                    }
                }
                $used = $pdo->prepare('SELECT (SELECT COUNT(*) FROM cay_xanh WHERE ma_nd_phu_trach=?)+(SELECT COUNT(*) FROM lich_su_cham_soc WHERE ma_nd_thuc_hien=?)');
                $used->execute([$id, $id]);
                $usedCount = (int) $used->fetchColumn();
                if ($usedCount > 0) {
                    throw new InvalidArgumentException('Không thể xóa tài khoản đang được gán cho cây hoặc lịch chăm sóc.');
                }
                $statement = $pdo->prepare('DELETE FROM nguoi_dung WHERE ma_nd=?');
                $statement->execute([$id]);
                log_activity('xóa', 'user', $id, 'Xóa tài khoản');
                $success = 'Đã xóa tài khoản.';
            }
        } elseif ($tab === 'species') {
            $id = trim((string) ($_POST['ma_loai_cay'] ?? ''));
            $name = trim((string) ($_POST['ten_loai_cay'] ?? ''));
            $age = (int) ($_POST['tuoi_trung_binh'] ?? 0);
            $care = trim((string) ($_POST['yeu_cau_cham_soc'] ?? ''));
            if ($action === 'save') {
                if ($name === '' || mb_strlen($name) > 80) {
                    throw new InvalidArgumentException('Tên loại cây không hợp lệ.');
                }
                if ($age < 0 || $age > 10000) {
                    throw new InvalidArgumentException('Tuổi trung bình phải từ 0 đến 10000 năm.');
                }
                if (mb_strlen($care) > 250) {
                    throw new InvalidArgumentException('Yêu cầu chăm sóc tối đa 250 ký tự.');
                }
                if ($id === '') {
                    $next = (int) $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(ma_loai_cay, 3) AS UNSIGNED)), 0) + 1 FROM loai_cay WHERE ma_loai_cay LIKE 'LC%'")->fetchColumn();
                    $id = 'LC' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
                    if (strlen($id) > 5) throw new InvalidArgumentException('Đã đạt giới hạn mã loại cây.');
                    $statement = $pdo->prepare('INSERT INTO loai_cay (ma_loai_cay, ten_loai_cay, tuoi_trung_binh, yeu_cau_cham_soc) VALUES (?, ?, ?, ?)');
                    $statement->execute([$id, $name, $age, $care ?: null]);
                    log_activity('thêm', 'species', $id, $name);
                    $success = 'Đã thêm loại cây.';
                } else {
                    $existingSpecies = $pdo->prepare('SELECT 1 FROM loai_cay WHERE ma_loai_cay=? FOR UPDATE');
                    $existingSpecies->execute([$id]);
                    if (!$existingSpecies->fetchColumn()) {
                        throw new InvalidArgumentException('Không tìm thấy loại cây cần cập nhật.');
                    }
                    $statement = $pdo->prepare('UPDATE loai_cay SET ten_loai_cay=?, tuoi_trung_binh=?, yeu_cau_cham_soc=? WHERE ma_loai_cay=?');
                    $statement->execute([$name, $age, $care ?: null, $id]);
                    log_activity('sửa', 'species', $id, $name);
                    $success = 'Đã cập nhật loại cây.';
                }
            } elseif ($action === 'delete') {
                $existingSpecies = $pdo->prepare('SELECT 1 FROM loai_cay WHERE ma_loai_cay=? FOR UPDATE');
                $existingSpecies->execute([$id]);
                if (!$existingSpecies->fetchColumn()) {
                    throw new InvalidArgumentException('Không tìm thấy loại cây cần xóa.');
                }
                $check = $pdo->prepare('SELECT COUNT(*) FROM cay_xanh WHERE ma_loai_cay=?');
                $check->execute([$id]);
                if ((int) $check->fetchColumn() > 0) throw new InvalidArgumentException('Không thể xóa loại cây đang có hồ sơ cây.');
                $pdo->prepare('DELETE FROM loai_cay WHERE ma_loai_cay=?')->execute([$id]);
                log_activity('xóa', 'species', $id, 'Xóa loại cây');
                $success = 'Đã xóa loại cây.';
            }
        } elseif ($tab === 'areas') {
            $id = trim((string) ($_POST['ma_khu'] ?? ''));
            $name = trim((string) ($_POST['ten_khu'] ?? ''));
            $note = trim((string) ($_POST['ghi_chu'] ?? ''));
            if ($action === 'save') {
                if ($name === '' || mb_strlen($name) > 100) {
                    throw new InvalidArgumentException('Tên khu vực không hợp lệ.');
                }
                if (mb_strlen($note) > 200) {
                    throw new InvalidArgumentException('Ghi chú tối đa 200 ký tự.');
                }
                if ($id === '') {
                    $next = (int) $pdo->query("SELECT COALESCE(MAX(CAST(ma_khu AS UNSIGNED)), 0) + 1 FROM khu_vuc WHERE ma_khu REGEXP '^[0-9]{1,2}$'")->fetchColumn();
                    while ($next <= 99) {
                        $id = str_pad((string) $next, 2, '0', STR_PAD_LEFT);
                        $exists = $pdo->prepare('SELECT 1 FROM khu_vuc WHERE ma_khu=?');
                        $exists->execute([$id]);
                        if (!$exists->fetchColumn()) {
                            break;
                        }
                        $next++;
                    }
                    if ($next > 99) throw new InvalidArgumentException('Đã đạt giới hạn mã khu vực.');
                    $pdo->prepare('INSERT INTO khu_vuc (ma_khu, ten_khu, ghi_chu) VALUES (?, ?, ?)')->execute([$id, $name, $note ?: null]);
                    log_activity('thêm', 'area', $id, $name);
                    $success = 'Đã thêm khu vực.';
                } else {
                    $existingArea = $pdo->prepare('SELECT 1 FROM khu_vuc WHERE ma_khu=? FOR UPDATE');
                    $existingArea->execute([$id]);
                    if (!$existingArea->fetchColumn()) {
                        throw new InvalidArgumentException('Không tìm thấy khu vực cần cập nhật.');
                    }
                    $pdo->prepare('UPDATE khu_vuc SET ten_khu=?, ghi_chu=? WHERE ma_khu=?')->execute([$name, $note ?: null, $id]);
                    log_activity('sửa', 'area', $id, $name);
                    $success = 'Đã cập nhật khu vực.';
                }
            } elseif ($action === 'delete') {
                $existingArea = $pdo->prepare('SELECT 1 FROM khu_vuc WHERE ma_khu=? FOR UPDATE');
                $existingArea->execute([$id]);
                if (!$existingArea->fetchColumn()) {
                    throw new InvalidArgumentException('Không tìm thấy khu vực cần xóa.');
                }
                $check = $pdo->prepare('SELECT COUNT(*) FROM cay_xanh WHERE ma_khu=?');
                $check->execute([$id]);
                if ((int) $check->fetchColumn() > 0) throw new InvalidArgumentException('Không thể xóa khu vực đang có hồ sơ cây.');
                $pdo->prepare('DELETE FROM khu_vuc WHERE ma_khu=?')->execute([$id]);
                log_activity('xóa', 'area', $id, 'Xóa khu vực');
                $success = 'Đã xóa khu vực.';
            }
        } elseif ($tab === 'reports') {
            $reportId = (int) ($_POST['report_id'] ?? 0);
            if ($reportId <= 0) {
                throw new InvalidArgumentException('Mã báo cáo không hợp lệ.');
            }
            if ($action === 'update_report') {
                $status = trim((string) ($_POST['trang_thai'] ?? ''));
                $note = trim((string) ($_POST['ghi_chu_xu_ly'] ?? ''));
                if (!in_array($status, ['Chờ xử lý', 'Đang xử lý', 'Đã xử lý'], true)) {
                    throw new InvalidArgumentException('Trạng thái xử lý không hợp lệ.');
                }
                if (mb_strlen($note) > 255) {
                    throw new InvalidArgumentException('Ghi chú xử lý tối đa 255 ký tự.');
                }
                $stmt = $pdo->prepare('UPDATE bao_cao_su_co SET trang_thai=?, ghi_chu_xu_ly=?, nguoi_xu_ly=?, thoi_gian_xu_ly=NOW() WHERE id=?');
                $stmt->execute([$status, $note ?: null, $_SESSION['user']['ma_nd'], $reportId]);
                log_activity('sửa', 'report', (string) $reportId, 'Cập nhật trạng thái: ' . $status);
                $success = 'Đã cập nhật trạng thái báo cáo sự cố #' . $reportId . '.';
            } elseif ($action === 'delete_report') {
                $pdo->prepare('DELETE FROM bao_cao_su_co WHERE id=?')->execute([$reportId]);
                log_activity('xóa', 'report', (string) $reportId, 'Xóa báo cáo sự cố');
                $success = 'Đã xóa báo cáo sự cố #' . $reportId . '.';
            }
        }
        $pdo->commit();
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = 'Không thể lưu dữ liệu. Tên đăng nhập hoặc mã dữ liệu có thể đã tồn tại.';
    }
}

$users = $pdo->query(
    'SELECT nd.ma_nd, nd.ten_dang_nhap, nd.ho_ten, nd.quyen,
            (SELECT COUNT(*)
             FROM lich_su_cham_soc ls
             JOIN cay_xanh c ON c.ma_cay = ls.ma_cay
             WHERE c.ma_nd_phu_trach = nd.ma_nd) AS so_luot_cham_soc
     FROM nguoi_dung nd
     ORDER BY nd.ho_ten'
)->fetchAll();
$species = $pdo->query('SELECT ma_loai_cay, ten_loai_cay, tuoi_trung_binh, yeu_cau_cham_soc FROM loai_cay ORDER BY ten_loai_cay')->fetchAll();
$areas = $pdo->query('SELECT ma_khu, ten_khu, ghi_chu FROM khu_vuc ORDER BY ten_khu')->fetchAll();
$treeSearch = trim((string) ($_GET['q'] ?? ''));
$treeSql = 'SELECT c.ma_cay, c.tinh_trang, c.ngay_trong, lc.ten_loai_cay, kv.ten_khu, nd.ho_ten AS nguoi_phu_trach
            FROM cay_xanh c
            JOIN loai_cay lc ON lc.ma_loai_cay = c.ma_loai_cay
            JOIN khu_vuc kv ON kv.ma_khu = c.ma_khu
            LEFT JOIN nguoi_dung nd ON nd.ma_nd = c.ma_nd_phu_trach';
$treeParams = [];
if ($treeSearch !== '') {
    $treeSql .= ' WHERE c.ma_cay LIKE ? OR lc.ten_loai_cay LIKE ? OR kv.ten_khu LIKE ? OR c.tinh_trang LIKE ? OR nd.ho_ten LIKE ?';
    $term = '%' . $treeSearch . '%';
    $treeParams = [$term, $term, $term, $term, $term];
}
$treeSql .= ' ORDER BY c.ma_cay';
$treeStatement = $pdo->prepare($treeSql);
$treeStatement->execute($treeParams);
$managedTrees = $treeStatement->fetchAll();
$activity = $pdo->query(
    'SELECT nk.ma_nd, nk.hanh_dong, nk.doi_tuong, nk.ma_doi_tuong, nk.chi_tiet, nk.thoi_gian, nd.ho_ten
     FROM nhat_ky_hoat_dong nk
     LEFT JOIN nguoi_dung nd ON nd.ma_nd = nk.ma_nd
     ORDER BY nk.thoi_gian DESC, nk.id DESC
     LIMIT 200'
)->fetchAll();
$activityActions = ['xem' => 'Xem', 'thêm' => 'Thêm', 'sửa' => 'Sửa', 'xóa' => 'Xóa'];
$activityEntities = ['tree' => 'Cây xanh', 'care' => 'Lịch chăm sóc', 'user' => 'Tài khoản', 'species' => 'Loại cây', 'area' => 'Khu vực', 'report' => 'Báo cáo sự cố', 'admin' => 'Quản trị', 'stats' => 'Thống kê', 'dashboard' => 'Tổng quan'];
$reports = $pdo->query(
    'SELECT r.*, kv.ten_khu, nd.ho_ten AS ten_nguoi_xu_ly
     FROM bao_cao_su_co r
     LEFT JOIN khu_vuc kv ON kv.ma_khu = r.ma_khu
     LEFT JOIN nguoi_dung nd ON nd.ma_nd = r.nguoi_xu_ly
     ORDER BY FIELD(r.trang_thai, "Chờ xử lý", "Đang xử lý", "Đã xử lý"), r.thoi_gian_bao DESC
     LIMIT 200'
)->fetchAll();
$pendingReportCount = count(array_filter($reports, static fn(array $r): bool => $r['trang_thai'] === 'Chờ xử lý'));
$pageTitle = 'Quản trị';
require __DIR__ . '/header.php';
?>
<section class="page-heading"><div><div class="eyebrow">DÀNH CHO QUẢN TRỊ VIÊN</div><h1>Quản trị hệ thống</h1><p class="muted">Quản lý cây xanh, báo cáo sự cố, tài khoản, loại cây và khu vực trong khuôn viên.</p></div></section>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
<nav class="admin-tabs" aria-label="Danh mục quản trị">
    <a href="?tab=trees" <?= $tab === 'trees' ? 'aria-current="page"' : '' ?>>Cây xanh</a>
    <a href="?tab=reports" <?= $tab === 'reports' ? 'aria-current="page"' : '' ?>>Báo cáo sự cố<?= $pendingReportCount > 0 ? ' (' . $pendingReportCount . ')' : '' ?></a>
    <a href="?tab=users" <?= $tab === 'users' ? 'aria-current="page"' : '' ?>>Tài khoản</a>
    <a href="?tab=species" <?= $tab === 'species' ? 'aria-current="page"' : '' ?>>Loại cây</a>
    <a href="?tab=areas" <?= $tab === 'areas' ? 'aria-current="page"' : '' ?>>Khu vực</a>
    <a href="?tab=activity" <?= $tab === 'activity' ? 'aria-current="page"' : '' ?>>Nhật ký</a>
</nav>

<?php if ($tab === 'trees'): ?>
<section class="admin-trees">
    <div class="admin-trees-heading">
        <div>
            <h2>Quản lý hồ sơ cây xanh</h2>
            <p class="muted">Tìm kiếm, thêm, cập nhật và xóa hồ sơ cây.</p>
        </div>
        <a class="button button-primary" href="tree_form.php">+ Thêm cây</a>
    </div>
    <form class="filter-bar" method="get">
        <input type="hidden" name="tab" value="trees">
        <label class="search-field">Tìm theo mã cây, loài, khu vực, tình trạng hoặc người phụ trách
            <input name="q" value="<?= e($treeSearch) ?>" placeholder="Ví dụ: C00001, Phượng, Khu Hiệu bộ">
        </label>
        <button class="button button-dark" type="submit">Tìm kiếm</button>
        <?php if ($treeSearch !== ''): ?><a class="button button-light" href="?tab=trees">Xóa lọc</a><?php endif; ?>
    </form>
    <div class="table-wrap"><table><thead><tr><th>Mã cây / Loài</th><th>Khu vực</th><th>Ngày trồng / Tuổi</th><th>Tình trạng</th><th>Phụ trách</th><th>Thao tác</th></tr></thead><tbody>
    <?php if (!$managedTrees): ?><tr><td colspan="6" class="empty">Không tìm thấy cây phù hợp.</td></tr><?php endif; ?>
    <?php foreach ($managedTrees as $tree): ?><tr>
        <td><strong><?= e($tree['ma_cay']) ?></strong><small class="table-sub"><?= e($tree['ten_loai_cay']) ?></small></td>
        <td><?= e($tree['ten_khu']) ?></td>
        <td><?= e($tree['ngay_trong'] ?: '—') ?><small class="table-sub">Tuổi: <?= e(format_tree_age($tree['ngay_trong'])) ?></small></td>
        <td><span class="status status-<?= $tree['tinh_trang'] === 'Tốt' ? 'good' : ($tree['tinh_trang'] === 'Cần chăm sóc' ? 'care' : 'ill') ?>"><?= e($tree['tinh_trang']) ?></span></td>
        <td><?= e($tree['nguoi_phu_trach'] ?? 'Chưa phân công') ?></td>
        <td class="actions">
            <a class="text-link" href="tree_form.php?ma_cay=<?= rawurlencode($tree['ma_cay']) ?>">Sửa</a>
            <form method="post" action="tree_delete.php" onsubmit="return confirm('Xóa cây này và toàn bộ lịch sử chăm sóc?')">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="ma_cay" value="<?= e($tree['ma_cay']) ?>">
                <button class="link-danger" type="submit">Xóa</button>
            </form>
        </td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endif; ?>

<?php if ($tab === 'reports'): ?>
<section class="admin-trees">
    <div class="admin-trees-heading">
        <div>
            <h2>Báo cáo sự cố cây xanh từ người dùng</h2>
            <p class="muted">Tiếp nhận các phản ánh cây ngã đổ, sâu bệnh, gãy cành từ sinh viên, giảng viên và người dân.</p>
        </div>
        <a class="button button-light" href="report.php">+ Mở trang báo cáo</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã / Thời gian</th>
                    <th>Sự cố / Mức độ</th>
                    <th>Cây / Khu vực</th>
                    <th>Mô tả &amp; Vị trí</th>
                    <th>Người báo</th>
                    <th>Trạng thái</th>
                    <th>Xử lý</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$reports): ?>
                <tr><td colspan="7" class="empty">Chưa có báo cáo sự cố nào.</td></tr>
            <?php endif; ?>
            <?php foreach ($reports as $rep): ?>
                <tr>
                    <td><strong>#<?= (int) $rep['id'] ?></strong><small class="table-sub"><?= e($rep['thoi_gian_bao']) ?></small></td>
                    <td>
                        <strong><?= e($rep['loai_su_co']) ?></strong>
                        <small class="table-sub"><span class="status <?= $rep['muc_do'] === 'Khẩn cấp' ? 'status-ill' : 'status-care' ?>"><?= e($rep['muc_do']) ?></span></small>
                    </td>
                    <td>
                        <?php if ($rep['ma_cay']): ?><a class="text-link" href="care.php?ma_cay=<?= rawurlencode($rep['ma_cay']) ?>"><?= e($rep['ma_cay']) ?></a><?php else: ?>Chưa rõ mã<?php endif; ?>
                        <small class="table-sub"><?= e($rep['ten_khu'] ?? 'Chưa rõ khu vực') ?></small>
                    </td>
                    <td>
                        <?= e($rep['mo_ta']) ?>
                        <?php if ($rep['vi_tri_mo_ta']): ?><small class="table-sub">Vị trí: <?= e($rep['vi_tri_mo_ta']) ?></small><?php endif; ?>
                    </td>
                    <td>
                        <?= e($rep['ten_nguoi_bao'] ?: 'Ẩn danh') ?>
                        <?php if ($rep['so_dien_thoai']): ?><small class="table-sub"><a class="text-link" href="tel:<?= e(preg_replace('/\s+/', '', $rep['so_dien_thoai'])) ?>"><?= e($rep['so_dien_thoai']) ?></a></small><?php endif; ?>
                    </td>
                    <td>
                        <span class="status <?= $rep['trang_thai'] === 'Đã xử lý' ? 'status-good' : ($rep['trang_thai'] === 'Đang xử lý' ? 'status-care' : 'status-ill') ?>"><?= e($rep['trang_thai']) ?></span>
                        <?php if ($rep['ghi_chu_xu_ly']): ?><small class="table-sub"><?= e($rep['ghi_chu_xu_ly']) ?></small><?php endif; ?>
                    </td>
                    <td class="actions">
                        <details>
                            <summary class="text-link">Cập nhật</summary>
                            <form class="admin-inline-form" method="post">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="tab" value="reports">
                                <input type="hidden" name="action" value="update_report">
                                <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                                <select name="trang_thai">
                                    <?php foreach (['Chờ xử lý', 'Đang xử lý', 'Đã xử lý'] as $st): ?>
                                    <option <?= $rep['trang_thai'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input name="ghi_chu_xu_ly" maxlength="255" value="<?= e($rep['ghi_chu_xu_ly'] ?? '') ?>" placeholder="Ghi chú xử lý">
                                <button class="button button-primary" type="submit">Lưu</button>
                            </form>
                        </details>
                        <form method="post" onsubmit="return confirm('Xóa báo cáo này?')">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="tab" value="reports">
                            <input type="hidden" name="action" value="delete_report">
                            <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                            <button class="link-danger" type="submit">Xóa</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($tab === 'users'): ?>
<section class="admin-layout">
    <form class="form-panel admin-form" method="post">
        <h2>Thêm tài khoản</h2><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="users"><input type="hidden" name="action" value="save">
        <label>Tên đăng nhập<input name="ten_dang_nhap" autocomplete="off" pattern="[a-zA-Z0-9_.-]{3,30}" required></label>
        <label>Họ tên<input name="ho_ten" maxlength="60" required></label>
        <label>Vai trò<select name="quyen"><option>Nhân viên chăm sóc</option><option>Quản trị viên</option></select></label>
        <label>Mật khẩu (ít nhất 8 ký tự)<input type="password" name="mat_khau" minlength="8" autocomplete="new-password" required></label>
        <div class="form-actions form-full"><button class="button button-primary" type="submit">Thêm tài khoản</button></div>
    </form>
    <div class="table-wrap"><table><thead><tr><th>Mã / Tài khoản</th><th>Họ tên</th><th>Vai trò</th><th>Lượt chăm sóc cây phụ trách</th><th>Thao tác</th></tr></thead><tbody>
    <?php foreach ($users as $user): ?><tr>
        <td><strong><?= e($user['ma_nd']) ?></strong><small class="table-sub"><?= e($user['ten_dang_nhap']) ?></small></td>
        <td><?= e($user['ho_ten']) ?></td><td><?= e($user['quyen']) ?></td><td><?= (int) $user['so_luot_cham_soc'] ?></td>
        <td class="actions"><details><summary class="text-link">Sửa</summary><form class="admin-inline-form" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="users"><input type="hidden" name="action" value="save"><input type="hidden" name="ma_nd" value="<?= e($user['ma_nd']) ?>"><input name="ten_dang_nhap" value="<?= e($user['ten_dang_nhap']) ?>" pattern="[a-zA-Z0-9_.-]{3,30}" required><input name="ho_ten" value="<?= e($user['ho_ten']) ?>" maxlength="60" required><select name="quyen"><option <?= $user['quyen'] === 'Nhân viên chăm sóc' ? 'selected' : '' ?>>Nhân viên chăm sóc</option><option <?= $user['quyen'] === 'Quản trị viên' ? 'selected' : '' ?>>Quản trị viên</option></select><input type="password" name="mat_khau" minlength="8" placeholder="Để trống nếu không đổi mật khẩu"><button class="button button-primary" type="submit">Lưu</button></form></details>
        <form method="post" onsubmit="return confirm('Xóa tài khoản này?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="users"><input type="hidden" name="action" value="delete"><input type="hidden" name="ma_nd" value="<?= e($user['ma_nd']) ?>"><button class="link-danger" type="submit">Xóa</button></form></td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endif; ?>

<?php if ($tab === 'species'): ?>
<section class="admin-layout">
    <form class="form-panel admin-form" method="post"><h2>Thêm loại cây</h2><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="species"><input type="hidden" name="action" value="save"><label>Tên loại cây<input name="ten_loai_cay" maxlength="80" required></label><label>Tuổi trung bình (năm)<input type="number" name="tuoi_trung_binh" min="0" max="10000" value="0"></label><label class="form-full">Yêu cầu chăm sóc<textarea name="yeu_cau_cham_soc" maxlength="250" rows="3"></textarea></label><div class="form-actions form-full"><button class="button button-primary" type="submit">Thêm loại cây</button></div></form>
    <div class="table-wrap"><table><thead><tr><th>Mã / Tên loại</th><th>Tuổi TB</th><th>Yêu cầu chăm sóc</th><th>Thao tác</th></tr></thead><tbody><?php foreach ($species as $item): ?><tr><td><strong><?= e($item['ma_loai_cay']) ?></strong><small class="table-sub"><?= e($item['ten_loai_cay']) ?></small></td><td><?= (int) $item['tuoi_trung_binh'] ?> năm</td><td><?= e($item['yeu_cau_cham_soc'] ?: '—') ?></td><td class="actions"><details><summary class="text-link">Sửa</summary><form class="admin-inline-form" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="species"><input type="hidden" name="action" value="save"><input type="hidden" name="ma_loai_cay" value="<?= e($item['ma_loai_cay']) ?>"><input name="ten_loai_cay" value="<?= e($item['ten_loai_cay']) ?>" maxlength="80" required><input type="number" name="tuoi_trung_binh" min="0" max="10000" value="<?= (int) $item['tuoi_trung_binh'] ?>"><textarea name="yeu_cau_cham_soc" maxlength="250" rows="2"><?= e($item['yeu_cau_cham_soc']) ?></textarea><button class="button button-primary" type="submit">Lưu</button></form></details><form method="post" onsubmit="return confirm('Xóa loại cây này?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="species"><input type="hidden" name="action" value="delete"><input type="hidden" name="ma_loai_cay" value="<?= e($item['ma_loai_cay']) ?>"><button class="link-danger" type="submit">Xóa</button></form></td></tr><?php endforeach; ?></tbody></table></div>
</section>
<?php endif; ?>

<?php if ($tab === 'areas'): ?>
<section class="admin-layout">
    <form class="form-panel admin-form" method="post"><h2>Thêm khu vực</h2><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="areas"><input type="hidden" name="action" value="save"><label class="form-full">Tên khu vực<input name="ten_khu" maxlength="100" required></label><label class="form-full">Ghi chú<textarea name="ghi_chu" maxlength="200" rows="3"></textarea></label><div class="form-actions form-full"><button class="button button-primary" type="submit">Thêm khu vực</button></div></form>
    <div class="table-wrap"><table><thead><tr><th>Mã / Khu vực</th><th>Ghi chú</th><th>Thao tác</th></tr></thead><tbody><?php foreach ($areas as $area): ?><tr><td><strong><?= e($area['ma_khu']) ?></strong><small class="table-sub"><?= e($area['ten_khu']) ?></small></td><td><?= e($area['ghi_chu'] ?: '—') ?></td><td class="actions"><details><summary class="text-link">Sửa</summary><form class="admin-inline-form" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="areas"><input type="hidden" name="action" value="save"><input type="hidden" name="ma_khu" value="<?= e($area['ma_khu']) ?>"><input name="ten_khu" value="<?= e($area['ten_khu']) ?>" maxlength="100" required><textarea name="ghi_chu" maxlength="200" rows="2"><?= e($area['ghi_chu']) ?></textarea><button class="button button-primary" type="submit">Lưu</button></form></details><form method="post" onsubmit="return confirm('Xóa khu vực này?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tab" value="areas"><input type="hidden" name="action" value="delete"><input type="hidden" name="ma_khu" value="<?= e($area['ma_khu']) ?>"><button class="link-danger" type="submit">Xóa</button></form></td></tr><?php endforeach; ?></tbody></table></div>
</section>
<?php endif; ?>
<?php if ($tab === 'activity'): ?>
<section class="content-section">
    <div class="section-heading"><div><h2>Nhật ký hoạt động gần đây</h2><p class="muted">Tối đa 200 lần xem, thêm, sửa và xóa gần nhất.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Hoạt động</th><th>Đối tượng</th><th>Mã</th><th>Chi tiết</th></tr></thead><tbody>
    <?php if (!$activity): ?><tr><td colspan="6" class="empty">Chưa có hoạt động được ghi nhận.</td></tr><?php endif; ?>
    <?php foreach ($activity as $item): ?><tr><td><?= e($item['thoi_gian']) ?></td><td><?= e($item['ho_ten'] ?? $item['ma_nd']) ?></td><td><?= e($activityActions[$item['hanh_dong']] ?? $item['hanh_dong']) ?></td><td><?= e($activityEntities[$item['doi_tuong']] ?? $item['doi_tuong']) ?></td><td><?= e($item['ma_doi_tuong']) ?></td><td><?= e($item['chi_tiet'] ?: '—') ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
