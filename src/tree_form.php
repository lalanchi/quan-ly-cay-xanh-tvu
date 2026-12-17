<?php
require __DIR__ . '/config.php';
require_login();

$pdo = db();
$isAdmin = $_SESSION['user']['quyen'] === 'Quản trị viên';
$userId = (string) $_SESSION['user']['ma_nd'];
$id = trim((string) ($_GET['ma_cay'] ?? $_POST['ma_cay'] ?? ''));
$editing = $id !== '';
if (!$isAdmin && !$editing) {
    http_response_code(403);
    exit('Nhân viên chỉ được cập nhật cây được giao. <a href="trees.php">Về danh sách cây</a>');
}
$tree = ['ma_cay' => '', 'ma_loai_cay' => '', 'ma_khu' => '', 'ngay_trong' => '', 'toa_do_gps' => '', 'tinh_trang' => 'Tốt', 'ma_nd_phu_trach' => '', 'ghi_chu' => ''];
if ($editing) {
    $treeSql = 'SELECT * FROM cay_xanh WHERE ma_cay = ?';
    $treeParams = [$id];
    if (!$isAdmin) {
        $treeSql .= ' AND ma_nd_phu_trach = ?';
        $treeParams[] = $userId;
    }
    $statement = $pdo->prepare($treeSql);
    $statement->execute($treeParams);
    $tree = $statement->fetch() ?: null;
    if (!$tree) {
        http_response_code(404);
        exit('Không tìm thấy cây.');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    log_activity('xem', 'tree', $editing ? $id : 'new', $editing ? 'Mở biểu mẫu sửa cây' : 'Mở biểu mẫu thêm cây');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $tree = [
        'ma_cay' => $editing ? $id : '',
        'ma_loai_cay' => trim((string) ($_POST['ma_loai_cay'] ?? '')),
        'ma_khu' => trim((string) ($_POST['ma_khu'] ?? '')),
        'ngay_trong' => trim((string) ($_POST['ngay_trong'] ?? '')),
        'toa_do_gps' => trim((string) ($_POST['toa_do_gps'] ?? '')),
        'tinh_trang' => trim((string) ($_POST['tinh_trang'] ?? '')),
        'ma_nd_phu_trach' => $isAdmin
            ? trim((string) ($_POST['ma_nd_phu_trach'] ?? ''))
            : (string) ($tree['ma_nd_phu_trach'] ?? ''),
        'ghi_chu' => trim((string) ($_POST['ghi_chu'] ?? '')),
    ];
    if (!in_array($tree['tinh_trang'], ['Tốt', 'Cần chăm sóc', 'Bị sâu bệnh'], true)) {
        $error = 'Tình trạng cây không hợp lệ.';
    } elseif ($tree['toa_do_gps'] !== '' && !parse_gps_coordinates($tree['toa_do_gps'])) {
        $error = 'Tọa độ GPS cần có định dạng vĩ độ, kinh độ hợp lệ (ví dụ: 9.9234516,106.3465193).';
    }

    if ($error === '') {
        try {
            $pdo->beginTransaction();
            if ($editing) {
                if (!$isAdmin) {
                    $ownership = $pdo->prepare('SELECT ma_nd_phu_trach FROM cay_xanh WHERE ma_cay = ? FOR UPDATE');
                    $ownership->execute([$id]);
                    if ($ownership->fetchColumn() !== $userId) {
                        $pdo->rollBack();
                        http_response_code(404);
                        exit('Không tìm thấy cây được giao cho bạn.');
                    }
                }
                if ($isAdmin) {
                    $statement = $pdo->prepare('UPDATE cay_xanh SET ma_loai_cay=?, ma_khu=?, ngay_trong=?, toa_do_gps=?, tinh_trang=?, ma_nd_phu_trach=?, ghi_chu=? WHERE ma_cay=?');
                    $statement->execute([$tree['ma_loai_cay'], $tree['ma_khu'], $tree['ngay_trong'] ?: null, $tree['toa_do_gps'] ?: null, $tree['tinh_trang'], $tree['ma_nd_phu_trach'] ?: null, $tree['ghi_chu'] ?: null, $id]);
                } else {
                    $statement = $pdo->prepare('UPDATE cay_xanh SET ma_loai_cay=?, ma_khu=?, ngay_trong=?, toa_do_gps=?, tinh_trang=?, ghi_chu=? WHERE ma_cay=? AND ma_nd_phu_trach=?');
                    $statement->execute([$tree['ma_loai_cay'], $tree['ma_khu'], $tree['ngay_trong'] ?: null, $tree['toa_do_gps'] ?: null, $tree['tinh_trang'], $tree['ghi_chu'] ?: null, $id, $userId]);
                }
                log_activity('sửa', 'tree', $id, 'Cập nhật hồ sơ cây; vị trí: ' . ($tree['toa_do_gps'] ?: 'chưa có'));
            } else {
                $next = (int) $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(ma_cay, 2) AS UNSIGNED)), 0) + 1 FROM cay_xanh WHERE ma_cay LIKE 'C%'")->fetchColumn();
                if ($next > 99999) {
                    throw new RuntimeException('Đã đạt giới hạn mã cây.');
                }
                $newId = 'C' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
                $statement = $pdo->prepare('INSERT INTO cay_xanh (ma_cay, ma_loai_cay, ma_khu, ngay_trong, toa_do_gps, tinh_trang, ma_nd_phu_trach, ghi_chu) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $statement->execute([$newId, $tree['ma_loai_cay'], $tree['ma_khu'], $tree['ngay_trong'] ?: null, $tree['toa_do_gps'] ?: null, $tree['tinh_trang'], $tree['ma_nd_phu_trach'] ?: null, $tree['ghi_chu'] ?: null]);
                log_activity('thêm', 'tree', $newId, 'Tạo hồ sơ cây; vị trí: ' . ($tree['toa_do_gps'] ?: 'chưa có'));
            }
            $pdo->commit();
            redirect('trees.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Không thể lưu cây. Hãy kiểm tra loại cây, khu vực và dữ liệu nhập.';
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception->getMessage();
        }
    }
}

