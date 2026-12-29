CREATE DATABASE IF NOT EXISTS hark_angel
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE hark_angel;

CREATE TABLE IF NOT EXISTS admins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL DEFAULT '',
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_by BIGINT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY admins_email_unique (email),
  CONSTRAINT admins_created_by_fk FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Password hash generated with PHP password_hash(..., PASSWORD_DEFAULT).
INSERT INTO admins (name, email, password_hash)
VALUES ('Felix Maati', 'felixmaati@harkangel.co.ke', '$2y$10$pW9/DhNPhIj0VRrTrEIGr.3xJ8RtfYFe4V0/4cYOfZqxIfdETekSu')
ON DUPLICATE KEY UPDATE email = VALUES(email);

CREATE TABLE IF NOT EXISTS events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(180) NOT NULL,
  title VARCHAR(180) NOT NULL,
  category VARCHAR(40) NOT NULL,
  subtitle VARCHAR(220) NOT NULL,
  description TEXT NOT NULL,
  organizer VARCHAR(180) NOT NULL DEFAULT 'Hark Angel Films',
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  ticket_sales_start_at DATETIME NOT NULL,
  ticket_sales_end_at DATETIME NOT NULL,
  venue VARCHAR(180) NOT NULL,
  address VARCHAR(255) NOT NULL,
  map_query VARCHAR(255) NOT NULL,
  thumbnail_path VARCHAR(500) DEFAULT NULL,
  status ENUM('active','archived') NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED DEFAULT NULL,
  updated_by BIGINT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY events_slug_unique (slug),
  KEY events_status_starts_at (status, starts_at),
  CONSTRAINT events_created_by_fk FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
  CONSTRAINT events_updated_by_fk FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS event_tickets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT UNSIGNED NOT NULL,
  ticket_key VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(220) NOT NULL DEFAULT '',
  price DECIMAL(10,2) NOT NULL,
  original_price DECIMAL(10,2) NOT NULL,
  discount_percent DECIMAL(5,2) DEFAULT NULL,
  badge VARCHAR(40) NOT NULL DEFAULT 'Available',
  max_quantity SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  quantity_total INT UNSIGNED NOT NULL DEFAULT 100,
  quantity_sold INT UNSIGNED NOT NULL DEFAULT 0,
  quantity_reserved INT UNSIGNED NOT NULL DEFAULT 0,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY event_tickets_key_unique (event_id, ticket_key),
  KEY event_tickets_sort (event_id, sort_order),
  CONSTRAINT event_tickets_event_fk FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id BIGINT UNSIGNED DEFAULT NULL,
  admin_name VARCHAR(120) NOT NULL DEFAULT '',
  admin_email VARCHAR(254) NOT NULL,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id BIGINT UNSIGNED DEFAULT NULL,
  entity_label VARCHAR(200) NOT NULL DEFAULT '',
  details TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY audit_admin_id (admin_id),
  KEY audit_entity (entity_type, entity_id),
  KEY audit_created_at (created_at),
  CONSTRAINT admin_audit_logs_admin_fk FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS event_revenue_ledger (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  purchase_id BIGINT UNSIGNED NOT NULL,
  event_id BIGINT UNSIGNED DEFAULT NULL,
  event_title VARCHAR(180) NOT NULL,
  event_ticket_id BIGINT UNSIGNED DEFAULT NULL,
  ticket_key VARCHAR(50) NOT NULL DEFAULT '',
  ticket_name VARCHAR(100) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  revenue_amount DECIMAL(12,2) NOT NULL,
  mpesa_receipt VARCHAR(32) NOT NULL DEFAULT '',
  recorded_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY revenue_ledger_purchase_ticket_unique (purchase_id, event_ticket_id),
  KEY revenue_ledger_event_recorded (event_id, recorded_at),
  KEY revenue_ledger_recorded_at (recorded_at),
  KEY revenue_ledger_ticket_name (ticket_name),
  CONSTRAINT revenue_ledger_event_fk FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS productions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(180) NOT NULL,
  category VARCHAR(80) NOT NULL,
  mark VARCHAR(6) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  note VARCHAR(180) NOT NULL DEFAULT '',
  video_url VARCHAR(500) DEFAULT NULL,
  thumbnail_path VARCHAR(500) DEFAULT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED DEFAULT NULL,
  updated_by BIGINT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY productions_status_sort (status, sort_order, id),
  CONSTRAINT productions_created_by_fk FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
  CONSTRAINT productions_updated_by_fk FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;
