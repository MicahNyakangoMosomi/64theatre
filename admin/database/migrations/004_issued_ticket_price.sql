ALTER TABLE issued_tickets
  ADD COLUMN IF NOT EXISTS unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER ticket_name;

UPDATE issued_tickets AS issued
JOIN purchase_items AS item ON item.id = issued.purchase_item_id
SET issued.unit_price = item.unit_price
WHERE issued.unit_price = 0.00;
