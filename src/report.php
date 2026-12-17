<?php
require __DIR__ . '/config.php';

$pdo = db();
$error = '';
$success = '';
$trees = $pdo->query(
    'SELECT c.ma_cay, c.ma_khu, lc.ten_loai_cay, kv.ten_khu
     FROM cay_xanh c
     JOIN loai_cay lc ON lc.ma_loai_cay = c.ma_loai_cay
     JOIN khu_vuc kv ON kv.ma_khu = c.ma_khu
     ORDER BY c.ma_cay'
)->fetchAll();
$areas = $pdo->query('SELECT ma_khu, ten_khu FROM khu_vuc ORDER BY ten_khu')->fetchAll();

$issueTypes = [
    'Cây ngã đổ / nguy cơ đổ',
    'Gãy cành lớn',
    'Bị sâu bệnh / nấm mốc',
    'Héo úa / thiếu nước',
    'Rễ trồi / bật gốc',
    'Sự cố khác liên quan tới cây',
];

$form = [
    'ma_cay' => trim((string) ($_GET['ma_cay'] ?? '')),
    'ma_khu' => '',
    'loai_su_co' => $issueTypes[0],
    'muc_do' => 'Bình thường',
    'vi_tri_mo_ta' => '',
    'mo_ta' => '',
    'ten_nguoi_bao' => '',
    'so_dien_thoai' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $form = [
        'ma_cay' => trim((string) ($_POST['ma_cay'] ?? '')),
        'ma_khu' => trim((string) ($_POST['ma_khu'] ?? '')),
        'loai_su_co' => trim((string) ($_POST['loai_su_co'] ?? '')),
        'muc_do' => trim((string) ($_POST['muc_do'] ?? 'Bình thường')),
        'vi_tri_mo_ta' => trim((string) ($_POST['vi_tri_mo_ta'] ?? '')),
        'mo_ta' => trim((string) ($_POST['mo_ta'] ?? '')),
        'ten_nguoi_bao' => trim((string) ($_POST['ten_nguoi_bao'] ?? '')),
        'so_dien_thoai' => trim((string) ($_POST['so_dien_thoai'] ?? '')),
    ];

    $treeMap = [];
    foreach ($trees as $t) {
        $treeMap[$t['ma_cay']] = $t;
    }
    $areaIds = array_column($areas, 'ma_khu');

    if ($form['ma_cay'] !== '' && !isset($treeMap[$form['ma_cay']])) {
        $error = 'Mã cây đã chọn không tồn tại trong hệ thống.';
    } elseif ($form['ma_khu'] !== '' && !in_array($form['ma_khu'], $areaIds, true)) {
        $error = 'Khu vực đã chọn không hợp lệ.';
    } elseif (!in_array($form['loai_su_co'], $issueTypes, true)) {
        $error = 'Vui lòng chọn loại sự cố hợp lệ.';
    } elseif (!in_array($form['muc_do'], ['Khẩn cấp', 'Bình thường'], true)) {
        $error = 'Mức độ không hợp lệ.';
    } elseif ($form['mo_ta'] === '' || mb_strlen($form['mo_ta']) > 1000) {
        $error = 'Vui lòng nhập mô tả sự cố (tối đa 1000 ký tự).';
    } elseif (mb_strlen($form['vi_tri_mo_ta']) > 200) {
        $error = 'Mô tả vị trí cụ thể tối đa 200 ký tự.';
    } elseif (mb_strlen($form['ten_nguoi_bao']) > 80) {
        $error = 'Họ tên người báo tối đa 80 ký tự.';
    } elseif (mb_strlen($form['so_dien_thoai']) > 20) {
        $error = 'Số điện thoại tối đa 20 ký tự.';
    } else {
        $areaValue = $form['ma_khu'] !== '' ? $form['ma_khu'] : ($form['ma_cay'] !== '' ? $treeMap[$form['ma_cay']]['ma_khu'] : null);
        $insert = $pdo->prepare(
            'INSERT INTO bao_cao_su_co (ma_cay, ma_khu, loai_su_co, muc_do, mo_ta, vi_tri_mo_ta, ten_nguoi_bao, so_dien_thoai, trang_thai)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $form['ma_cay'] !== '' ? $form['ma_cay'] : null,
            $areaValue,
            $form['loai_su_co'],
            $form['muc_do'],
            $form['mo_ta'],
            $form['vi_tri_mo_ta'] !== '' ? $form['vi_tri_mo_ta'] : null,
            $form['ten_nguoi_bao'] !== '' ? $form['ten_nguoi_bao'] : null,
            $form['so_dien_thoai'] !== '' ? $form['so_dien_thoai'] : null,
            'Chờ xử lý',
        ]);
        $reportId = (int) $pdo->lastInsertId();
        $success = 'Đã gửi báo cáo sự cố #' . $reportId . ' thành công. Đội ngũ phụ trách cây xanh Đại học Trà Vinh sẽ kiểm tra và xử lý sớm nhất.';
        $form = [
            'ma_cay' => '',
            'ma_khu' => '',
            'loai_su_co' => $issueTypes[0],
            'muc_do' => 'Bình thường',
            'vi_tri_mo_ta' => '',
            'mo_ta' => '',
            'ten_nguoi_bao' => '',
            'so_dien_thoai' => '',
        ];
    }
}

