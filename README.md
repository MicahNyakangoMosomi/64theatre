# Admin backend

The admin interface is served at `/hark-angel/admin/login.php`; successful sign in opens `/hark-angel/admin/admin-dashboard.php`. The user facing pages are `/hark-angel/index.php` and `/hark-angel/about.php`; their image and video assets are in `user/assets/`.

## Database setup

1. Start Apache and MySQL in XAMPP.
2. Import `admin/database/schema.sql` into MySQL. It creates the admin, event and ticket tables, and seeds the admin account with a PHP `password_hash()` hash.
   For an existing installation, apply `admin/database/migrations/002_ticket_inventory.sql` once to add the sales window and inventory columns.
3. Apply `admin/database/migrations/003_mpesa_ticketing.sql` to create payment, reservation, callback, and issued-ticket tables. It is safe to apply after the latest schema import.
4. Apply `admin/database/migrations/004_issued_ticket_price.sql` to store a price snapshot on every issued ticket.
5. Apply `admin/database/migrations/005_mpesa_access_token_cache.sql` to cache Daraja access tokens and avoid requesting a new OAuth token for each status poll.
6. Run `composer install` in the project root to install the QR, PDF, and SMTP mail packages.
7. Copy `.env.example` to `.env` and set your MySQL host, port, username, and password. The real `.env` file is ignored by Git. Environment variables with the same names can override values in `.env`.
8. Visit `/hark-angel/admin/login.php`.

The login uses PDO prepared statements and `password_verify()`. Successful sign in regenerates the session ID; admin routes require an authenticated session. From the admin sidebar, **Events** lists active events and lets the admin edit each event. **Add event** publishes an event with its details, thumbnail, and ticket types. Any ticket type can be selected; at least one is required. Student tickets use a percentage discount when Regular is selected, or a direct amount when it is not. Each ticket type has its own total stock, while each event has a shared ticket sales start and end time. The public page shows the event schedule, sales window, remaining quantity, and states such as coming soon, sales closed, or sold out. Uploaded thumbnails are saved under `user/assets/Thumbnail/`, and the database stores the relative image path. Replacing an uploaded thumbnail removes the old file after the event update succeeds; missing thumbnails use `user/assets/images/no-item-found.jpeg`.

The member page shows each ticket's remaining count only when 10% or less of that ticket type's capacity remains, and labels it as on sale, coming soon, sales closed, or sold out. When all ticket types are sold out, the event card also says “Sold out.” The admin dashboard and event list show recorded sold and available counts; active payment reservations are excluded from availability.

## M-Pesa ticket checkout

The member detail page has a **Buy tickets** action after ticket selection. It reserves stock in the database, sends a Daraja Lipa Na M-Pesa Online STK request, and follows the purchase by its durable reference. `payments/status.php` reconciles pending requests with Daraja, so a page refresh or a member losing their browser connection does not discard a submitted purchase. Callbacks are persisted idempotently, validated against the saved checkout, phone and amount, then convert reserved stock into sold stock and create one independent ticket for every paid admission. Each ticket stores its own random public code, event, ticket type, price, purchaser name, event date and signed QR payload containing the purchase reference, M-Pesa receipt and purchase time. Ticket emails say tickets can be shown on a phone or printed; the attachment has one ticket on each page.

Install/configure before enabling checkout:

- For local development, set `APP_ENV=development` and `MPESA_ENV=sandbox`. Add the sandbox consumer key, secret, shortcode and passkey from the Daraja app. Set `MPESA_SANDBOX_CALLBACK_URL` to the public HTTPS ngrok URL ending in `/hark-angel/payments/mpesa-callback.php`; update it whenever ngrok gives you a new URL.
- For production, deploy behind HTTPS, set both `APP_ENV=production` and `MPESA_ENV=production`, and fill only the `MPESA_PRODUCTION_*` values with the business’s approved live Daraja credentials and permanent public callback URL. Production values are kept separate from sandbox values. Daraja sends the STK result to the configured callback URL. [Safaricom’s Daraja portal](https://developer.safaricom.co.ke/apis/MpesaExpressSimulate) describes the STK request and callback flow; its [FAQ](https://developer.safaricom.co.ke/faqs) explains sandbox setup and production credentials.
- Generate a private random `HARK_APP_KEY` of at least 64 characters and keep it stable across deployments because it signs the QR payloads. Configure SMTP host, port, encryption, username, password and sender values so ticket PDFs can be delivered.
- Keep the background mail worker running with `php payments/worker.php`. It claims queued paid purchases, generates their PDFs and sends them without blocking the M-Pesa callback or browser status request. A database advisory lock prevents a second worker from duplicating delivery. Use a supervised service in production; the local XAMPP worker should be restarted after a machine reboot or changes to `.env`.
- STK Push accepts whole-shilling amounts. The server rejects a selected total containing cents instead of silently changing the amount.

Purchases whose provider callback is missing but whose status query confirms payment without returning a receipt remain reserved and are shown as **Paid waiting receipt** in **Admin → Purchases**. Verify that payment in the Safaricom business transaction record before entering its exact receipt and issuing tickets. Ambiguous STK network outcomes also retain the stock reservation until safely reconciled, to avoid overselling or accidentally charging a second time. Do not clear these reservations by hand without reconciling the corresponding M-Pesa transaction.

Inventory reservations use a conditional InnoDB update inside the order transaction, binding separate values for the repeated quantity and accepting the reservation only when one row was affected:

```sql
UPDATE event_tickets AS t
JOIN events AS e ON e.id = t.event_id
SET t.quantity_reserved = t.quantity_reserved + :reserve_quantity
WHERE t.id = :ticket_id
  AND t.quantity_sold + t.quantity_reserved + :check_quantity <= t.quantity_total
  AND CURRENT_TIMESTAMP BETWEEN e.ticket_sales_start_at AND e.ticket_sales_end_at;
```

Bind `reserve_quantity` and `check_quantity` to the same positive integer. A zero-row update means stock is insufficient or the sales window is closed; roll back the order transaction and report the current availability. The database row update serializes simultaneous reservations, preventing overselling. Keep the browser quantity selector as a display aid only; the database remains authoritative. Successful payment moves quantity from reserved to sold in one transaction, and definitive failed/cancelled callbacks release the reservation. Unknown outcomes are retained for reconciliation rather than automatically expiring a possibly paid order.
