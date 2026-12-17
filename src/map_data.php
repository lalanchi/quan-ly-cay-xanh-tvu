<?php
declare(strict_types=1);

require __DIR__ . '/config.php';
require_login();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function map_json_error(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function map_point_in_ring(float $lat, float $lng, array $ring): bool
{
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
    return $inside;
}

function map_point_in_zone(float $lat, float $lng, array $zone): bool
{
    $rings = $zone['rings'] ?? [$zone['ring'] ?? []];
    $insideOuter = false;
    foreach ($rings as $ring) {
        if (is_array($ring) && map_point_in_ring($lat, $lng, $ring)) {
            $insideOuter = true;
            break;
        }
    }
    if (!$insideOuter) {
        return false;
    }
    foreach ($zone['holes'] ?? [] as $hole) {
        if (is_array($hole) && map_point_in_ring($lat, $lng, $hole)) {
            return false;
        }
    }
    return true;
}

function map_overpass_query(): string
{
    return <<<'OVERPASS'
[out:json][timeout:10];
(
  way["landuse"="grass"](9.918,106.340,9.932,106.354);
  way["landuse"="forest"](9.918,106.340,9.932,106.354);
  way["natural"="wood"](9.918,106.340,9.932,106.354);
  way["natural"="grassland"](9.918,106.340,9.932,106.354);
  way["leisure"="park"](9.918,106.340,9.932,106.354);
  relation["landuse"="grass"](9.918,106.340,9.932,106.354);
  relation["landuse"="forest"](9.918,106.340,9.932,106.354);
  relation["natural"="wood"](9.918,106.340,9.932,106.354);
  relation["natural"="grassland"](9.918,106.340,9.932,106.354);
  relation["leisure"="park"](9.918,106.340,9.932,106.354);
  node["natural"="tree"](9.918,106.340,9.932,106.354);
);
out geom;
OVERPASS;
}

function map_fetch_overpass(): ?array
{
    $endpoints = [
        'https://overpass.openstreetmap.fr/api/interpreter',
        'https://overpass-api.de/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
    ];
    $query = map_overpass_query();

    foreach ($endpoints as $endpoint) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => 'data=' . rawurlencode($query),
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/x-www-form-urlencoded',
                'User-Agent: TVU-CayXanh/1.0 (campus map)',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 2,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || $status !== 200 || $error !== '') {
            continue;
        }
        $decoded = json_decode($response, true);
        if (is_array($decoded) && isset($decoded['elements']) && is_array($decoded['elements'])) {
            return $decoded;
        }
    }

    return null;
}

function map_zone_name(array $tags, string $type, int $id): string
{
    foreach (['name:vi', 'name', 'alt_name', 'loc_name'] as $key) {
        if (isset($tags[$key]) && trim((string) $tags[$key]) !== '') {
            return trim((string) $tags[$key]);
        }
    }
    return 'Mảng cây xanh OSM ' . $type . '/' . $id;
}

function map_polygon_area(array $ring): float
{
    if (count($ring) < 3) {
        return 0.0;
    }
    $sum = 0.0;
    $count = count($ring);
    for ($i = 0; $i < $count; $i++) {
        $next = ($i + 1) % $count;
        $sum += $ring[$i][1] * $ring[$next][0] - $ring[$next][1] * $ring[$i][0];
    }
    $areaDegrees = abs($sum) / 2;
    $lat = array_sum(array_column($ring, 0)) / $count;
    $metersPerDegreeLat = 111320.0;
    $metersPerDegreeLng = 111320.0 * cos(deg2rad($lat));
    return $areaDegrees * $metersPerDegreeLat * $metersPerDegreeLng;
}

function map_relation_rings(array $members, string $role): array
{
    $segments = [];
    foreach ($members as $member) {
        if (($member['role'] ?? '') !== $role || !is_array($member['geometry'] ?? null)) {
            continue;
        }
        $segment = [];
        foreach ($member['geometry'] as $point) {
            $segment[] = [(float) $point['lat'], (float) $point['lon']];
        }
        if (count($segment) >= 2) {
            $segments[] = $segment;
        }
    }

    $rings = [];
    $holes = [];
    while ($segments !== []) {
        $ring = array_shift($segments);
        $attempts = count($segments) + 1;
        while ($ring[0] !== $ring[count($ring) - 1] && $segments !== [] && $attempts-- > 0) {
            $end = $ring[count($ring) - 1];
            $matched = false;
            foreach ($segments as $index => $segment) {
                if ($segment[0] === $end) {
                    array_push($ring, ...array_slice($segment, 1));
                } elseif ($segment[count($segment) - 1] === $end) {
                    array_push($ring, ...array_slice(array_reverse($segment), 1));
                } else {
                    continue;
                }
                array_splice($segments, $index, 1);
                $matched = true;
                break;
            }
            if (!$matched) {
                break;
            }
        }
        if (count($ring) >= 4 && $ring[0] === $ring[count($ring) - 1]) {
            $rings[] = $ring;
        }
    }
    return $rings;
}

