ALTER TABLE cay_xanh
    ADD COLUMN IF NOT EXISTS nguon_vi_tri VARCHAR(20) NOT NULL DEFAULT 'mo_phong'
        COMMENT 'osm, thuc_te, mo_phong',
    ADD COLUMN IF NOT EXISTS osm_tree_id BIGINT NULL,
    ADD COLUMN IF NOT EXISTS ma_mang_xanh VARCHAR(80) NULL,
    ADD COLUMN IF NOT EXISTS vi_tri_xac_nhan TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX IF NOT EXISTS idx_cay_xanh_osm_tree_id (osm_tree_id),
    ADD INDEX IF NOT EXISTS idx_cay_xanh_ma_mang_xanh (ma_mang_xanh);

UPDATE cay_xanh
SET nguon_vi_tri = 'mo_phong',
    vi_tri_xac_nhan = 0
WHERE nguon_vi_tri IS NULL OR nguon_vi_tri = '';

CREATE TABLE IF NOT EXISTS mang_cay_xanh (
    ma_mang VARCHAR(80) NOT NULL,
    ten_mang VARCHAR(160) NOT NULL,
    nguon VARCHAR(20) NOT NULL DEFAULT 'overpass',
    osm_type VARCHAR(10) NULL,
    osm_id BIGINT NULL,
    ring_json LONGTEXT NOT NULL,
    dien_tich_m2 DECIMAL(14,2) NULL,
    cap_nhat_luc TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ma_mang),
    UNIQUE KEY uq_mang_cay_xanh_osm (osm_type, osm_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