$pageTitle = 'Báo cáo sự cố cây xanh';
$tvuLogoUrl = tvu_asset('tvu-logo');
$isLoggedIn = !empty($_SESSION['user']);
require __DIR__ . '/header.php';
?>
<?php if (!$isLoggedIn): ?>
<header class="public-topbar">
    <a class="public-brand" href="login.php">
        <img src="<?= e($tvuLogoUrl) ?>" width="46" height="46" alt="Logo Đại học Trà Vinh">
        <span>
            <strong>ĐẠI HỌC TRÀ VINH</strong>
            <small>BÁO CÁO NHANH SỰ CỐ CÂY XANH</small>
        </span>
    </a>
    <div class="public-topbar-actions">
        <a class="button button-danger-call" href="tel:<?= e(TVU_HOTLINE_TEL) ?>">☎ Gọi khẩn cấp: <?= e(TVU_HOTLINE_DISPLAY) ?></a>
        <a class="button button-light" href="login.php">← Đăng nhập hệ thống</a>
    </div>
</header>
<div class="public-container">
<?php else: ?>
<section class="page-heading">
    <div>
        <div class="eyebrow">PHẢN ÁNH NHANH</div>
        <h1>Báo cáo sự cố cây xanh</h1>
        <p class="muted">Ghi nhận cây ngã đổ, sâu bệnh, gãy cành hoặc các vấn đề khẩn cấp trong khuôn viên.</p>
    </div>
    <a class="button button-danger-call" href="tel:<?= e(TVU_HOTLINE_TEL) ?>">☎ Hotline: <?= e(TVU_HOTLINE_DISPLAY) ?></a>
</section>
<?php endif; ?>

