<?php
declare(strict_types=1);

require __DIR__ . '/config.php';
require_admin();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_error(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_error(405, 'Phương thức không được hỗ trợ.');
}

$raw = (string) file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    api_error(400, 'Dữ liệu JSON không hợp lệ.');
}
$token = (string) ($payload['csrf'] ?? '');
if (!hash_equals(csrf_token(), $token)) {
    api_error(419, 'Phiên làm việc không hợp lệ. Hãy tải lại trang.');
}

$action = (string) ($payload['action'] ?? '');
if (!in_array($action, ['create', 'update', 'move', 'delete'], true)) {
    api_error(400, 'Thao tác không hợp lệ.');
}

$pdo = db();
$treeId = trim((string) ($payload['id'] ?? ''));
$lat = (float) ($payload['lat'] ?? 0);
$lng = (float) ($payload['lng'] ?? 0);
$zoneId = trim((string) ($payload['zoneId'] ?? ''));

if ($action !== 'create' && $treeId === '') {
    api_error(400, 'Thiếu mã cây.');
}
if (in_array($action, ['create', 'move', 'update'], true) && ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) {
    api_error(400, 'Tọa độ không hợp lệ.');
}

function api_require_zone(PDO $pdo, string $zoneId, float $lat, float $lng): void
{
    if ($zoneId === '') {
        throw new InvalidArgumentException('Cần chọn mảng cây xanh.');
    }
    $statement = $pdo->prepare('SELECT ring_json FROM mang_cay_xanh WHERE ma_mang=?');
    $statement->execute([$zoneId]);
    $storedGeometry = json_decode((string) $statement->fetchColumn(), true);
    if (!is_array($storedGeometry) || $storedGeometry === []) {
        throw new InvalidArgumentException('Không tìm thấy ranh giới mảng cây xanh.');
    }

    if (isset($storedGeometry['rings'])) {
        $outerRings = $storedGeometry['rings'];
        $holes = $storedGeometry['holes'] ?? [];
    } elseif (is_array($storedGeometry[0][0] ?? null)) {
        $outerRings = $storedGeometry;
        $holes = [];
    } else {
        $outerRings = [$storedGeometry];
        $holes = [];
    }

    foreach ($outerRings as $ring) {
        if (!is_array($ring) || count($ring) < 3) {
            continue;
        }
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $yi = (float) $ring[$i][0];
            $xi = (float) $ring[$i][1];
            $yj = (float) $ring[$j][0];
            $xj = (float) $ring[$j][1];
            $intersects = (($yi > $lat) !== ($yj > $lat))
                && ($lng < (($xj - $xi) * ($lat - $yi)) / ($yj - $yi) + $xi);
            if ($intersects) {
                $inside = !$inside;
            }
        }
        $insideHole = false;
        foreach ($holes as $hole) {
            if (!is_array($hole) || count($hole) < 3) {
                continue;
            }
            $holeInside = false;
            $holeCount = count($hole);
            for ($i = 0, $j = $holeCount - 1; $i < $holeCount; $j = $i++) {
                $yi = (float) $hole[$i][0];
                $xi = (float) $hole[$i][1];
                $yj = (float) $hole[$j][0];
                $xj = (float) $hole[$j][1];
                $intersects = (($yi > $lat) !== ($yj > $lat))
                    && ($lng < (($xj - $xi) * ($lat - $yi)) / ($yj - $yi) + $xi);
                if ($intersects) {
                    $holeInside = !$holeInside;
                }
            }
            if ($holeInside) {
                $insideHole = true;
                break;
            }
        }
        if ($inside && !$insideHole) {
            return;
        }
    }
    throw new InvalidArgumentException('Vị trí cây phải nằm hoàn toàn trong mảng cây xanh.');
}