function map_parse_overpass(array $payload): array
{
    $zones = [];
    $osmTrees = [];

    foreach ($payload['elements'] ?? [] as $element) {
        $type = (string) ($element['type'] ?? '');
        $id = (int) ($element['id'] ?? 0);
        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];

        if ($type === 'node' && ($tags['natural'] ?? null) === 'tree') {
            $lat = (float) ($element['lat'] ?? 0);
            $lng = (float) ($element['lon'] ?? 0);
            if ($lat >= 9.918 && $lat <= 9.932 && $lng >= 106.340 && $lng <= 106.354) {
                $osmTrees[] = [
                    'id' => 'osm-tree-' . $id,
                    'osmId' => $id,
                    'lat' => $lat,
                    'lng' => $lng,
                    'name' => (string) ($tags['name'] ?? ''),
                    'species' => (string) ($tags['species:vi'] ?? $tags['species'] ?? $tags['genus'] ?? 'Chưa xác định'),
                    'source' => 'osm',
                    'verified' => true,
                ];
            }
            continue;
        }

        $rings = [];
        $holes = [];
        if ($type === 'way' && is_array($element['geometry'] ?? null)) {
            $ring = [];
            foreach ($element['geometry'] as $point) {
                $ring[] = [(float) $point['lat'], (float) $point['lon']];
            }
            if (count($ring) >= 3) {
                if ($ring[0] !== $ring[count($ring) - 1]) {
                    $ring[] = $ring[0];
                }
                $rings[] = $ring;
            }
        } elseif ($type === 'relation' && is_array($element['members'] ?? null)) {
            $rings = map_relation_rings($element['members'], 'outer');
            $holes = map_relation_rings($element['members'], 'inner');
        } else {
            $holes = [];
        }

        if ($rings === []) {
            continue;
        }
        $zones[] = [
            'id' => 'osm-' . $type . '-' . $id,
            'osmType' => $type,
            'osmId' => $id,
            'name' => map_zone_name($tags, $type, $id),
            'ring' => $rings[0],
            'rings' => $rings,
            'holes' => $holes,
            'areaM2' => round(
                array_sum(array_map('map_polygon_area', $rings)) - array_sum(array_map('map_polygon_area', $holes)),
                2
            ),
            'source' => 'overpass',
        ];
    }

    return [$zones, $osmTrees];
}

