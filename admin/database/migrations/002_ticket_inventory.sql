ALTER TABLE event_tickets
  ADD COLUMN IF NOT EXISTS quantity_total INT UNSIGNED NOT NULL DEFAULT 100,
  ADD COLUMN IF NOT EXISTS quantity_sold INT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE events
  ADD COLUMN IF NOT EXISTS ticket_sales_start_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS ticket_sales_end_at DATETIME NULL;

UPDATE events
SET ticket_sales_start_at = COALESCE(ticket_sales_start_at, CURRENT_TIMESTAMP),
    ticket_sales_end_at = COALESCE(ticket_sales_end_at, starts_at);

ALTER TABLE events
  MODIFY COLUMN ticket_sales_start_at DATETIME NOT NULL,
  MODIFY COLUMN ticket_sales_end_at DATETIME NOT NULL;
