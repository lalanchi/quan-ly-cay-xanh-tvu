<?php
require __DIR__ . '/config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    log_activity('xem', 'tree', 'map', 'Xem bản đồ OpenStreetMap khuôn viên');
}

$pdo = db();
$species = $pdo->query('SELECT ma_loai_cay, ten_loai_cay FROM loai_cay ORDER BY ten_loai_cay')->fetchAll();
$areas = $pdo->query('SELECT ma_khu, ten_khu FROM khu_vuc ORDER BY ten_khu')->fetchAll();
$isAdmin = ($_SESSION['user']['quyen'] ?? null) === 'Quản trị viên';
$focusTreeId = trim((string) ($_GET['ma_cay'] ?? ''));

$pageTitle = 'Bản đồ khuôn viên';
$tvuLogoUrl = tvu_asset('tvu-logo');
require __DIR__ . '/header.php';
?>
<section class="page-heading">
    <div>
        <div class="eyebrow">BẢN ĐỒ OPENSTREETMAP</div>
        <h1>Bản đồ cây xanh Đại học Trà Vinh</h1>
        <p class="muted">Ranh giới mảng xanh lấy từ OpenStreetMap; không vẽ các vùng thay thế khi OSM không có dữ liệu.</p>
    </div>
    <div class="map-legend-pill">
        <img src="<?= e($tvuLogoUrl) ?>" width="28" height="28" alt="">
        <span id="map-source-label">Đang tải dữ liệu OSM…</span>
    </div>
</section>

<section class="map-summary-grid" aria-label="Thống kê bản đồ cây xanh">
    <article><span>Tổng mảng xanh</span><strong id="map-total-zones">—</strong></article>
    <article><span>Tổng vị trí cây</span><strong id="map-total-trees">—</strong></article>
    <article><span>Cây thực tế từ OSM</span><strong id="map-real-trees">—</strong></article>
    <article><span>Vị trí mô phỏng</span><strong id="map-estimated-trees">—</strong></article>
</section>

<div class="map-toolbar">
    <div class="map-toolbar-copy">
        <strong id="map-status" aria-live="polite">Đang tải các mảng xanh và vị trí cây…</strong>
        <small>Chỉ các điểm nằm trong ranh giới mảng xanh mới được hiển thị.</small>
    </div>
    <div class="map-toolbar-actions">
        <label for="map-spacing">Khoảng cách mô phỏng
            <input id="map-spacing" type="range" min="8" max="40" step="1" value="12">
            <span id="map-spacing-value">12 m</span>
        </label>
        <?php if ($isAdmin): ?>
            <button id="map-add-tree" class="button button-primary" type="button">Thêm cây trong mảng</button>
        <?php endif; ?>
    </div>
</div>

<section class="map-layout">
    <div id="campus-osm-map" class="map-canvas" aria-label="Bản đồ OpenStreetMap cây xanh Đại học Trà Vinh"></div>
    <aside class="map-sidebar">
        <h2>Thông tin bản đồ</h2>
        <div class="map-source-note">
            <strong>Phân loại vị trí</strong>
            <span><i class="map-key map-key-real"></i>Cây thực tế từ OSM</span>
            <span><i class="map-key map-key-estimated"></i>Vị trí mô phỏng</span>
            <span><i class="map-key map-key-zone"></i>Ranh giới mảng xanh</span>
        </div>

        <?php if ($isAdmin): ?>
        <form id="map-create-panel" class="map-create-panel" hidden>
            <h3>Thêm cây mới</h3>
            <p><strong data-create-zone></strong><small data-create-coordinates></small></p>
            <label>Tên cây (không bắt buộc)<input data-create-name maxlength="80" placeholder="Ví dụ: Cây phượng A1"></label>
            <label>Loại cây<select data-create-species required>
                <option value="">Chọn loại cây</option>
                <?php foreach ($species as $item): ?>
                    <option value="<?= e($item['ma_loai_cay']) ?>"><?= e($item['ten_loai_cay']) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Khu vực<select data-create-area required>
                <option value="">Chọn khu vực</option>
                <?php foreach ($areas as $item): ?>
                    <option value="<?= e($item['ma_khu']) ?>"><?= e($item['ten_khu']) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Tình trạng<select data-create-status>
                <option>Tốt</option>
                <option>Cần chăm sóc</option>
                <option>Bị sâu bệnh</option>
            </select></label>
            <div class="map-create-actions">
                <button class="button button-primary" type="submit">Lưu cây</button>
                <button class="button button-light" type="button" data-create-cancel>Hủy</button>
            </div>
        </form>
        <?php endif; ?>

        <p class="map-tree-count"><strong id="map-visible-count">0</strong> vị trí đang hiển thị</p>
        <p class="muted">Khi thu nhỏ bản đồ, mật độ icon tự động giảm để tránh chồng lấn. Phóng to để xem chi tiết.</p>
    </aside>
