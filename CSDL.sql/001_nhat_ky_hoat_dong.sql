CREATE TABLE IF NOT EXISTS nhat_ky_hoat_dong (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ma_nd VARCHAR(20) NOT NULL,
    hanh_dong VARCHAR(20) NOT NULL,
    doi_tuong VARCHAR(30) NOT NULL,
    ma_doi_tuong VARCHAR(30) NOT NULL,
    chi_tiet VARCHAR(500) NULL,
    thoi_gian TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_nhat_ky_thoi_gian (thoi_gian),
    KEY idx_nhat_ky_doi_tuong (doi_tuong, ma_doi_tuong),
    KEY idx_nhat_ky_nguoi_dung (ma_nd)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