$cachePath = __DIR__ . '/cache/tvu-overpass-green-data.json';
$failurePath = __DIR__ . '/cache/tvu-overpass-last-failure.txt';
$cacheMaxAge = 24 * 60 * 60;
$failureCooldown = 5 * 60;
$overpass = null;
$staleCache = null;
if (is_file($cachePath) && filemtime($cachePath) >= time() - $cacheMaxAge) {
    $cached = json_decode((string) file_get_contents($cachePath), true);
    if (is_array($cached) && isset($cached['elements'])) {
        $overpass = $cached;
    }
} elseif (is_file($cachePath)) {
    $cached = json_decode((string) file_get_contents($cachePath), true);
    if (is_array($cached) && isset($cached['elements'])) {
        $staleCache = $cached;
    }
}
if ($overpass === null) {
    $recentFailure = is_file($failurePath) && filemtime($failurePath) >= time() - $failureCooldown;
    $overpass = $recentFailure ? null : map_fetch_overpass();
    if ($overpass !== null) {
        if (!is_dir(dirname($cachePath))) {
            mkdir(dirname($cachePath), 0775, true);
        }
        file_put_contents($cachePath, json_encode($overpass, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (is_file($failurePath)) {
            unlink($failurePath);
        }
    } elseif (!$recentFailure) {
        if (!is_dir(dirname($failurePath))) {
            mkdir(dirname($failurePath), 0775, true);
        }
        file_put_contents($failurePath, (string) time(), LOCK_EX);
    }
}

if ($overpass !== null) {
    [$zones, $osmTrees] = map_parse_overpass($overpass);
    $source = $zones !== []
        ? 'overpass'
        : ($osmTrees !== [] ? 'overpass-trees-only' : 'overpass-empty');
} elseif ($staleCache !== null) {
    [$zones, $osmTrees] = map_parse_overpass($staleCache);
    $source = $zones !== []
        ? 'overpass-cache'
        : ($osmTrees !== [] ? 'overpass-cache-trees-only' : 'overpass-cache-empty');
} else {
    $zones = [];
    $osmTrees = [];
    $source = 'unavailable';
}

try {
    $zoneStatement = db()->prepare(
        'INSERT INTO mang_cay_xanh
         (ma_mang, ten_mang, nguon, osm_type, osm_id, ring_json, dien_tich_m2)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            ten_mang=VALUES(ten_mang),
            nguon=VALUES(nguon),
            osm_type=VALUES(osm_type),
            osm_id=VALUES(osm_id),
            ring_json=VALUES(ring_json),
            dien_tich_m2=VALUES(dien_tich_m2)'
    );
    foreach ($zones as $zone) {
        $zoneStatement->execute([
            $zone['id'],
            $zone['name'],
            $zone['source'],
            $zone['osmType'] ?? null,
            $zone['osmId'] ?? null,
            json_encode([
                'rings' => $zone['rings'] ?? [$zone['ring']],
                'holes' => $zone['holes'] ?? [],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $zone['areaM2'] ?? null,
        ]);
    }
} catch (PDOException $exception) {
    error_log('Map zone persistence failed: ' . $exception->getMessage());
    map_json_error(503, 'Không thể lưu danh sách mảng cây xanh.');
}

try {
    $treeRows = db()->query(
        'SELECT c.ma_cay, c.ngay_trong, c.toa_do_gps, c.tinh_trang, c.ghi_chu,
                c.nguon_vi_tri, c.osm_tree_id, c.ma_mang_xanh, c.vi_tri_xac_nhan,
                lc.ten_loai_cay, kv.ma_khu, kv.ten_khu, nd.ho_ten AS nguoi_phu_trach
         FROM cay_xanh c
         JOIN loai_cay lc ON lc.ma_loai_cay = c.ma_loai_cay
         JOIN khu_vuc kv ON kv.ma_khu = c.ma_khu
         LEFT JOIN nguoi_dung nd ON nd.ma_nd = c.ma_nd_phu_trach
         ORDER BY c.ma_cay'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log('Map data query failed: ' . $exception->getMessage());
    map_json_error(503, 'Không thể tải dữ liệu cây từ cơ sở dữ liệu.');
}

$localTrees = [];
foreach ($treeRows as $row) {
    $coords = parse_gps_coordinates($row['toa_do_gps']);
    if (!$coords) {
        continue;
    }
    $name = $row['ma_cay'];
    if (str_starts_with((string) $row['ghi_chu'], 'Tên hiển thị: ')) {
        $name = trim(substr((string) $row['ghi_chu'], strlen('Tên hiển thị: ')));
    }
    $zoneId = (string) ($row['ma_mang_xanh'] ?? '');
    if ($zoneId !== '') {
        $storedZoneIsValid = false;
        foreach ($zones as $zone) {
            if ($zone['id'] === $zoneId && map_point_in_zone($coords[0], $coords[1], $zone)) {
                $storedZoneIsValid = true;
                break;
            }
        }
        if (!$storedZoneIsValid) {
            $zoneId = '';
        }
    }
    if ($zoneId === '') {
        foreach ($zones as $zone) {
            if (map_point_in_zone($coords[0], $coords[1], $zone)) {
                $zoneId = $zone['id'];
                break;
            }
        }
    }
    if ($zoneId === '') {
        continue;
    }
    $localTrees[] = [
        'id' => $row['ma_cay'],
        'name' => $name !== '' ? $name : $row['ma_cay'],
        'species' => $row['ten_loai_cay'],
        'areaId' => $row['ma_khu'],
        'area' => $row['ten_khu'],
        'zoneId' => $zoneId,
        'status' => $row['tinh_trang'],
        'age' => format_tree_age($row['ngay_trong']),
        'gps' => $row['toa_do_gps'],
        'caretaker' => $row['nguoi_phu_trach'] ?: 'Chưa phân công',
        'lat' => $coords[0],
        'lng' => $coords[1],
        'source' => $row['nguon_vi_tri'] ?: 'mo_phong',
        'osmId' => $row['osm_tree_id'] !== null ? (int) $row['osm_tree_id'] : null,
        'verified' => (bool) $row['vi_tri_xac_nhan'],
        'note' => $row['ghi_chu'] ?: '',
    ];
}

echo json_encode([
    'ok' => true,
    'source' => $source,
    'updatedAt' => $overpass !== null ? gmdate('c', filemtime($cachePath) ?: time()) : null,
    'zones' => $zones,
    'osmTrees' => $osmTrees,
    'localTrees' => $localTrees,
    'isAdmin' => ($_SESSION['user']['quyen'] ?? null) === 'Quản trị viên',
    'csrf' => csrf_token(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
