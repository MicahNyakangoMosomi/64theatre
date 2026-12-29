-- Migration 006: Event revenue tracking ledger, admin accountability, and audit logs.

ALTER TABLE admins
  ADD COLUMN IF NOT EXISTS name VARCHAR(120) NOT NULL DEFAULT '' AFTER id,
  ADD COLUMN IF NOT EXISTS created_by BIGINT UNSIGNED DEFAULT NULL AFTER password_hash;

ALTER TABLE events
  ADD COLUMN IF NOT EXISTS updated_by BIGINT UNSIGNED DEFAULT NULL AFTER created_by;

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
  CONSTRAINT revenue_ledger_purchase_fk FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
  CONSTRAINT revenue_ledger_event_fk FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Backfill existing paid purchases into event_revenue_ledger idempotently.
INSERT IGNORE INTO event_revenue_ledger
  (purchase_id, event_id, event_title, event_ticket_id, ticket_key, ticket_name, quantity, unit_price, revenue_amount, mpesa_receipt, recorded_at)
SELECT
  p.id,
  p.event_id,
  COALESCE(e.title, 'Unknown Event'),
  pi.event_ticket_id,
  COALESCE(et.ticket_key, ''),
  pi.ticket_name,
  pi.quantity,
  pi.unit_price,
  ROUND(pi.quantity * pi.unit_price, 2),
  COALESCE(p.mpesa_receipt, ''),
  COALESCE(p.paid_at, p.created_at)
FROM purchases p
JOIN purchase_items pi ON pi.purchase_id = p.id
LEFT JOIN events e ON e.id = p.event_id
LEFT JOIN event_tickets et ON et.id = pi.event_ticket_id
WHERE p.status = 'paid';