$species = $pdo->query('SELECT ma_loai_cay, ten_loai_cay FROM loai_cay ORDER BY ten_loai_cay')->fetchAll();
$areas = $pdo->query('SELECT ma_khu, ten_khu FROM khu_vuc ORDER BY ten_khu')->fetchAll();
$staff = $isAdmin ? $pdo->query('SELECT ma_nd, ho_ten FROM nguoi_dung ORDER BY ho_ten')->fetchAll() : [];
$pageTitle = $editing ? 'Cập nhật cây' : 'Thêm cây';
require __DIR__ . '/header.php';
?>
<section class="page-heading"><div><div class="eyebrow">QUẢN LÝ HỒ SƠ</div><h1><?= $editing ? 'Cập nhật thông tin cây' : 'Thêm cây mới' ?></h1><p class="muted"><?= $isAdmin ? 'Mã cây sẽ được hệ thống tạo tự động.' : 'Bạn chỉ có thể cập nhật cây được giao cho mình.' ?></p></div><a class="button button-light" href="trees.php">← Danh sách</a></section>
<form class="form-panel" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><?php if ($editing): ?><input type="hidden" name="ma_cay" value="<?= e($id) ?>"><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error form-full"><?= e($error) ?></div><?php endif; ?>
    <label>Loại cây<select name="ma_loai_cay" required><option value="">Chọn loại cây</option><?php foreach ($species as $item): ?><option value="<?= e($item['ma_loai_cay']) ?>" <?= $tree['ma_loai_cay'] === $item['ma_loai_cay'] ? 'selected' : '' ?>><?= e($item['ten_loai_cay']) ?></option><?php endforeach; ?></select></label>
    <label>Khu vực<select name="ma_khu" required><option value="">Chọn khu vực</option><?php foreach ($areas as $item): ?><option value="<?= e($item['ma_khu']) ?>" <?= $tree['ma_khu'] === $item['ma_khu'] ? 'selected' : '' ?>><?= e($item['ten_khu']) ?></option><?php endforeach; ?></select></label>
    <label>Ngày trồng <small id="tree-age-preview">(Tuổi: <?= e(format_tree_age($tree['ngay_trong'])) ?>)</small><input id="ngay-trong-input" type="date" name="ngay_trong" value="<?= e($tree['ngay_trong']) ?>"></label>
    <label>Tình trạng<select name="tinh_trang" required><?php foreach (['Tốt', 'Cần chăm sóc', 'Bị sâu bệnh'] as $status): ?><option <?= $tree['tinh_trang'] === $status ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?></select></label>
    <div class="form-full gps-field">
        <label for="toa-do-gps">Tọa độ GPS <small>(vĩ độ, kinh độ)</small></label>
        <div class="gps-controls"><input id="toa-do-gps" name="toa_do_gps" value="<?= e($tree['toa_do_gps']) ?>" placeholder="Nhập vĩ độ,kinh độ" inputmode="decimal" autocomplete="off"><button class="button button-light" id="capture-location" type="button">Lấy vị trí hiện tại</button></div>
        <small class="gps-help" id="location-status" aria-live="polite">Chọn điểm trực tiếp trên bản đồ OpenStreetMap bên dưới hoặc kéo ghim để cập nhật tọa độ.</small>
        <div id="tree-location-map" class="tree-location-map" aria-label="Bản đồ chọn vị trí cây"></div>
    </div>
    <?php if ($isAdmin): ?><label>Người phụ trách<select name="ma_nd_phu_trach"><option value="">Chưa phân công</option><?php foreach ($staff as $person): ?><option value="<?= e($person['ma_nd']) ?>" <?= $tree['ma_nd_phu_trach'] === $person['ma_nd'] ? 'selected' : '' ?>><?= e($person['ho_ten']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <label class="form-full">Ghi chú<textarea name="ghi_chu" rows="3" maxlength="200"><?= e($tree['ghi_chu']) ?></textarea></label>
    <div class="form-actions form-full"><button class="button button-primary" type="submit">Lưu thông tin</button><a class="button button-light" href="trees.php">Hủy</a></div>
</form>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
const locationButton = document.getElementById('capture-location');
const locationInput = document.getElementById('toa-do-gps');
const locationStatus = document.getElementById('location-status');
const plantedInput = document.getElementById('ngay-trong-input');
const agePreview = document.getElementById('tree-age-preview');

function updateAgePreview() {
    if (!plantedInput || !agePreview) return;
    if (!plantedInput.value) {
        agePreview.textContent = '(Tuổi: —)';
        return;
    }
    const planted = new Date(plantedInput.value + 'T00:00:00');
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    if (Number.isNaN(planted.getTime())) {
        agePreview.textContent = '(Tuổi: —)';
        return;
    }
    if (planted > today) {
        agePreview.textContent = '(Tuổi: Chưa đến ngày trồng)';
        return;
    }
    let years = today.getFullYear() - planted.getFullYear();
    let months = today.getMonth() - planted.getMonth();
    let days = today.getDate() - planted.getDate();
    if (days < 0) {
        months -= 1;
        days += new Date(today.getFullYear(), today.getMonth(), 0).getDate();
    }
    if (months < 0) {
        years -= 1;
        months += 12;
    }
    let label = 'Hôm nay';
    if (years > 0) label = `${years} năm` + (months > 0 ? ` ${months} tháng` : '');
    else if (months > 0) label = `${months} tháng` + (days > 0 ? ` ${days} ngày` : '');
    else if (days > 0) label = `${days} ngày`;
    agePreview.textContent = `(Tuổi: ${label})`;
}
if (plantedInput) {
    plantedInput.addEventListener('change', updateAgePreview);
}

function parseTreeCoordinates(value) {
    const match = value.trim().match(/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/);
    if (!match) return null;
    const lat = Number(match[1]);
    const lng = Number(match[2]);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) return null;
    return { lat, lng };
}

