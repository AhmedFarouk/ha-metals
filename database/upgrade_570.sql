-- HM5 v5.7 additions; safe to run repeatedly. No existing tables or rows are dropped.
CREATE TABLE IF NOT EXISTS hm5_ad_bookings (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 advertiser_name VARCHAR(190) NOT NULL,
 advertiser_email VARCHAR(190) DEFAULT NULL,
 advertiser_phone VARCHAR(50) DEFAULT NULL,
 slot VARCHAR(30) NOT NULL,
 starts_at DATETIME NOT NULL,
 ends_at DATETIME NOT NULL,
 status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
 amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 currency CHAR(3) NOT NULL DEFAULT 'EGP',
 notes TEXT DEFAULT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_hm5_ad_bookings_schedule(slot,status,starts_at,ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hm5_ads (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 booking_id BIGINT UNSIGNED DEFAULT NULL,
 slot VARCHAR(30) NOT NULL,
 type ENUM('image','image_text','text') NOT NULL DEFAULT 'image_text',
 title_ar VARCHAR(240) NOT NULL DEFAULT '',
 title_en VARCHAR(240) NOT NULL DEFAULT '',
 body_ar VARCHAR(1200) NOT NULL DEFAULT '',
 body_en VARCHAR(1200) NOT NULL DEFAULT '',
 image_path VARCHAR(255) NOT NULL DEFAULT '',
 link_url VARCHAR(700) NOT NULL DEFAULT '',
 transition_type ENUM('slide','fade') NOT NULL DEFAULT 'slide',
 status ENUM('draft','active','paused') NOT NULL DEFAULT 'draft',
 starts_at DATETIME DEFAULT NULL,
 ends_at DATETIME DEFAULT NULL,
 sort_order INT NOT NULL DEFAULT 100,
 deleted_at DATETIME DEFAULT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_hm5_ads_public(slot,status,deleted_at,starts_at,ends_at,sort_order),
 CONSTRAINT fk_hm5_ads_booking FOREIGN KEY(booking_id) REFERENCES hm5_ad_bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
