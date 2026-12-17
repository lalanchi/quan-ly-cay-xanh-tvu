(function () {
    'use strict';

    const config = window.TVU_MAP_CONFIG;
    if (!config) {
        throw new Error('Thiếu cấu hình bản đồ TVU.');
    }

    const state = {
        data: null,
        zones: [],
        localTrees: [],
        osmTrees: [],
        generatedTrees: [],
        markers: new Map(),
        markerLayer: L.layerGroup().addTo(config.map),
        zoneLayer: L.layerGroup().addTo(config.map),
        addMode: false,
        dragId: null,
        spacingMeters: 12,
        selectedZoneId: null
    };

    const statusColors = {
        'Tốt': '#167a4a',
        'Cần chăm sóc': '#c78a00',
        'Bị sâu bệnh': '#bc3939'
    };

    function escapeHtml(value) {
        const element = document.createElement('div');
        element.textContent = String(value ?? '');
        return element.innerHTML;
    }

    function pointInRing(point, ring) {
        let inside = false;
        const x = point.lng;
        const y = point.lat;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const xi = ring[i][1];
            const yi = ring[i][0];
            const xj = ring[j][1];
            const yj = ring[j][0];
            const intersects = ((yi > y) !== (yj > y))
                && (x < ((xj - xi) * (y - yi)) / (yj - yi) + xi);
            if (intersects) inside = !inside;
        }
        return inside;
    }

    function zoneRings(zone) {
        return Array.isArray(zone.rings) ? zone.rings : [zone.ring];
    }

    function zoneHoles(zone) {
        return Array.isArray(zone.holes) ? zone.holes : [];
    }

    function pointInZone(point, zone) {
        const insideOuter = zoneRings(zone).some((ring) => pointInRing(point, ring));
        return insideOuter && !zoneHoles(zone).some((ring) => pointInRing(point, ring));
    }

    function findZone(lat, lng) {
        return state.zones.find((zone) => pointInZone({ lat, lng }, zone)) || null;
    }

    function distanceMeters(a, b) {
        const earthRadius = 6371000;
        const toRadians = (value) => value * Math.PI / 180;
        const dLat = toRadians(b.lat - a.lat);
        const dLng = toRadians(b.lng - a.lng);
        const lat1 = toRadians(a.lat);
        const lat2 = toRadians(b.lat);
        const h = Math.sin(dLat / 2) ** 2
            + Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLng / 2) ** 2;
        return 2 * earthRadius * Math.asin(Math.sqrt(h));
    }

    function polygonBounds(ring) {
        const latitudes = ring.map((point) => point[0]);
        const longitudes = ring.map((point) => point[1]);
        return {
            minLat: Math.min(...latitudes),
            maxLat: Math.max(...latitudes),
            minLng: Math.min(...longitudes),
            maxLng: Math.max(...longitudes)
        };
    }

    function createEstimatedPoints(zone, count, occupiedPoints = []) {
        const rings = zoneRings(zone);
        const points = [];
        rings.forEach((ring) => {
            const bounds = polygonBounds(ring);
            const centerLat = (bounds.minLat + bounds.maxLat) / 2;
            const latStep = state.spacingMeters / 111320;
            const lngStep = state.spacingMeters / (111320 * Math.cos(centerLat * Math.PI / 180));
            const seed = [...zone.id].reduce((sum, char) => sum + char.charCodeAt(0), 0);
            const offsetLat = ((seed % 7) / 7) * latStep * 0.45;
            const offsetLng = (((seed * 3) % 11) / 11) * lngStep * 0.45;

            for (let row = 0; row < 40 && points.length < count; row++) {
                const lat = bounds.minLat + offsetLat + row * latStep;
                if (lat > bounds.maxLat) break;
                for (let col = 0; col < 40 && points.length < count; col++) {
                    const lng = bounds.minLng + offsetLng + col * lngStep;
                    if (lng > bounds.maxLng) break;
                    if (!pointInRing({ lat, lng }, ring)
                        || zoneHoles(zone).some((hole) => pointInRing({ lat, lng }, hole))) continue;
                    const tooClose = [...occupiedPoints, ...points]
                        .some((point) => distanceMeters(point, { lat, lng }) < state.spacingMeters);
                    if (!tooClose) points.push({ lat, lng });
                }
            }
        });
        return points.slice(0, count);
    }

    function generateEstimatedTrees() {
        const result = [];
        const existingTrees = [...state.localTrees, ...state.osmTrees];
        state.zones.forEach((zone) => {
            const existingInZone = existingTrees.filter((tree) => pointInZone(tree, zone));
            const area = Number(zone.areaM2) || 0;
            const targetCount = area > 0
                ? Math.max(18, Math.min(180, Math.round(area / 60)))
                : 18;
            const estimatedCount = Math.max(0, targetCount - existingInZone.length);
            const occupiedPoints = [...existingTrees, ...result];
            createEstimatedPoints(zone, estimatedCount, occupiedPoints).forEach((point, index) => {
                result.push({
                    id: `estimated-${zone.id}-${index + 1}`,
                    name: `Vị trí mô phỏng ${index + 1}`,
                    species: 'Chưa xác định',
                    area: zone.name,
                    zoneId: zone.id,
                    lat: point.lat,
                    lng: point.lng,
                    source: 'mo_phong',
                    verified: false,
                    generated: true
                });
            });
        });
        return result;
    }

    function treeIcon(tree) {
        const color = tree.source === 'osm'
            ? '#095f3a'
            : tree.source === 'mo_phong'
                ? '#64a85d'
                : statusColors[tree.status] || '#167a4a';
        const opacity = tree.generated ? 0.72 : 1;
        return L.divIcon({
            className: 'tvu-tree-marker',
            html: `<span style="--tree-color:${color};--tree-opacity:${opacity}" aria-hidden="true">
                <svg viewBox="0 0 32 36"><path d="M16 1C8.8 1 3 6.7 3 13.7c0 5.1 3.1 9.5 7.5 11.4L9 34h14l-1.5-8.9C25.9 23.2 29 18.8 29 13.7 29 6.7 23.2 1 16 1Z" fill="currentColor"/><path d="M15 19v12h2V19z" fill="#6d4a2f"/></svg>
            </span>`,
            iconSize: [28, 32],
            iconAnchor: [14, 30],
            popupAnchor: [0, -27]
        });
    }

    function zoneForTree(tree) {
        if (tree.zoneId) {
            const explicit = state.zones.find((zone) => zone.id === tree.zoneId);
            if (explicit && pointInZone({ lat: tree.lat, lng: tree.lng }, explicit)) return explicit;
        }
        return findZone(tree.lat, tree.lng);
    }

    function popupHtml(tree) {
        const sourceLabel = tree.source === 'osm'
            ? 'Cây thực tế từ OSM'
            : tree.generated
                ? 'Vị trí mô phỏng'
                : tree.verified
                    ? 'Vị trí đã xác minh'
                    : 'Vị trí mô phỏng';
        const zone = zoneForTree(tree);
        const actions = config.isAdmin && tree.source !== 'osm' && !tree.generated
            ? `<div class="map-popup-actions">
                <button type="button" data-map-action="edit" data-tree-id="${escapeHtml(tree.id)}">Sửa</button>
                <button type="button" data-map-action="move" data-tree-id="${escapeHtml(tree.id)}">Di chuyển</button>
                <button type="button" class="danger" data-map-action="delete" data-tree-id="${escapeHtml(tree.id)}">Xóa</button>
               </div>`
            : '';

        return `<div class="osm-popup">
            <strong>${escapeHtml(tree.id)} · ${escapeHtml(tree.name || tree.species)}</strong>
            <div>Loài: ${escapeHtml(tree.species || 'Chưa xác định')}</div>
            <div>Mảng: ${escapeHtml(zone?.name || tree.area || 'Chưa xác định')}</div>
            <div>Vĩ độ: ${Number(tree.lat).toFixed(7)}</div>
            <div>Kinh độ: ${Number(tree.lng).toFixed(7)}</div>
            <div>Trạng thái: ${escapeHtml(sourceLabel)}</div>
            ${tree.status ? `<div>Tình trạng: ${escapeHtml(tree.status)}</div>` : ''}
            ${tree.caretaker ? `<div>Phụ trách: ${escapeHtml(tree.caretaker)}</div>` : ''}
            ${actions}
        </div>`;
    }

    function allTrees() {
        const osmIds = new Set(state.osmTrees.map((tree) => Number(tree.osmId)));
        const localTrees = state.localTrees.filter((tree) => !tree.osmId || !osmIds.has(Number(tree.osmId)));
        return [...state.osmTrees, ...localTrees, ...state.generatedTrees];
    }

    function densityLimit() {
        const zoom = config.map.getZoom();
        if (zoom <= 15) return 0.32;
        if (zoom <= 17) return 0.72;
        if (zoom <= 18) return 0.9;
        return 1;
    }

    function renderMarkers() {
        state.markerLayer.clearLayers();
        state.markers.clear();
        const trees = allTrees().filter((tree) => tree.source === 'osm' || zoneForTree(tree));
        const limit = densityLimit();
        const visible = [];
        const occupiedCells = new Set();
        const cellSize = limit >= 1 ? 0 : 36 / limit;
        trees.sort((a, b) => Number(b.source === 'osm' || b.verified) - Number(a.source === 'osm' || a.verified));

        trees.forEach((tree) => {
            const isVerified = tree.source === 'osm' || tree.verified;
            if (config.map.getZoom() < 19 && !isVerified
                && visible.some((shown) => distanceMeters(shown, tree) < state.spacingMeters)) return;
            if (limit < 1) {
                const pixel = config.map.project([tree.lat, tree.lng], config.map.getZoom());
                const cell = `${Math.floor(pixel.x / cellSize)}:${Math.floor(pixel.y / cellSize)}`;
                if (occupiedCells.has(cell)) return;
                occupiedCells.add(cell);
            }
            visible.push(tree);
        });

        visible.forEach((tree) => {
            const marker = L.marker([tree.lat, tree.lng], {
                icon: treeIcon(tree),
                title: tree.name || tree.id,
                draggable: state.dragId === tree.id
            });
            marker.bindPopup(popupHtml(tree), { maxWidth: 330 });
            marker.on('dragend', () => saveMove(tree, marker.getLatLng()));
            marker.addTo(state.markerLayer);
            state.markers.set(tree.id, marker);
        });
        updateCounts();
    }

    function renderZones() {
        state.zoneLayer.clearLayers();
        state.zones.forEach((zone) => {
            zoneRings(zone).forEach((ring) => {
                const holes = zoneHoles(zone).filter((hole) => {
                    const firstPoint = hole[0];
                    return firstPoint && pointInRing({ lat: firstPoint[0], lng: firstPoint[1] }, ring);
                });
                const polygon = L.polygon([ring, ...holes], {
                    color: '#1f7a46',
                    weight: 2,
                    fillColor: '#66bd70',
                    fillOpacity: 0.18,
                    interactive: true
                }).bindTooltip(`${zone.name} · ${countInZone(zone)} cây`, {
                    sticky: true,
                    direction: 'top'
                });
                polygon.on('click', (event) => {
                    if (!state.addMode) return;
                    event.originalEvent?.stopPropagation();
                    openCreatePanel(event.latlng, zone);
                });
                polygon.addTo(state.zoneLayer);
            });
        });
    }

    function countInZone(zone) {
        return allTrees().filter((tree) => zoneForTree(tree)?.id === zone.id).length;
    }

    function updateCounts() {
        const trees = allTrees();
        const actual = trees.filter((tree) => tree.source === 'osm' || tree.verified).length;
        const estimated = trees.filter((tree) => tree.source !== 'osm' && !tree.verified).length;
        const total = trees.length;
        document.querySelector('#map-total-zones').textContent = state.zones.length.toLocaleString('vi-VN');
        document.querySelector('#map-total-trees').textContent = total.toLocaleString('vi-VN');
        document.querySelector('#map-real-trees').textContent = actual.toLocaleString('vi-VN');
        document.querySelector('#map-estimated-trees').textContent = estimated.toLocaleString('vi-VN');
        document.querySelector('#map-visible-count').textContent = state.markerLayer.getLayers().length.toLocaleString('vi-VN');

        const table = document.querySelector('#zone-statistics-body');
        if (state.zones.length === 0) {
            table.innerHTML = '<tr><td colspan="5" class="empty">Chưa có ranh giới mảng xanh từ OpenStreetMap.</td></tr>';
            return;
        }
        table.innerHTML = state.zones.map((zone) => {
            const zoneTrees = allTrees().filter((tree) => zoneForTree(tree)?.id === zone.id);
            const real = zoneTrees.filter((tree) => tree.source === 'osm' || tree.verified).length;
            const estimatedCount = zoneTrees.length - real;
            const area = Number(zone.areaM2) > 0
                ? `${(Number(zone.areaM2) / 1000).toLocaleString('vi-VN', { maximumFractionDigits: 2 })} nghìn m²`
                : 'Chưa xác định';
            return `<tr>
                <td><strong>${escapeHtml(zone.name)}</strong><small>${escapeHtml(zone.id)}</small></td>
                <td>${zoneTrees.length.toLocaleString('vi-VN')}</td>
                <td>${real.toLocaleString('vi-VN')}</td>
                <td>${estimatedCount.toLocaleString('vi-VN')}</td>
                <td>${area}</td>
            </tr>`;
        }).join('');
    }

    async function apiRequest(payload) {
        const response = await fetch('map_tree_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...payload, csrf: state.data.csrf })
        });
        const result = await response.json();
        if (!response.ok || !result.ok) {
            throw new Error(result.error || 'Không thể lưu thay đổi.');
        }
        return result;
    }

    async function saveMove(tree, latlng) {
        const zone = findZone(latlng.lat, latlng.lng);
        if (!zone) {
            alert('Cây phải nằm trong một mảng cây xanh.');
            renderMarkers();
            return;
        }
        try {
            await apiRequest({
                action: 'move',
                id: tree.id,
                lat: latlng.lat,
                lng: latlng.lng,
                zoneId: zone.id
            });
            tree.lat = latlng.lat;
            tree.lng = latlng.lng;
            tree.zoneId = zone.id;
            tree.source = 'mo_phong';
            tree.verified = false;
            state.dragId = null;
            renderMarkers();
        } catch (error) {
            alert(error.message);
            renderMarkers();
        }
    }

    async function deleteTree(treeId) {
        if (!window.confirm(`Xóa cây ${treeId}?`)) return;
        try {
            await apiRequest({ action: 'delete', id: treeId });
            state.localTrees = state.localTrees.filter((tree) => tree.id !== treeId);
            state.dragId = null;
            renderMarkers();
            renderZones();
        } catch (error) {
            alert(error.message);
        }
    }

    function openCreatePanel(latlng, zone) {
        const panel = document.querySelector('#map-create-panel');
        panel.hidden = false;
        state.selectedZoneId = zone.id;
        panel.dataset.lat = String(latlng.lat);
        panel.dataset.lng = String(latlng.lng);
        panel.querySelector('[data-create-zone]').textContent = zone.name;
        panel.querySelector('[data-create-coordinates]').textContent =
            `${latlng.lat.toFixed(7)}, ${latlng.lng.toFixed(7)} · vị trí mô phỏng`;
        panel.querySelector('[data-create-name]').focus();
    }

    async function createTree(event) {
        event.preventDefault();
        const panel = document.querySelector('#map-create-panel');
        const submit = panel.querySelector('[type="submit"]');
        submit.disabled = true;
        try {
            const result = await apiRequest({
                action: 'create',
                lat: Number(panel.dataset.lat),
                lng: Number(panel.dataset.lng),
                zoneId: state.selectedZoneId,
                areaId: panel.querySelector('[data-create-area]').value,
                speciesId: panel.querySelector('[data-create-species]').value,
                status: panel.querySelector('[data-create-status]').value,
                name: panel.querySelector('[data-create-name]').value
            });
            const species = config.species.find((item) => item.id === panel.querySelector('[data-create-species]').value);
            const area = config.areas.find((item) => item.id === panel.querySelector('[data-create-area]').value);
            const zone = state.zones.find((item) => item.id === state.selectedZoneId);
            state.localTrees.push({
                id: result.id,
                name: panel.querySelector('[data-create-name]').value || result.id,
                species: species?.name || 'Chưa xác định',
                areaId: area?.id,
                area: area?.name,
                zoneId: zone?.id,
                status: panel.querySelector('[data-create-status]').value,
                lat: Number(panel.dataset.lat),
                lng: Number(panel.dataset.lng),
                source: 'mo_phong',
                verified: false
            });
            panel.reset();
            panel.hidden = true;
            renderMarkers();
            renderZones();
        } catch (error) {
            alert(error.message);
        } finally {
            submit.disabled = false;
        }
    }

    function toggleAddMode() {
        state.addMode = !state.addMode;
        config.addButton.classList.toggle('is-active', state.addMode);
        config.addButton.textContent = state.addMode ? 'Hủy thêm cây' : 'Thêm cây trong mảng';
        config.map.getContainer().classList.toggle('is-adding-tree', state.addMode);
        config.mapStatus.textContent = state.addMode
            ? 'Nhấn vào một mảng xanh để thêm cây.'
            : 'Chọn cây để xem thông tin hoặc dùng các nút quản lý.';
    }

    function handleMapClick(event) {
        if (!state.addMode) return;
        const zone = findZone(event.latlng.lat, event.latlng.lng);
        if (!zone) {
            alert('Điểm này không nằm trong mảng cây xanh.');
            return;
        }
        openCreatePanel(event.latlng, zone);
    }

    function bindEvents() {
        config.map.on('zoomend', renderMarkers);
        config.map.on('click', handleMapClick);
        if (config.addButton) {
            config.addButton.addEventListener('click', toggleAddMode);
        }
        const createPanel = document.querySelector('#map-create-panel');
        if (createPanel) {
            createPanel.addEventListener('submit', createTree);
            createPanel.querySelector('[data-create-cancel]').addEventListener('click', () => {
                createPanel.hidden = true;
            });
        }
        document.querySelector('#map-spacing').addEventListener('input', (event) => {
            state.spacingMeters = Number(event.target.value);
            document.querySelector('#map-spacing-value').textContent = `${state.spacingMeters} m`;
            state.generatedTrees = generateEstimatedTrees();
            renderMarkers();
            renderZones();
        });
        document.addEventListener('click', (event) => {
            const actionButton = event.target.closest('[data-map-action]');
            if (!actionButton) return;
            const treeId = actionButton.dataset.treeId;
            const tree = allTrees().find((item) => item.id === treeId);
            if (!tree) return;
            if (actionButton.dataset.mapAction === 'delete') deleteTree(treeId);
            if (actionButton.dataset.mapAction === 'move') {
                state.dragId = treeId;
                renderMarkers();
                const marker = state.markers.get(treeId);
                marker?.openPopup();
                config.mapStatus.textContent = 'Kéo ghim cây đến vị trí mới rồi thả.';
            }
            if (actionButton.dataset.mapAction === 'edit') {
                window.location.href = `tree_form.php?ma_cay=${encodeURIComponent(treeId)}`;
            }
        });
    }

    async function load() {
        try {
            const response = await fetch('map_data.php', { headers: { Accept: 'application/json' } });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.error || 'Không thể tải bản đồ.');
            state.data = data;
            state.zones = data.zones;
            state.localTrees = data.localTrees;
            state.osmTrees = data.osmTrees;
            state.generatedTrees = generateEstimatedTrees();
            renderZones();
            renderMarkers();
            bindEvents();
            const sourceLabels = {
                overpass: 'Ranh giới mảng xanh từ OSM',
                'overpass-cache': 'Ranh giới OSM đã lưu',
                'overpass-trees-only': 'Cây OSM · chưa có ranh giới xanh',
                'overpass-cache-trees-only': 'Cây OSM · chưa có ranh giới xanh',
                'overpass-empty': 'OSM chưa có ranh giới mảng xanh',
                'overpass-cache-empty': 'Bản lưu OSM chưa có ranh giới xanh',
                unavailable: 'Không kết nối được Overpass'
            };
            config.sourceLabel.textContent = sourceLabels[data.source] || 'Không có dữ liệu mảng xanh OSM';
            if (state.zones.length > 0) {
                config.mapStatus.textContent = 'Chọn cây để xem thông tin hoặc dùng các nút quản lý.';
            } else {
                config.mapStatus.textContent = data.source === 'unavailable'
                    ? 'Không kết nối được Overpass; bản đồ không dùng các vùng tự tạo.'
                    : 'OSM chưa cung cấp ranh giới mảng xanh tại đây; không hiển thị vị trí mô phỏng.';
                if (config.addButton) config.addButton.disabled = true;
            }
            if (state.zones.length > 0) {
                const bounds = L.latLngBounds(state.zones.flatMap((zone) => zoneRings(zone).flat()));
                config.map.fitBounds(bounds, { padding: [30, 30], maxZoom: 18 });
            }
        } catch (error) {
            config.mapStatus.textContent = error.message;
            config.mapStatus.classList.add('map-status-error');
        }
    }

    load().then(() => {
        if (!config.focusTreeId) return;
        const tree = allTrees().find((item) => item.id === config.focusTreeId);
        if (!tree) return;
        config.map.setView([tree.lat, tree.lng], 19);
        state.markers.get(tree.id)?.openPopup();
    });
})();
