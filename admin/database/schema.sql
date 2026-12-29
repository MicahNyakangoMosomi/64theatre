CREATE DATABASE IF NOT EXISTS hark_angel
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE hark_angel;

CREATE TABLE IF NOT EXISTS admins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY admins_email_unique (email)
) ENGINE=InnoDB;

-- Password hash generated with PHP password_hash(..., PASSWORD_DEFAULT).
INSERT INTO admins (email, password_hash)
VALUES ('felixmaati@harkangel.co.ke', '$2y$10$pW9/DhNPhIj0VRrTrEIGr.3xJ8RtfYFe4V0/4cYOfZqxIfdETekSu')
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
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY events_slug_unique (slug),
  KEY events_status_starts_at (status, starts_at),
  CONSTRAINT events_created_by_fk FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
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