<section class="report-layout">
    <form class="form-panel report-form" method="post">
        <div class="form-full">
            <div class="eyebrow">TIẾP NHẬN SỰ CỐ CÂY XANH</div>
            <h2>Gửi thông tin sự cố</h2>
            <p class="muted">Sinh viên, giảng viên và người dân trong khuôn viên có thể gửi báo cáo trực tiếp tại đây.</p>
        </div>

        <?php if ($error): ?><div class="alert alert-error form-full"><?= e($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success form-full"><?= e($success) ?></div><?php endif; ?>

        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label>Loại sự cố <small>(bắt buộc)</small>
            <select name="loai_su_co" required>
                <?php foreach ($issueTypes as $type): ?>
                <option value="<?= e($type) ?>" <?= $form['loai_su_co'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Mức độ ưu tiên
            <select name="muc_do" required>
                <option value="Bình thường" <?= $form['muc_do'] === 'Bình thường' ? 'selected' : '' ?>>Bình thường</option>
                <option value="Khẩn cấp" <?= $form['muc_do'] === 'Khẩn cấp' ? 'selected' : '' ?>>Khẩn cấp (cây đổ, gãy cành nguy hiểm)</option>
            </select>
        </label>

        <label>Mã cây <small>(nếu biết trên nhãn cây)</small>
            <select name="ma_cay">
                <option value="">Không rõ mã cây</option>
                <?php foreach ($trees as $t): ?>
                <option value="<?= e($t['ma_cay']) ?>" <?= $form['ma_cay'] === $t['ma_cay'] ? 'selected' : '' ?>><?= e($t['ma_cay'] . ' — ' . $t['ten_loai_cay'] . ' (' . $t['ten_khu'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Khu vực
            <select name="ma_khu">
                <option value="">Chọn khu vực (hoặc tự lấy theo mã cây)</option>
                <?php foreach ($areas as $a): ?>
                <option value="<?= e($a['ma_khu']) ?>" <?= $form['ma_khu'] === $a['ma_khu'] ? 'selected' : '' ?>><?= e($a['ten_khu']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="form-full">Vị trí cụ thể
            <input name="vi_tri_mo_ta" value="<?= e($form['vi_tri_mo_ta']) ?>" maxlength="200" placeholder="Ví dụ: Gần cổng chính, lối đi cạnh giảng đường D5...">
        </label>

        <label class="form-full">Mô tả chi tiết tình trạng <small>(bắt buộc)</small>
            <textarea name="mo_ta" rows="4" maxlength="1000" placeholder="Mô tả tình trạng cây (ngã đổ, nghiêng, sâu ăn lá, mục thân, gãy nhánh...)" required><?= e($form['mo_ta']) ?></textarea>
        </label>

        <label>Họ tên người báo <small>(không bắt buộc)</small>
            <input name="ten_nguoi_bao" value="<?= e($form['ten_nguoi_bao']) ?>" maxlength="80" placeholder="Nhập họ tên nếu muốn">
        </label>

        <label>Số điện thoại liên hệ <small>(không bắt buộc)</small>
            <input name="so_dien_thoai" value="<?= e($form['so_dien_thoai']) ?>" maxlength="20" placeholder="Ví dụ: 09xx xxx xxx">
        </label>

        <div class="form-actions form-full">
            <button class="button button-primary" type="submit">Gửi báo cáo sự cố</button>
            <a class="button button-light" href="<?= $isLoggedIn ? 'index.php' : 'login.php' ?>">Quay lại</a>
        </div>
    </form>

    <aside class="hotline-panel">
        <div class="eyebrow">ĐƯỜNG DÂY NÓNG HỖ TRỢ</div>
        <h2>Gọi ngay khi có sự cố khẩn cấp</h2>
        <p class="muted">Nếu phát hiện cây ngã đổ chắn lối đi, gãy cành lớn hoặc có nguy cơ gây tai nạn, vui lòng gọi trực tiếp số hotline bên dưới để đội ngũ trực khuôn viên xử lý ngay.</p>
        <a class="hotline-big-card" href="tel:<?= e(TVU_HOTLINE_TEL) ?>">
            <span class="hotline-big-icon" aria-hidden="true">☎</span>
            <span>
                <small>HOTLINE ĐẠI HỌC TRÀ VINH</small>
                <strong><?= e(TVU_HOTLINE_DISPLAY) ?></strong>
            </span>
        </a>
        <ul class="hotline-tips">
            <li>Gửi báo cáo nhanh chóng chỉ với vài thông tin cơ bản.</li>
            <li>Thông tin được chuyển thẳng về bộ phận quản trị cây xanh.</li>
            <li>Hỗ trợ tiếp nhận mọi vấn đề: ngã đổ, sâu bệnh, khô héo, bật rễ.</li>
        </ul>
    </aside>
</section>

<?php if (!$isLoggedIn): ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
