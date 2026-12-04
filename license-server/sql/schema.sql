-- TST MCP license server schema (MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4).
-- Import once: mysql -u USER -p DBNAME < sql/schema.sql   (or phpMyAdmin > Import)

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS licenses (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  license_key    CHAR(18)     NOT NULL,                 -- TST-XXXX-XXXX-XXXX
  plan           ENUM('basic','standard','premium','custom') NOT NULL,
  site_limit     INT UNSIGNED NOT NULL,                 -- basic=1, standard=5, premium=25, custom=manual
  expiry_date    DATE         NULL,                     -- NULL = never expires; valid through this day (UTC)
  status         ENUM('pending','active','suspended','expired') NOT NULL DEFAULT 'pending',
  customer_name  VARCHAR(190) NOT NULL DEFAULT '',
  customer_email VARCHAR(190) NOT NULL DEFAULT '',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_license_key (license_key),
  KEY idx_customer_email (customer_email),
  KEY idx_status_expiry (status, expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activations (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  license_id    INT UNSIGNED NOT NULL,
  domain        VARCHAR(253) NOT NULL,                  -- normalised host, e.g. example.com
  is_dev        TINYINT(1)   NOT NULL DEFAULT 0,        -- 1 = localhost/*.test/*.local/staging./dev. (not counted)
  activated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_check_at DATETIME     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_license_domain (license_id, domain),
  KEY idx_last_check (last_check_at),
  CONSTRAINT fk_activations_license FOREIGN KEY (license_id) REFERENCES licenses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  license_id  INT UNSIGNED NOT NULL,
  method      VARCHAR(50)  NOT NULL,                    -- e.g. bank, jazzcash, easypaisa, paypal
  proof_note  TEXT         NULL,                        -- transaction id / reference / notes
  status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_license (license_id),
  KEY idx_status (status),
  CONSTRAINT fk_payments_license FOREIGN KEY (license_id) REFERENCES licenses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-IP request counter for the public API (one row per IP hash, reset every minute).
CREATE TABLE IF NOT EXISTS rate_limits (
  ip_hash      CHAR(64)     NOT NULL,
  window_start DATETIME     NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (ip_hash),
  KEY idx_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;