const initialPosition = parseTreeCoordinates(locationInput.value);
const defaultCenter = [9.9234516, 106.3465193];
const treeLocationMap = L.map('tree-location-map').setView(
    initialPosition ? [initialPosition.lat, initialPosition.lng] : defaultCenter,
    initialPosition ? 18 : 16
);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 20,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
}).addTo(treeLocationMap);
window.addTvUCampusGreenZones(treeLocationMap, { fillOpacity: 0.12 });

const treeMarkerIcon = L.icon({
    iconUrl: 'tree-marker.svg',
    iconSize: [28, 32],
    iconAnchor: [14, 27],
    popupAnchor: [0, -25]
});
let treeLocationMarker;

function setTreeLocation(position, message) {
    const coordinates = [Number(position.lat), Number(position.lng)];
    if (!treeLocationMarker) {
        treeLocationMarker = L.marker(coordinates, { icon: treeMarkerIcon, draggable: true, title: 'Vị trí cây' }).addTo(treeLocationMap);
        treeLocationMarker.on('dragend', () => {
            const draggedPosition = treeLocationMarker.getLatLng();
            setTreeLocation(draggedPosition, 'Đã di chuyển ghim. Hãy xác nhận đúng vị trí cây trước khi lưu.');
        });
    } else {
        treeLocationMarker.setLatLng(coordinates);
    }
    treeLocationMap.setView(coordinates, Math.max(treeLocationMap.getZoom(), 18));
    locationInput.value = `${coordinates[0].toFixed(7)},${coordinates[1].toFixed(7)}`;
    locationStatus.textContent = message;
}

