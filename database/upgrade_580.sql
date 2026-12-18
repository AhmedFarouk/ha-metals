-- v5.8.0: verified search-query intelligence, safe additive migration; existing market/history tables unchanged.
CREATE TABLE IF NOT EXISTS hm5_search_keywords (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 metric_date DATE NOT NULL,
 route_key VARCHAR(120) NOT NULL,
 locale CHAR(2) NOT NULL,
 phrase VARCHAR(180) NOT NULL,
 impressions INT UNSIGNED NOT NULL DEFAULT 0,
 clicks INT UNSIGNED NOT NULL DEFAULT 0,
 position_sum DECIMAL(16,3) NOT NULL DEFAULT 0,
 source VARCHAR(24) NOT NULL DEFAULT 'gsc',
 updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_hm5_search_keyword_day(metric_date,route_key,locale,phrase),
 INDEX idx_hm5_search_keyword_page(route_key,locale,metric_date),
 INDEX idx_hm5_search_keyword_impressions(locale,metric_date,impressions)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO hm5_settings(setting_key,setting_value,updated_at) VALUES
('seo_intelligence_enabled','1',NOW()),
('seo_gsc_auto_sync','0',NOW()),('media_image_quality','80',NOW());
