CREATE TABLE IF NOT EXISTS cay_xanh_toa_do_backup_20261216 (
    ma_cay VARCHAR(10) NOT NULL PRIMARY KEY,
    toa_do_gps VARCHAR(40) NULL,
    ghi_chu VARCHAR(200) NULL,
    ngay_sao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO cay_xanh_toa_do_backup_20261216 (ma_cay, toa_do_gps, ghi_chu)
SELECT ma_cay, toa_do_gps, ghi_chu
FROM cay_xanh;

DROP TEMPORARY TABLE IF EXISTS vi_tri_vung_xanh;
CREATE TEMPORARY TABLE vi_tri_vung_xanh (
    ma_khu VARCHAR(10) NOT NULL PRIMARY KEY,
    lat DECIMAL(10,7) NOT NULL,
    lng DECIMAL(10,7) NOT NULL
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO vi_tri_vung_xanh (ma_khu, lat, lng) VALUES
('01', 9.9245000, 106.3445000),
('02', 9.9246000, 106.3450000),
('03', 9.9238500, 106.3455000),
('04', 9.9218000, 106.3445000),
('05', 9.9234000, 106.3455000),
('06', 9.9233000, 106.3461000),
('07', 9.9232000, 106.3465000),
('08', 9.9231000, 106.3469000),
('09', 9.9223000, 106.3459000),
('10', 9.9230000, 106.3463000),
('11', 9.9233000, 106.3475000),
('12', 9.9231000, 106.3470000),
('13', 9.9234500, 106.3474000),
('14', 9.9239000, 106.3458000),
('15', 9.9228500, 106.3443000),
('16', 9.9227000, 106.3448000),
('17', 9.9223000, 106.3463000),
('18', 9.9219000, 106.3474000),
('19', 9.9222000, 106.3466000),
('20', 9.9221000, 106.3477000),
('21', 9.9214000, 106.3449000),
('22', 9.9219000, 106.3481000),
('23', 9.9243000, 106.3448000),
('24', 9.9247000, 106.3444000),
('25', 9.9246000, 106.3447000),
('26', 9.9219000, 106.3464000),
('27', 9.9208000, 106.3477000),
('28', 9.9211000, 106.3471000),
('29', 9.9210000, 106.3475000),
('30', 9.9209000, 106.3479000),
('31', 9.9207000, 106.3482000),
('32', 9.9213000, 106.3459000),
('33', 9.9219000, 106.3462000),
('34', 9.9208000, 106.3443000),
('35', 9.9225000, 106.3441000),
('36', 9.9215000, 106.3461000);

UPDATE cay_xanh c
JOIN (
    SELECT
        ma_cay,
        ma_khu,
        ROW_NUMBER() OVER (PARTITION BY ma_khu ORDER BY ma_cay) - 1 AS vi_tri
    FROM cay_xanh
) p ON p.ma_cay = c.ma_cay
JOIN vi_tri_vung_xanh z ON z.ma_khu = c.ma_khu
SET c.toa_do_gps = CONCAT(
        FORMAT(z.lat + (FLOOR(p.vi_tri / 5) - 1) * 0.000035, 7),
        ',',
        FORMAT(z.lng + (p.vi_tri % 5 - 2) * 0.000045, 7)
    ),
    c.ghi_chu = CASE
        WHEN COALESCE(c.ghi_chu, '') LIKE '%Tọa độ ước lượng theo mảng xanh%'
            THEN c.ghi_chu
        ELSE CONCAT_WS(
            ' ',
            NULLIF(c.ghi_chu, ''),
            'Tọa độ ước lượng theo mảng xanh khuôn viên; cần xác minh thực địa.'
        )
    END;