try {
    $pdo->beginTransaction();

    if ($action === 'delete') {
        $statement = $pdo->prepare('SELECT 1 FROM cay_xanh WHERE ma_cay=? FOR UPDATE');
        $statement->execute([$treeId]);
        if (!$statement->fetchColumn()) {
            throw new InvalidArgumentException('Không tìm thấy cây cần xóa.');
        }
        $pdo->prepare('DELETE FROM lich_su_cham_soc WHERE ma_cay=?')->execute([$treeId]);
        $pdo->prepare('DELETE FROM cay_xanh WHERE ma_cay=?')->execute([$treeId]);
        log_activity('xóa', 'tree', $treeId, 'Xóa cây trực tiếp từ bản đồ');
        $pdo->commit();
        echo json_encode(['ok' => true, 'id' => $treeId], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create') {
        $speciesId = trim((string) ($payload['speciesId'] ?? ''));
        $areaId = trim((string) ($payload['areaId'] ?? ''));
        $status = trim((string) ($payload['status'] ?? 'Tốt'));
        $name = trim((string) ($payload['name'] ?? ''));
        if ($speciesId === '' || $areaId === '') {
            throw new InvalidArgumentException('Cần chọn loại cây và khu vực.');
        }
        api_require_zone($pdo, $zoneId, $lat, $lng);
        if (!in_array($status, ['Tốt', 'Cần chăm sóc', 'Bị sâu bệnh'], true)) {
            throw new InvalidArgumentException('Tình trạng cây không hợp lệ.');
        }
        if ($name !== '' && mb_strlen($name) > 80) {
            throw new InvalidArgumentException('Tên cây tối đa 80 ký tự.');
        }
        $existsSpecies = $pdo->prepare('SELECT 1 FROM loai_cay WHERE ma_loai_cay=?');
        $existsSpecies->execute([$speciesId]);
        $existsArea = $pdo->prepare('SELECT 1 FROM khu_vuc WHERE ma_khu=?');
        $existsArea->execute([$areaId]);
        if (!$existsSpecies->fetchColumn() || !$existsArea->fetchColumn()) {
            throw new InvalidArgumentException('Loại cây hoặc khu vực không tồn tại.');
        }
        $next = (int) $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(ma_cay, 2) AS UNSIGNED)), 0) + 1 FROM cay_xanh WHERE ma_cay LIKE 'C%'")->fetchColumn();
        if ($next > 99999) {
            throw new RuntimeException('Đã đạt giới hạn mã cây.');
        }
        $treeId = 'C' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
        $gps = sprintf('%.7f,%.7f', $lat, $lng);
        $statement = $pdo->prepare(
            'INSERT INTO cay_xanh
             (ma_cay, ma_loai_cay, ma_khu, toa_do_gps, tinh_trang, ma_nd_phu_trach, ghi_chu,
              nguon_vi_tri, ma_mang_xanh, vi_tri_xac_nhan)
             VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, 0)'
        );
        $statement->execute([
            $treeId,
            $speciesId,
            $areaId,
            $gps,
            $status,
            $name !== '' ? 'Tên hiển thị: ' . $name : 'Vị trí thêm từ bản đồ; cần xác minh thực địa.',
            'mo_phong',
            $zoneId !== '' ? $zoneId : null,
        ]);
        log_activity('thêm', 'tree', $treeId, 'Thêm cây trực tiếp trên bản đồ; vị trí: ' . $gps);
        $pdo->commit();
        echo json_encode(['ok' => true, 'id' => $treeId], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $statement = $pdo->prepare('SELECT 1 FROM cay_xanh WHERE ma_cay=? FOR UPDATE');
    $statement->execute([$treeId]);
    if (!$statement->fetchColumn()) {
        throw new InvalidArgumentException('Không tìm thấy cây cần cập nhật.');
    }

    if ($action === 'move') {
        api_require_zone($pdo, $zoneId, $lat, $lng);
        $gps = sprintf('%.7f,%.7f', $lat, $lng);
        $pdo->prepare('UPDATE cay_xanh SET toa_do_gps=?, ma_mang_xanh=?, nguon_vi_tri=?, vi_tri_xac_nhan=0 WHERE ma_cay=?')
            ->execute([$gps, $zoneId !== '' ? $zoneId : null, 'mo_phong', $treeId]);
        log_activity('sửa', 'tree', $treeId, 'Di chuyển cây trên bản đồ; vị trí: ' . $gps);
    } else {
        api_require_zone($pdo, $zoneId, $lat, $lng);
        $speciesId = trim((string) ($payload['speciesId'] ?? ''));
        $status = trim((string) ($payload['status'] ?? ''));
        if ($speciesId === '' || !in_array($status, ['Tốt', 'Cần chăm sóc', 'Bị sâu bệnh'], true)) {
            throw new InvalidArgumentException('Loại cây hoặc tình trạng không hợp lệ.');
        }
        $existsSpecies = $pdo->prepare('SELECT 1 FROM loai_cay WHERE ma_loai_cay=?');
        $existsSpecies->execute([$speciesId]);
        if (!$existsSpecies->fetchColumn()) {
            throw new InvalidArgumentException('Loại cây không tồn tại.');
        }
        $gps = sprintf('%.7f,%.7f', $lat, $lng);
        $pdo->prepare(
            'UPDATE cay_xanh SET ma_loai_cay=?, toa_do_gps=?, tinh_trang=?, ma_mang_xanh=?, nguon_vi_tri=?, vi_tri_xac_nhan=0 WHERE ma_cay=?'
        )->execute([$speciesId, $gps, $status, $zoneId !== '' ? $zoneId : null, 'mo_phong', $treeId]);
        log_activity('sửa', 'tree', $treeId, 'Cập nhật cây trực tiếp trên bản đồ');
    }

    $pdo->commit();
    echo json_encode(['ok' => true, 'id' => $treeId], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException | RuntimeException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_error(400, $exception->getMessage());
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Map tree API failed: ' . $exception->getMessage());
    api_error(500, 'Không thể lưu thay đổi cây.');
}