treeLocationMap.on('click', (event) => {
    setTreeLocation(event.latlng, 'Đã chọn vị trí trên bản đồ. Hãy xác nhận ghim đúng vị trí cây trước khi lưu.');
});

if (initialPosition) {
    treeLocationMarker = L.marker([initialPosition.lat, initialPosition.lng], {
        icon: treeMarkerIcon,
        draggable: true,
        title: 'Vị trí cây'
    }).addTo(treeLocationMap);
    treeLocationMarker.on('dragend', () => {
        const draggedPosition = treeLocationMarker.getLatLng();
        setTreeLocation(draggedPosition, 'Đã di chuyển ghim. Hãy xác nhận đúng vị trí cây trước khi lưu.');
    });
    locationStatus.textContent = 'Đang hiển thị tọa độ đã lưu. Hãy xác minh vị trí tại thực địa.';
}

locationInput.addEventListener('change', () => {
    const coordinates = parseTreeCoordinates(locationInput.value);
    if (coordinates) setTreeLocation(coordinates, 'Đã cập nhật ghim theo tọa độ nhập.');
});

locationButton.addEventListener('click', () => {
    if (!navigator.geolocation) {
        locationStatus.textContent = 'Trình duyệt này không hỗ trợ lấy vị trí. Bạn có thể nhập tọa độ đo được.';
        return;
    }

    locationButton.disabled = true;
    locationStatus.textContent = 'Đang lấy vị trí thiết bị…';
    navigator.geolocation.getCurrentPosition(
        (position) => {
            const { latitude, longitude, accuracy } = position.coords;
            const coordinates = { lat: latitude, lng: longitude };
            setTreeLocation(coordinates, `Độ chính xác thiết bị ước tính ±${Math.round(accuracy)} m. Hãy kiểm tra ghim tại thực địa trước khi lưu.`);
            locationButton.disabled = false;
        },
        (error) => {
            const messages = {
                1: 'Bạn chưa cấp quyền vị trí. Hãy cho phép truy cập vị trí trong trình duyệt rồi thử lại.',
                2: 'Thiết bị chưa xác định được vị trí. Hãy bật GPS hoặc thử ở nơi thoáng hơn.',
                3: 'Lấy vị trí quá thời gian chờ. Hãy thử lại.'
            };
            locationStatus.textContent = messages[error.code] || 'Không thể lấy vị trí thiết bị. Hãy thử lại hoặc nhập tọa độ đo được.';
            locationButton.disabled = false;
        },
        { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 }
    );
});
</script>
<?php require __DIR__ . '/footer.php'; ?>