</section>

<section class="map-statistics-panel">
    <div class="map-statistics-heading">
        <div>
            <div class="eyebrow">THỐNG KÊ THEO MẢNG</div>
            <h2>Danh sách mảng cây xanh</h2>
        </div>
        <span>Diện tích được tính từ hình học OSM khi có dữ liệu</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mảng cây xanh</th>
                    <th>Tổng cây</th>
                    <th>Cây OSM</th>
                    <th>Mô phỏng</th>
                    <th>Diện tích</th>
                </tr>
            </thead>
            <tbody id="zone-statistics-body">
                <tr><td colspan="5" class="empty">Đang tải dữ liệu…</td></tr>
            </tbody>
        </table>
    </div>
</section>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
const campusMap = L.map('campus-osm-map', {
    zoomControl: true,
    preferCanvas: true
}).setView([9.9234516, 106.3465193], 17);

const osmStandard = L.tileLayer('https://tile.openstreetmap.de/{z}/{x}/{y}.png', {
    maxNativeZoom: 19,
    maxZoom: 20,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
});
const osmHumanitarian = L.tileLayer('https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png', {
    subdomains: ['a', 'b', 'c'],
    maxNativeZoom: 19,
    maxZoom: 20,
    attribution: '&copy; OpenStreetMap contributors, tiles style by <a href="https://www.hotosm.org/">Humanitarian OpenStreetMap Team</a>'
});

let switchedToFallbackTiles = false;
let standardTileErrors = 0;
osmStandard.on('tileerror', () => {
    standardTileErrors += 1;
    if (!switchedToFallbackTiles && standardTileErrors >= 4) {
        switchedToFallbackTiles = true;
        campusMap.removeLayer(osmStandard);
        osmHumanitarian.addTo(campusMap);
    }
});
osmHumanitarian.on('tileerror', () => {
    const mapStatus = document.getElementById('map-status');
    mapStatus.textContent = 'Không tải được nền bản đồ OSM. Hãy kiểm tra kết nối Internet hoặc chọn lớp nền khác.';
    mapStatus.classList.add('map-status-error');
});
osmStandard.addTo(campusMap);
L.control.layers({
    OpenStreetMap: osmStandard,
    'OpenStreetMap · nền dễ đọc': osmHumanitarian
}, null, { position: 'topright' }).addTo(campusMap);

window.TVU_MAP_CONFIG = {
    map: campusMap,
    isAdmin: <?= $isAdmin ? 'true' : 'false' ?>,
    focusTreeId: <?= json_encode($focusTreeId, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?>,
    species: <?= json_encode(array_map(static fn(array $item): array => [
        'id' => $item['ma_loai_cay'],
        'name' => $item['ten_loai_cay'],
    ], $species), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?>,
    areas: <?= json_encode(array_map(static fn(array $item): array => [
        'id' => $item['ma_khu'],
        'name' => $item['ten_khu'],
    ], $areas), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?>,
    addButton: document.getElementById('map-add-tree'),
    mapStatus: document.getElementById('map-status'),
    sourceLabel: document.getElementById('map-source-label')
};
</script>
<script src="campus-map.js"></script>
<?php require __DIR__ . '/footer.php'; ?>
