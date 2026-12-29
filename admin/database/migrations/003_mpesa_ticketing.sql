ALTER TABLE event_tickets
  ADD COLUMN IF NOT EXISTS quantity_reserved INT UNSIGNED NOT NULL DEFAULT 0 AFTER quantity_sold;

CREATE TABLE IF NOT EXISTS purchases (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_reference CHAR(24) NOT NULL,
  client_request_id CHAR(36) NOT NULL,
  browser_session_hash CHAR(64) NOT NULL,
  event_id BIGINT UNSIGNED NOT NULL,
  customer_name VARCHAR(120) NOT NULL,
  customer_email VARCHAR(254) NOT NULL,
  customer_phone VARCHAR(12) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'KES',
  status ENUM('initiating','pending','unknown','paid_waiting_receipt','paid','failed') NOT NULL DEFAULT 'initiating',
  merchant_request_id VARCHAR(80) DEFAULT NULL,
  checkout_request_id VARCHAR(80) DEFAULT NULL,
  mpesa_receipt VARCHAR(32) DEFAULT NULL,
  result_code VARCHAR(20) DEFAULT NULL,
  result_description VARCHAR(255) DEFAULT NULL,
  callback_received_at DATETIME DEFAULT NULL,
  last_status_check_at DATETIME DEFAULT NULL,
  paid_at DATETIME DEFAULT NULL,
  email_status ENUM('queued','sending','sent','failed') NOT NULL DEFAULT 'queued',
  email_sent_at DATETIME DEFAULT NULL,
  email_attempted_at DATETIME DEFAULT NULL,
  email_error VARCHAR(500) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY purchases_public_reference_unique (public_reference),
  UNIQUE KEY purchases_client_request_unique (client_request_id),
  UNIQUE KEY purchases_checkout_request_unique (checkout_request_id),
  UNIQUE KEY purchases_mpesa_receipt_unique (mpesa_receipt),
  KEY purchases_event_status (event_id, status),
  CONSTRAINT purchases_event_fk FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

ALTER TABLE purchases ADD COLUMN IF NOT EXISTS customer_name VARCHAR(120) NOT NULL DEFAULT '' AFTER event_id;

CREATE TABLE IF NOT EXISTS purchase_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  purchase_id BIGINT UNSIGNED NOT NULL,
  event_ticket_id BIGINT UNSIGNED NOT NULL,
  ticket_name VARCHAR(100) NOT NULL,
  quantity SMALLINT UNSIGNED NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY purchase_items_ticket_unique (purchase_id, event_ticket_id),
  CONSTRAINT purchase_items_purchase_fk FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
  CONSTRAINT purchase_items_event_ticket_fk FOREIGN KEY (event_ticket_id) REFERENCES event_tickets(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS issued_tickets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  purchase_item_id BIGINT UNSIGNED NOT NULL,
  event_id BIGINT UNSIGNED NOT NULL,
  event_ticket_id BIGINT UNSIGNED NOT NULL,
  ticket_code CHAR(26) NOT NULL,
  event_title VARCHAR(180) NOT NULL,
  ticket_name VARCHAR(100) NOT NULL,
  ticket_holder_name VARCHAR(120) NOT NULL,
  event_starts_at DATETIME NOT NULL,
  mpesa_receipt VARCHAR(32) NOT NULL,
  purchased_at DATETIME NOT NULL,
  qr_payload TEXT NOT NULL,
  status ENUM('valid','redeemed','void') NOT NULL DEFAULT 'valid',
  redeemed_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY issued_tickets_code_unique (ticket_code),
  KEY issued_tickets_purchase_item (purchase_item_id),
  KEY issued_tickets_event_status (event_id, status),
  CONSTRAINT issued_tickets_purchase_item_fk FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id) ON DELETE RESTRICT,
  CONSTRAINT issued_tickets_event_fk FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE RESTRICT,
  CONSTRAINT issued_tickets_event_ticket_fk FOREIGN KEY (event_ticket_id) REFERENCES event_tickets(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

ALTER TABLE issued_tickets ADD COLUMN IF NOT EXISTS ticket_holder_name VARCHAR(120) NOT NULL DEFAULT '' AFTER ticket_name;

CREATE TABLE IF NOT EXISTS mpesa_callback_inbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  checkout_request_id VARCHAR(80) NOT NULL,
  payload JSON NOT NULL,
  payload_sha256 CHAR(64) NOT NULL,
  handled_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY mpesa_callback_payload_unique (payload_sha256),
  KEY mpesa_callback_checkout (checkout_request_id, handled_at)
) ENGINE=InnoDB;
