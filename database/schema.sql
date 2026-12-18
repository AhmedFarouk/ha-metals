CREATE TABLE IF NOT EXISTS hm5_meta (
  meta_key VARCHAR(80) PRIMARY KEY,
  meta_value TEXT NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NULL UNIQUE,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



CREATE TABLE IF NOT EXISTS hm5_admin_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(120) NOT NULL,
  entity_type VARCHAR(80) NULL,
  entity_id BIGINT NULL,
  ip_address VARCHAR(64) NULL,
  context_json JSON NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_hm5_admin_logs_created (created_at),
  INDEX idx_hm5_admin_logs_admin (admin_id,created_at),
  CONSTRAINT fk_hm5_admin_logs_admin FOREIGN KEY (admin_id) REFERENCES hm5_admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hm5_login_guard (
  guard_hash CHAR(64) PRIMARY KEY,
  failures INT NOT NULL DEFAULT 0,
  first_fail_at DATETIME NULL,
  last_fail_at DATETIME NULL,
  locked_until DATETIME NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_hm5_login_locked (locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_sources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(80) NOT NULL UNIQUE,
  name_ar VARCHAR(190) NOT NULL,
  name_en VARCHAR(190) NOT NULL,
  adapter VARCHAR(80) NOT NULL,
  source_url VARCHAR(700) NOT NULL,
  config_json JSON NULL,
  market_scope ENUM('local','global','fx','mixed') NOT NULL DEFAULT 'local',
  price_category VARCHAR(40) NOT NULL DEFAULT 'metal_local',
  country_code CHAR(2) NULL,
  asset VARCHAR(20) NULL,
  weight DECIMAL(8,4) NOT NULL DEFAULT 1.0000,
  priority INT NOT NULL DEFAULT 100,
  refresh_seconds INT NOT NULL DEFAULT 60,
  timeout_seconds INT NOT NULL DEFAULT 8,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('new','ok','stale','error','blocked','disabled') NOT NULL DEFAULT 'new',
  health_class VARCHAR(40) NOT NULL DEFAULT 'new',
  consecutive_failures INT NOT NULL DEFAULT 0,
  last_attempt_at DATETIME NULL,
  last_success_at DATETIME NULL,
  next_due_at DATETIME NULL,
  last_http_code INT NULL,
  last_duration_ms INT NULL,
  last_message VARCHAR(500) NULL,
  lease_token CHAR(64) NULL,
  lease_until DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_hm5_sources_due (is_enabled,next_due_at,lease_until),
  INDEX idx_hm5_sources_status (status,last_success_at),
  INDEX idx_hm5_sources_scope (market_scope,country_code,asset)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_source_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_id INT UNSIGNED NOT NULL,
  origin VARCHAR(30) NOT NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NOT NULL,
  duration_ms INT NOT NULL,
  http_code INT NULL,
  ok TINYINT(1) NOT NULL,
  quote_count INT NOT NULL DEFAULT 0,
  message VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_hm5_runs_source (source_id,started_at),
  INDEX idx_hm5_runs_created (created_at),
  CONSTRAINT fk_hm5_runs_source FOREIGN KEY (source_id) REFERENCES hm5_sources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS hm5_update_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_uuid CHAR(36) NOT NULL UNIQUE,
  trigger_type VARCHAR(30) NOT NULL,
  origin VARCHAR(80) NOT NULL,
  lane TINYINT UNSIGNED NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'running',
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  duration_ms INT NOT NULL DEFAULT 0,
  sources_due_before INT NOT NULL DEFAULT 0,
  sources_attempted INT NOT NULL DEFAULT 0,
  sources_succeeded INT NOT NULL DEFAULT 0,
  sources_failed INT NOT NULL DEFAULT 0,
  sources_due_after INT NOT NULL DEFAULT 0,
  last_data_update_at DATETIME NULL,
  message VARCHAR(1000) NULL,
  context_json JSON NULL,
  summary_json JSON NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_hm5_update_runs_started (started_at),
  INDEX idx_hm5_update_runs_trigger (trigger_type,started_at),
  INDEX idx_hm5_update_runs_status (status,started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_update_steps (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_uuid CHAR(36) NOT NULL,
  step_no INT NOT NULL,
  step_code VARCHAR(64) NOT NULL,
  step_name VARCHAR(140) NOT NULL,
  status VARCHAR(20) NOT NULL,
  duration_ms INT NOT NULL DEFAULT 0,
  message VARCHAR(1000) NULL,
  context_json JSON NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_hm5_update_steps_run (run_uuid,step_no,id),
  INDEX idx_hm5_update_steps_created (created_at),
  INDEX idx_hm5_update_steps_status (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_page_refresh_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_uuid CHAR(36) NOT NULL UNIQUE,
  path VARCHAR(255) NOT NULL,
  page_type VARCHAR(40) NOT NULL DEFAULT 'public',
  country_code CHAR(2) NULL,
  asset VARCHAR(20) NULL,
  purity VARCHAR(20) NULL,
  refresh_reason VARCHAR(40) NOT NULL DEFAULT 'ajax',
  status VARCHAR(20) NOT NULL DEFAULT 'success',
  revision_before VARCHAR(64) NULL,
  revision_after VARCHAR(64) NULL,
  chart_revision_before VARCHAR(64) NULL,
  chart_revision_after VARCHAR(64) NULL,
  duration_ms INT NOT NULL DEFAULT 0,
  data_updated_at DATETIME NULL,
  message VARCHAR(1000) NULL,
  context_json JSON NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_hm5_page_refresh_created (created_at),
  INDEX idx_hm5_page_refresh_page (page_type,country_code,asset,created_at),
  INDEX idx_hm5_page_refresh_status (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_quotes_current (
  source_id INT UNSIGNED NOT NULL,
  country_code CHAR(2) NOT NULL,
  asset VARCHAR(20) NOT NULL,
  purity VARCHAR(20) NOT NULL,
  currency CHAR(3) NOT NULL,
  unit VARCHAR(20) NOT NULL DEFAULT 'gram',
  sell DECIMAL(20,6) NULL,
  buy DECIMAL(20,6) NULL,
  mid DECIMAL(20,6) NULL,
  change_value DECIMAL(20,6) NULL,
  change_percent DECIMAL(12,6) NULL,
  source_timestamp DATETIME NULL,
  fetched_at DATETIME NOT NULL,
  meta_json JSON NULL,
  PRIMARY KEY (source_id,country_code,asset,purity),
  INDEX idx_hm5_quotes_market (country_code,asset,purity,fetched_at),
  CONSTRAINT fk_hm5_quotes_source FOREIGN KEY (source_id) REFERENCES hm5_sources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_fx_current (
  source_id INT UNSIGNED NOT NULL,
  base_currency CHAR(3) NOT NULL,
  quote_currency CHAR(3) NOT NULL,
  buy DECIMAL(20,8) NULL,
  sell DECIMAL(20,8) NULL,
  mid DECIMAL(20,8) NOT NULL,
  source_timestamp DATETIME NULL,
  fetched_at DATETIME NOT NULL,
  meta_json JSON NULL,
  PRIMARY KEY (source_id,base_currency,quote_currency),
  INDEX idx_hm5_fx_pair (base_currency,quote_currency,fetched_at),
  CONSTRAINT fk_hm5_fx_source FOREIGN KEY (source_id) REFERENCES hm5_sources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_market_current (
  country_code CHAR(2) NOT NULL,
  asset VARCHAR(20) NOT NULL,
  purity VARCHAR(20) NOT NULL,
  currency CHAR(3) NOT NULL,
  sell DECIMAL(20,6) NOT NULL,
  buy DECIMAL(20,6) NULL,
  mid DECIMAL(20,6) NOT NULL,
  previous_close DECIMAL(20,6) NULL,
  change_value DECIMAL(20,6) NULL,
  change_percent DECIMAL(12,6) NULL,
  high_24h DECIMAL(20,6) NULL,
  low_24h DECIMAL(20,6) NULL,
  source_count INT NOT NULL DEFAULT 0,
  confidence DECIMAL(6,3) NOT NULL DEFAULT 0,
  basis ENUM('local_consensus','global_reference','theoretical','global_theoretical_fallback') NOT NULL DEFAULT 'local_consensus',
  revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY(country_code,asset,purity),
  INDEX idx_hm5_market_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_candles (
  country_code CHAR(2) NOT NULL,
  asset VARCHAR(20) NOT NULL,
  purity VARCHAR(20) NOT NULL,
  period_start DATETIME NOT NULL,
  open DECIMAL(20,6) NOT NULL,
  high DECIMAL(20,6) NOT NULL,
  low DECIMAL(20,6) NOT NULL,
  close DECIMAL(20,6) NOT NULL,
  source_count INT NOT NULL DEFAULT 0,
  confidence DECIMAL(6,3) NOT NULL DEFAULT 0,
  samples INT NOT NULL DEFAULT 1,
  basis VARCHAR(40) NOT NULL DEFAULT 'live_market',
  is_derived TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY(country_code,asset,purity,period_start),
  INDEX idx_hm5_candles_range (country_code,asset,purity,period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_indicators_current (
  country_code CHAR(2) NOT NULL,
  asset VARCHAR(20) NOT NULL,
  purity VARCHAR(20) NOT NULL,
  sample_count INT NOT NULL DEFAULT 0,
  sma20 DECIMAL(20,6) NULL,
  ema20 DECIMAL(20,6) NULL,
  ema50 DECIMAL(20,6) NULL,
  rsi14 DECIMAL(10,4) NULL,
  atr14 DECIMAL(20,6) NULL,
  momentum_15m DECIMAL(12,6) NULL,
  momentum_60m DECIMAL(12,6) NULL,
  volatility DECIMAL(12,6) NULL,
  trend_score DECIMAL(10,6) NULL,
  direction ENUM('strong_up','up','sideways','down','strong_down','warming') NOT NULL DEFAULT 'warming',
  confidence DECIMAL(6,3) NOT NULL DEFAULT 0,
  forecast_15m_pct DECIMAL(12,6) NULL,
  forecast_60m_pct DECIMAL(12,6) NULL,
  forecast_240m_pct DECIMAL(12,6) NULL,
  forecast_low_pct DECIMAL(12,6) NULL,
  forecast_high_pct DECIMAL(12,6) NULL,
  model_version VARCHAR(40) NOT NULL DEFAULT 'hm5-regression-ewma-v1',
  updated_at DATETIME NOT NULL,
  PRIMARY KEY(country_code,asset,purity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_global_series (
  asset VARCHAR(20) NOT NULL,
  period_start DATETIME NOT NULL,
  price_usd_oz DECIMAL(20,6) NOT NULL,
  source_code VARCHAR(80) NOT NULL,
  PRIMARY KEY(asset,period_start),
  INDEX idx_hm5_global_series (asset,period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES ('schema_version','5.6.0',NOW())
ON DUPLICATE KEY UPDATE meta_value='5.6.0',updated_at=NOW();
INSERT IGNORE INTO hm5_meta(meta_key,meta_value,updated_at) VALUES ('market_revision','1',NOW()),('chart_revision','1',NOW()),('collector_gate','1',NOW());

INSERT INTO hm5_sources(code,name_ar,name_en,adapter,source_url,market_scope,country_code,asset,weight,priority,refresh_seconds,timeout_seconds,is_enabled,status,next_due_at,created_at,updated_at) VALUES
('liveprice_eg','LivePriceOfGold — مصر','LivePriceOfGold — Egypt','liveprice_eg','https://www.livepriceofgold.com/egypt-gold-price.html','mixed','EG','gold',1.10,10,90,12,1,'new',NOW(),NOW(),NOW()),
('isagha_eg','آي صاغة — مصر','iSagha — Egypt','isagha_country','https://market.isagha.com/prices/eg','mixed','EG',NULL,1.35,1,90,12,1,'new',NOW(),NOW(),NOW()),
('edahab_eg','eDahab — مصر','eDahab — Egypt','edahab_eg','https://www.edahabapp.com/','mixed','EG','gold',0.70,20,90,12,1,'new',NOW(),NOW(),NOW()),
('gold_price_live_eg','Gold Price Live — مصر','Gold Price Live — Egypt','gold_price_live_eg','https://gold-price-live.com/gold','mixed','EG','gold',0.70,22,90,12,1,'new',NOW(),NOW(),NOW()),
('banklive_eg','BankLive — مصر','BankLive — Egypt','banklive_eg','https://banklive.net/ar/gold-price-today-in-egypt','mixed','EG','gold',0.70,24,90,12,1,'new',NOW(),NOW(),NOW()),
('xaus_global','XAUS — الذهب والفضة العالمي','XAUS — Global Gold & Silver','xaus_global','https://xaus.com/api/v1/spot?currency=EGP&unit=oz&compact=1','global',NULL,NULL,1.40,5,60,12,1,'new',NOW(),NOW(),NOW()),
('netdania_gold','NetDania — الذهب العالمي','NetDania — Global Gold','netdania_gold','https://www.netdania.com/Products/FullQuote/FullQuote.aspx?d=netdania_forex_lf&ext=false&provider=netdania_fxa&symbol=XAUUSD','global',NULL,'gold',0.85,15,60,12,1,'new',NOW(),NOW(),NOW()),
('yahoo_usd_egp','Yahoo Finance — USD/EGP','Yahoo Finance — USD/EGP','yahoo_usd_egp','https://query1.finance.yahoo.com/v8/finance/chart/USDEGP=X?interval=1m&range=1d','fx','EG',NULL,0.80,30,300,12,1,'new',NOW(),NOW(),NOW())
ON DUPLICATE KEY UPDATE name_ar=VALUES(name_ar),name_en=VALUES(name_en),adapter=VALUES(adapter),source_url=VALUES(source_url),weight=VALUES(weight),priority=VALUES(priority);
INSERT INTO hm5_sources(code,name_ar,name_en,adapter,source_url,market_scope,country_code,asset,weight,priority,refresh_seconds,timeout_seconds,is_enabled,status,next_due_at,created_at,updated_at) VALUES
('xaus_intraday','XAUS — تاريخ لحظي 24 ساعة','XAUS — 24h Intraday History','xaus_intraday','https://xaus.com/api/v1/intraday?symbol=xau&hours=24','global',NULL,'gold',0.00,60,1800,10,1,'new',NOW(),NOW(),NOW())
ON DUPLICATE KEY UPDATE name_ar=VALUES(name_ar),name_en=VALUES(name_en);


CREATE TABLE IF NOT EXISTS hm5_analytics_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_hash CHAR(64) NOT NULL,
  path VARCHAR(255) NOT NULL,
  referrer_host VARCHAR(190) NULL,
  traffic_source VARCHAR(80) NULL,
  locale CHAR(2) NULL,
  country_code CHAR(2) NULL,
  asset VARCHAR(20) NULL,
  device_type VARCHAR(30) NULL,
  browser VARCHAR(60) NULL,
  os VARCHAR(60) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_hm5_analytics_created (created_at),
  INDEX idx_hm5_analytics_active (visitor_hash,created_at),
  INDEX idx_hm5_analytics_path (path,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO hm5_sources(code,name_ar,name_en,adapter,source_url,market_scope,country_code,asset,weight,priority,refresh_seconds,timeout_seconds,is_enabled,status,next_due_at,created_at,updated_at) VALUES
('metals_dev_daily','Metals.dev — مرجع عالمي يومي','Metals.dev — Daily Global Reference','metals_dev_daily','https://api.metals.dev/v1/latest','global',NULL,NULL,1.35,7,86400,12,1,'new',NOW(),NOW(),NOW())
ON DUPLICATE KEY UPDATE name_ar=VALUES(name_ar),name_en=VALUES(name_en),source_url=VALUES(source_url);


CREATE TABLE IF NOT EXISTS hm5_settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hm5_seo_pages (
  route_key VARCHAR(120) NOT NULL,
  locale CHAR(2) NOT NULL,
  mode ENUM('auto','manual') NOT NULL DEFAULT 'auto',
  title VARCHAR(255) NULL,
  description VARCHAR(700) NULL,
  canonical_url VARCHAR(700) NULL,
  robots VARCHAR(100) NULL,
  og_title VARCHAR(255) NULL,
  og_description VARCHAR(700) NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY(route_key,locale)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hm5_settings(setting_key,setting_value,updated_at) VALUES
('seo_auto_enabled','1',NOW()),('seo_organization_name','HA Egypt',NOW()),('seo_site_name_ar','مركز ذكاء المعادن الثمينة',NOW()),('seo_site_name_en','Precious Metals Intelligence Center',NOW());

INSERT INTO hm5_sources(code,name_ar,name_en,adapter,source_url,market_scope,country_code,asset,weight,priority,refresh_seconds,timeout_seconds,is_enabled,status,next_due_at,created_at,updated_at) VALUES
('liveprice_eg_silver','LivePriceOfGold — فضة مصر','LivePriceOfGold — Egypt Silver','liveprice_country_silver','https://www.livepriceofgold.com/silver-price/egypt.html','mixed','EG','silver',1.05,11,90,12,1,'new',NOW(),NOW(),NOW()),
('liveprice_ae_gold','LivePriceOfGold — ذهب الإمارات','LivePriceOfGold — UAE Gold','liveprice_country_gold','https://www.livepriceofgold.com/uae-gold-price.html','mixed','AE','gold',1.20,10,90,12,1,'new',NOW(),NOW(),NOW()),
('liveprice_ae_silver','LivePriceOfGold — فضة الإمارات','LivePriceOfGold — UAE Silver','liveprice_country_silver','https://www.livepriceofgold.com/silver-price/uae.html','mixed','AE','silver',1.10,11,90,12,1,'new',NOW(),NOW(),NOW()),
('liveprice_sa_gold','LivePriceOfGold — ذهب السعودية','LivePriceOfGold — Saudi Gold','liveprice_country_gold','https://www.livepriceofgold.com/saudi-arabia-gold-price.html','mixed','SA','gold',1.20,10,90,12,1,'new',NOW(),NOW(),NOW()),
('liveprice_sa_silver','LivePriceOfGold — فضة السعودية','LivePriceOfGold — Saudi Silver','liveprice_country_silver','https://www.livepriceofgold.com/silver-price/saudi-arabia.html','mixed','SA','silver',1.10,11,90,12,1,'new',NOW(),NOW(),NOW()),
('liveprice_us_gold','LivePriceOfGold — ذهب أمريكا','LivePriceOfGold — US Gold','liveprice_country_gold','https://www.livepriceofgold.com/us-gold-price.html','mixed','US','gold',1.20,10,90,12,1,'new',NOW(),NOW(),NOW()),
('liveprice_us_silver','LivePriceOfGold — فضة أمريكا','LivePriceOfGold — US Silver','liveprice_country_silver','https://www.livepriceofgold.com/usa-silver-price.html','mixed','US','silver',1.10,11,90,12,1,'new',NOW(),NOW(),NOW()),
('yahoo_usd_aed','Yahoo Finance — USD/AED','Yahoo Finance — USD/AED','yahoo_fx_generic','https://query1.finance.yahoo.com/v8/finance/chart/USDAED=X?interval=1m&range=1d','fx','AE',NULL,0.80,31,300,12,1,'new',NOW(),NOW(),NOW()),
('yahoo_usd_sar','Yahoo Finance — USD/SAR','Yahoo Finance — USD/SAR','yahoo_fx_generic','https://query1.finance.yahoo.com/v8/finance/chart/USDSAR=X?interval=1m&range=1d','fx','SA',NULL,0.80,32,300,12,1,'new',NOW(),NOW(),NOW())
ON DUPLICATE KEY UPDATE name_ar=VALUES(name_ar),name_en=VALUES(name_en),source_url=VALUES(source_url),adapter=VALUES(adapter),country_code=VALUES(country_code),asset=VALUES(asset);

-- 5.3 recovery sources: high-reliability local, global and FX fallbacks for every supported country.
INSERT INTO hm5_sources(code,name_ar,name_en,adapter,source_url,market_scope,country_code,asset,weight,priority,refresh_seconds,timeout_seconds,is_enabled,status,next_due_at,created_at,updated_at) VALUES
('zahabprice_eg_gold','ذهب برايس — ذهب مصر','ZahabPrice — Egypt Gold','zahabprice_country','https://www.zahabprice.com/ar-eg','local','EG','gold',1.20,2,90,10,1,'new',NOW(),NOW(),NOW()),
('zahabprice_eg_silver','ذهب برايس — فضة مصر','ZahabPrice — Egypt Silver','zahabprice_country','https://www.zahabprice.com/ar-eg/silver','local','EG','silver',1.15,3,90,10,1,'new',NOW(),NOW(),NOW()),
('isagha_ae','آي صاغة — الإمارات','iSagha — UAE','isagha_country','https://market.isagha.com/prices/uae','mixed','AE',NULL,1.35,1,90,10,1,'new',NOW(),NOW(),NOW()),
('zahabprice_ae_gold','ذهب برايس — ذهب الإمارات','ZahabPrice — UAE Gold','zahabprice_country','https://www.zahabprice.com/ar-ae','local','AE','gold',1.20,2,90,10,1,'new',NOW(),NOW(),NOW()),
('zahabprice_ae_silver','ذهب برايس — فضة الإمارات','ZahabPrice — UAE Silver','zahabprice_country','https://www.zahabprice.com/ar-ae/silver','local','AE','silver',1.15,3,90,10,1,'new',NOW(),NOW(),NOW()),
('masarif_ae_gold','Masarif — ذهب الإمارات','Masarif — UAE Gold','masarif_uae','https://masarif.ae/gold-rate-uae','local','AE','gold',1.25,4,90,10,1,'new',NOW(),NOW(),NOW()),
('isagha_sa','آي صاغة — السعودية','iSagha — Saudi Arabia','isagha_country','https://market.isagha.com/prices/ksa','mixed','SA',NULL,1.35,1,90,10,1,'new',NOW(),NOW(),NOW()),
('zahabprice_sa_gold','ذهب برايس — ذهب السعودية','ZahabPrice — Saudi Gold','zahabprice_country','https://www.zahabprice.com/ar-sa','local','SA','gold',1.20,2,90,10,1,'new',NOW(),NOW(),NOW()),
('zahabprice_sa_silver','ذهب برايس — فضة السعودية','ZahabPrice — Saudi Silver','zahabprice_country','https://www.zahabprice.com/ar-sa/silver','local','SA','silver',1.15,3,90,10,1,'new',NOW(),NOW(),NOW()),
('goldpricesaudi_gold','GoldPriceSaudi — الذهب','GoldPriceSaudi — Gold','gold_price_saudi','https://www.goldpricesaudi.com/en/','local','SA','gold',0.95,5,90,10,1,'new',NOW(),NOW(),NOW()),
('goldpricesaudi_silver','GoldPriceSaudi — الفضة','GoldPriceSaudi — Silver','gold_price_saudi','https://www.goldpricesaudi.com/en/silver-price/','local','SA','silver',0.90,6,90,10,1,'new',NOW(),NOW(),NOW()),
('zahabprice_us_gold','ذهب برايس — ذهب أمريكا','ZahabPrice — US Gold','zahabprice_country','https://www.zahabprice.com/ar-us','local','US','gold',1.25,1,90,10,1,'new',NOW(),NOW(),NOW()),
('zahabprice_us_silver','ذهب برايس — فضة أمريكا','ZahabPrice — US Silver','zahabprice_country','https://www.zahabprice.com/ar-us/silver','local','US','silver',1.20,2,90,10,1,'new',NOW(),NOW(),NOW()),
('gold_api_com_gold','Gold-API.com — الذهب العالمي','Gold-API.com — Global Gold','gold_api_com','https://api.gold-api.com/price/XAU','global',NULL,'gold',1.30,2,60,8,1,'new',NOW(),NOW(),NOW()),
('gold_api_com_silver','Gold-API.com — الفضة العالمية','Gold-API.com — Global Silver','gold_api_com','https://api.gold-api.com/price/XAG','global',NULL,'silver',1.30,3,60,8,1,'new',NOW(),NOW(),NOW()),
('open_er_usd_egp','ExchangeRate-API — USD/EGP','ExchangeRate-API — USD/EGP','open_er_fx','https://open.er-api.com/v6/latest/USD','fx','EG',NULL,1.00,10,300,8,1,'new',NOW(),NOW(),NOW()),
('open_er_usd_aed','ExchangeRate-API — USD/AED','ExchangeRate-API — USD/AED','open_er_fx','https://open.er-api.com/v6/latest/USD','fx','AE',NULL,1.00,10,300,8,1,'new',NOW(),NOW(),NOW()),
('open_er_usd_sar','ExchangeRate-API — USD/SAR','ExchangeRate-API — USD/SAR','open_er_fx','https://open.er-api.com/v6/latest/USD','fx','SA',NULL,1.00,10,300,8,1,'new',NOW(),NOW(),NOW())
ON DUPLICATE KEY UPDATE name_ar=VALUES(name_ar),name_en=VALUES(name_en),adapter=VALUES(adapter),source_url=VALUES(source_url),market_scope=VALUES(market_scope),country_code=VALUES(country_code),asset=VALUES(asset),weight=VALUES(weight),priority=VALUES(priority),refresh_seconds=VALUES(refresh_seconds),timeout_seconds=VALUES(timeout_seconds);

-- Repair functional fields of key old rows on upgrade without touching their enabled/deleted state.
UPDATE hm5_sources SET adapter='isagha_country',source_url='https://market.isagha.com/prices/eg',weight=1.35,priority=1 WHERE code='isagha_eg';


-- 5.3 functional-parity source catalog restored from the complete 4.0.2 service inventory.
-- These rows add breadth without changing the new HM5 storage/collector architecture.
INSERT INTO hm5_sources(code,name_ar,name_en,adapter,source_url,market_scope,country_code,asset,weight,priority,refresh_seconds,timeout_seconds,is_enabled,status,next_due_at,created_at,updated_at) VALUES
('cbe_usd_egp','البنك المركزي المصري — USD/EGP','Central Bank of Egypt — USD/EGP','cbe_fx','https://www.cbe.org.eg/en/economic-research/statistics/cbe-exchange-rates','fx','EG',NULL,1.40,5,300,10,1,'new',NOW(),NOW(),NOW()),
('igold_ae_gold','iGold — ذهب دبي','iGold — Dubai Gold','igold_ae','https://igold.ae/gold-rate/','local','AE','gold',1.10,6,90,10,1,'new',NOW(),NOW(),NOW()),
('igold_ae_silver','iGold — فضة دبي','iGold — Dubai Silver','igold_ae','https://igold.ae/gold-rate/','local','AE','silver',0.85,9,120,10,1,'new',NOW(),NOW(),NOW()),
('gulfnews_ae_gold','Gulf News — ذهب الإمارات','Gulf News — UAE Gold','gulfnews_ae','https://gulfnews.com/gold-forex','local','AE','gold',1.00,7,120,10,1,'new',NOW(),NOW(),NOW()),
('paisabazaar_ae_gold','PaisaBazaar — ذهب الإمارات','PaisaBazaar — UAE Gold','paisabazaar_ae','https://www.paisabazaar.ae/gold-rate/','local','AE','gold',0.90,8,120,10,1,'new',NOW(),NOW(),NOW()),
('kitco_us_gold','Kitco — الذهب الولايات المتحدة','Kitco — US Gold','kitco','https://www.kitco.com/charts/gold','local','US','gold',1.20,3,60,10,1,'new',NOW(),NOW(),NOW()),
('kitco_us_silver','Kitco — الفضة الولايات المتحدة','Kitco — US Silver','kitco','https://www.kitco.com/charts/silver','local','US','silver',1.20,3,60,10,1,'new',NOW(),NOW(),NOW()),
('monex_us_gold','Monex — الذهب الولايات المتحدة','Monex — US Gold','monex','https://www.monex.com/gold-prices/','local','US','gold',1.00,4,60,10,1,'new',NOW(),NOW(),NOW()),
('monex_us_silver','Monex — الفضة الولايات المتحدة','Monex — US Silver','monex','https://www.monex.com/silver-prices/','local','US','silver',1.00,4,60,10,1,'new',NOW(),NOW(),NOW()),
('apmex_us_gold','APMEX — الذهب الولايات المتحدة','APMEX — US Gold','apmex','https://www.apmex.com/gold-price','local','US','gold',0.95,5,60,10,1,'new',NOW(),NOW(),NOW()),
('apmex_us_silver','APMEX — الفضة الولايات المتحدة','APMEX — US Silver','apmex','https://www.apmex.com/silver-price','local','US','silver',0.95,5,60,10,1,'new',NOW(),NOW(),NOW()),
('jmbullion_us_gold','JM Bullion — الذهب الولايات المتحدة','JM Bullion — US Gold','jmbullion','https://www.jmbullion.com/charts/gold-price/','local','US','gold',0.90,6,60,10,1,'new',NOW(),NOW(),NOW()),
('jmbullion_us_silver','JM Bullion — الفضة الولايات المتحدة','JM Bullion — US Silver','jmbullion','https://www.jmbullion.com/charts/silver-price/','local','US','silver',0.90,6,60,10,1,'new',NOW(),NOW(),NOW()),
('yahoo_gold','Yahoo Finance — الذهب الآجل الاحتياطي','Yahoo Finance — Gold Futures Fallback','yahoo_metals','https://query1.finance.yahoo.com/v8/finance/chart/GC=F','global',NULL,'gold',0.45,80,300,10,1,'new',NOW(),NOW(),NOW()),
('yahoo_silver','Yahoo Finance — الفضة الآجلة الاحتياطية','Yahoo Finance — Silver Futures Fallback','yahoo_metals','https://query1.finance.yahoo.com/v8/finance/chart/SI=F','global',NULL,'silver',0.45,80,300,10,1,'new',NOW(),NOW(),NOW()),
('goldapi_gold','GoldAPI.io — الذهب','GoldAPI.io — Gold','goldapi_io','https://www.goldapi.io/api/XAU/USD','global',NULL,'gold',1.10,20,60,10,1,'new',NOW(),NOW(),NOW()),
('goldapi_silver','GoldAPI.io — الفضة','GoldAPI.io — Silver','goldapi_io','https://www.goldapi.io/api/XAG/USD','global',NULL,'silver',1.10,20,60,10,1,'new',NOW(),NOW(),NOW()),
('metals_dev_lbma','LBMA عبر Metals.dev','LBMA via Metals.dev','metals_dev_lbma','https://api.metals.dev/v1/metal/authority','global',NULL,NULL,1.50,90,86400,12,1,'new',NOW(),NOW(),NOW())
ON DUPLICATE KEY UPDATE name_ar=VALUES(name_ar),name_en=VALUES(name_en),adapter=VALUES(adapter),source_url=VALUES(source_url),market_scope=VALUES(market_scope),country_code=VALUES(country_code),asset=VALUES(asset),weight=VALUES(weight),priority=VALUES(priority),refresh_seconds=VALUES(refresh_seconds),timeout_seconds=VALUES(timeout_seconds);


-- 5.5.3 explicit source price classification. This is intentionally separate from market_scope.
UPDATE hm5_sources SET price_category=CASE
  WHEN code='cbe_usd_egp' THEN 'currency_official'
  WHEN market_scope='fx' THEN 'currency_market'
  WHEN market_scope='global' THEN 'metal_global'
  WHEN market_scope='local' THEN 'metal_local'
  ELSE 'mixed'
END WHERE price_category IS NULL OR price_category='' OR price_category='metal_local';
UPDATE hm5_sources SET price_category='currency_official' WHERE code='cbe_usd_egp';
UPDATE hm5_sources SET price_category='currency_market' WHERE market_scope='fx' AND code<>'cbe_usd_egp';

-- Advertising / booking tables introduced in v5.7.0.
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

-- v5.8: query-derived SEO optimization. Compatible with previous schemas.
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
('seo_intelligence_enabled','1',NOW()),('seo_gsc_auto_sync','0',NOW()),('media_image_quality','80',NOW());
