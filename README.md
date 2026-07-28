# ISP Billing and Network Management System

A modular PHP 8 / MySQL / MikroTik RouterOS ISP billing and network
management platform. Built module by module. Delivered so far:
**Module 1 (Foundation, Database & Authentication)**,
**Module 2 (Dashboard & Reports)**,
**Module 3 (Customer Management)**,
**Module 4 (Packages)**,
**Module 5 (Billing & Invoicing)**,
**Module 6 (Payments)**,
**Module 7 (M-Pesa Daraja Integration)**,
**Module 8 (MikroTik Router Integration)**,
**Module 9 (Automatic Service Control + Scheduler/Cron)**,
**Module 10 (SMS Integration)**,
**Module 11 (Email Integration)**, and
**Module 12 (Support Ticket System + Technician Portal)**.

## What's in Module 1

- Full project scaffold matching the target structure (`config/`, `classes/`,
  `api/`, `assets/`, `includes/`, feature folders for customers, billing,
  routers, reports, etc. — placeholders for later modules)
- Complete MySQL schema (`database/isp.sql`): roles/permissions, users,
  customers, packages, routers, invoices, payments, M-Pesa transactions,
  PPPoE/Hotspot session logs, hotspot vouchers, support tickets,
  notifications, SMS/email logs, activity logs, settings, backups — with
  foreign keys, indexes, views, a trigger, and stored procedures
- `classes/Database.php` — PDO singleton, prepared statements only
- `classes/Auth.php` — login, logout, remember-me, forgot/reset password,
  CSRF protection, session hardening (regeneration, idle timeout,
  account lockout after repeated failures), RBAC helpers
- `classes/Logger.php` — writes to `activity_logs`
- `classes/Dashboard.php` — summary stats for the homepage
- `authentication/login.php`, `authentication/forgot_password.php`
- `api/login.php`, `api/logout.php` — CSRF-protected, JSON, rate-limited
- `includes/header.php`, `sidebar.php`, `navbar.php`, `footer.php` — shared
  app shell with role-based sidebar visibility
- `index.php` — dashboard shell with live counts (customers, revenue,
  active PPPoE/Hotspot sessions, routers online); charts are wired up in
  the Dashboard & Reports module
- `assets/css/style.css`, `login.css`, `dashboard.css`
- `assets/js/app.js`, `validation.js`, `charts.js` (stub)
- `.env.example` — every secret (DB, SMTP, SMS, M-Pesa, MikroTik) is
  externalized, nothing is hardcoded

## Installation

`database/isp.sql` and both files under `database/migrations/` are safe
to run more than once — tables use `IF NOT EXISTS`, the trigger/stored
procedures drop-and-recreate themselves, and seed data uses
`INSERT IGNORE`. Re-importing after an interrupted run or while
troubleshooting won't hit "already exists" errors.

1. **Database**
   ```bash
   mysql -u root -p < database/isp.sql
   ```
   Safe to re-run — every table, the trigger, both stored procedures, and
   the seed data use `IF NOT EXISTS`/`INSERT IGNORE` guards, so importing
   it again (e.g. after an interrupted first import) won't throw
   "already exists" errors or duplicate the seed rows.

2. **Environment**
   ```bash
   cp .env.example .env
   ```
   Fill in `DB_*`, `PASSWORD_PEPPER`, `ENCRYPTION_KEY` at minimum. Generate
   random values for the pepper/key, e.g.:
   ```bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

3. **Web server**
   Point your document root at the `ISP-BILLING/` folder (Apache/Nginx +
   PHP 8+, `pdo_mysql` extension enabled). `.env`, `uploads/`, and
   `downloads/` should sit outside the public webroot in production, or be
   protected via `.htaccess` / server config — a hardening pass on file
   permissions and webroot layout is part of the Security module.

4. **Create the first Super Admin**
   ```bash
   php database/seed_admin.php
   ```
   This is a CLI-only bootstrap script (delete it after use). A web-based
   step-by-step Installation Wizard is delivered in a later module.

5. Visit `authentication/login.php` and sign in.

## Roles

Super Admin, Administrator, Cashier, Technician, Customer — seeded in
`roles` by `database/isp.sql`. `Auth::hasRole()` / `Auth::requireRole()`
gate every protected page; `super_admin` always passes.

## Security measures already in place

- PDO prepared statements everywhere (no raw query concatenation)
- Passwords hashed with bcrypt (cost 12) + app-wide pepper from `.env`
- CSRF tokens on every state-changing form/request
- Session fixation prevention (`session_regenerate_id` on login),
  idle-timeout enforcement, `HttpOnly` + `SameSite=Lax` cookies
- Per-account lockout after repeated failed logins; per-IP rate limiting
  on the login endpoint
- Remember-me tokens stored as SHA-256 hashes, never the raw token
- Output escaped with `htmlspecialchars()` throughout
- Every login/logout/password-reset event written to `activity_logs`

## Testing this module

- Import the schema, run `seed_admin.php`, log in, confirm the dashboard
  loads with zeroed stats (no customers yet)
- Try 5 wrong passwords in a row — the account should lock for 15 minutes
- Use "Remember me", close the browser, reopen — session should persist
  via the `remember_me` cookie
- Request a password reset, then use the (debug-logged) link to set a new
  password and log in with it
- Confirm a Technician-role account cannot open `/settings.php` (403)

## What's in Module 2: Dashboard & Reports

- `classes/Reports.php` — query layer for every chart and report (revenue
  trend, customer growth, payments by method, package distribution, router
  status, router traffic), all fail-soft so an empty database never 500s
- `api/statistics.php` — role-protected JSON endpoint feeding the dashboard
- `assets/js/charts.js` — full Chart.js wiring: revenue line chart, customer
  growth bar chart, payments doughnut, packages horizontal bar, router
  status pie, router traffic (upload/download) grouped bar
- `index.php` — dashboard now renders live charts instead of a placeholder
- `reports/revenue.php` — date-range revenue report, summary cards, CSV
  export, DataTables-powered table
- `reports/subscriptions.php` — package breakdown (active/suspended/expired
  per package), CSV export
- `reports/overdue.php` — overdue invoices with days-overdue, outstanding
  balance, CSV export
- `assets/css/reports.css` — shared filter bar / summary card / table
  styling for report pages
- Chart.js and DataTables are pulled from CDN (`cdnjs`/`cdn.datatables.net`)
  via the new `$cdnJs` / `$cdnCss` support in `includes/header.php` and
  `includes/footer.php` — no local build step needed

All charts and reports run against the real schema from Module 1, so
they'll show honest zeros until the Customer, Billing, and Router
Integration modules start writing data — nothing here is mocked.

### Testing this module

- Load the dashboard as a Super Admin/Administrator — six charts should
  render (even empty, they should draw axes/labels, not error)
- Open `reports/revenue.php`, change the date range, confirm the table and
  summary cards update; click "Export CSV" and confirm the file downloads
- Open `reports/subscriptions.php` and `reports/overdue.php` the same way
- Log in as a Technician and confirm `reports/revenue.php` and
  `reports/subscriptions.php` are blocked (403) — Technicians can still see
  dashboard charts, since those routes stay open to
  super_admin/administrator/cashier/technician
- Log in as Cashier and confirm `reports/overdue.php` is reachable but
  `reports/revenue.php` (admin-only) is not

## What's in Module 3: Customer Management

- `classes/Customer.php` — create/update/delete, status transitions, search
  with pagination, auto-generated account numbers (`CUST26000123` style),
  server-side validation (duplicate PPPoE username check, phone/email
  format)
- `classes/Crypto.php` — AES-256-CBC helper for values the system must
  read back later (PPPoE passwords now; router API passwords in the
  MikroTik module) — separate from the one-way bcrypt hashing used for
  login passwords
- `classes/FileUpload.php` — validates real image content (not just the
  filename/MIME the browser claims), caps size at 3MB, writes with a
  randomized filename; reused later for ticket screenshots etc.
- `customer/customers.php` — searchable, filterable, paginated list;
  delete restricted to Super Admin/Administrator
- `customer/add_customer.php` / `edit_customer.php` — full registration
  form (personal info, GPS with "use my location", photo upload, package/
  router assignment, PPPoE or Hotspot fields that toggle based on
  connection type)
- `customer/profile.php` — full profile view with Activate/Suspend/
  Reconnect actions (status-only for now — actually pushing those to the
  router happens once the MikroTik module is connected)
- `api/add_customer.php`, `edit_customer.php`, `delete_customer.php`,
  `activate.php`, `suspend.php`, `reconnect.php`
- `uploads/.htaccess` — blocks PHP execution inside `uploads/` as
  defense-in-depth against a malicious upload slipping through validation
- Add/Edit forms use SweetAlert2 (from CDN) for delete confirmation

### Testing this module

- Add a customer with a photo, GPS coordinates, and a PPPoE username/
  password — confirm it appears in the list with a generated account
  number
- Try adding a second customer with the same PPPoE username — should be
  rejected with a clear inline error
- Edit a customer, leave the PPPoE password blank — confirm the existing
  password is preserved (check `pppoe_password_encrypted` isn't wiped)
- On the profile page, click Suspend then Activate — status badge should
  update immediately
- As Cashier, confirm the delete button doesn't appear in the list and
  `api/delete_customer.php` rejects a direct call; as Administrator,
  confirm delete works and the customer's photo file is removed from
  `uploads/customers/`
- Upload a non-image file renamed to `.jpg` — `FileUpload` should reject it
  (it checks actual image content via `getimagesize()`, not the extension)

## What's in Module 4: Packages

- `classes/Package.php` — CRUD, name-uniqueness validation, active/inactive
  toggle, and a delete guard: a package with customers assigned can't be
  deleted (the UI tells you how many and suggests deactivating instead)
- `packages/packages.php` — searchable, filterable, paginated list showing
  speed, data limit, validity, price, and how many customers are on each
  package
- `packages/add_package.php` / `edit_package.php` — full form: name, type
  (PPPoE/Hotspot/Both), download/upload speed, burst speed, data limit,
  Fair Usage Policy throttle speed, validity, price, VAT, a MikroTik
  profile name field (read by the Router Integration module later), and
  description
- `api/package.php` — single action-dispatched endpoint (`create`,
  `update`, `delete`, `toggle`), restricted to Super Admin/Administrator
- Customer add/edit forms (Module 3) already pulled from the `packages`
  table — they'll now show real options instead of the "no packages yet"
  hint

### Testing this module

- Add a package, confirm it appears in the list and now shows up in the
  package dropdown on `customer/add_customer.php`
- Try adding a second package with the same name — should be rejected
  inline
- Assign a customer to a package (Module 3), then try deleting that
  package — should be blocked with a clear count and a suggestion to
  deactivate instead
- Deactivate a package — confirm it disappears from the customer
  registration dropdown (which only lists active packages) but still
  shows in the packages list with an "inactive" badge
- Log in as Cashier and confirm you can view the packages list but the
  Add/Edit/Delete/Toggle controls are hidden, and `api/package.php`
  rejects a direct call

## What's in Module 5: Billing & Invoicing

- `classes/Invoice.php` — manual invoice creation, recurring invoice
  generation per customer (based on their assigned package price/VAT),
  a bulk "generate for all active customers" method, cancel (invoices are
  never hard-deleted — they're financial records), edit only while zero
  payments are recorded, and a `markOverdue()` helper the Scheduler module
  will call on a cron
- `api/invoice.php` — action-dispatched endpoint (`create`, `update`,
  `cancel`, `generate_recurring`)
- `billing/invoices.php` — searchable/filterable (status, date range)
  paginated list; "Generate Monthly Invoices" button (Super Admin/
  Administrator) bulk-creates recurring invoices for every active
  customer that doesn't already have one open
- `billing/add_invoice.php` — manual invoice form; picking a package
  autofills the amount and VAT, with a live total preview
- `billing/invoice_view.php` — a proper invoice layout (company header,
  billed-to, line items, totals, balance due) with a **Print / Save as
  PDF** button (`window.print()` + a dedicated print stylesheet that hides
  the sidebar/topbar). This is a deliberate choice over a server-side PDF
  library: it needs zero extra dependencies on shared hosting/cPanel and
  produces a clean PDF via the browser's print dialog today. A
  library-generated PDF (for automatic emailing) is still planned for the
  Email Integration / File Exports modules, where a PDF needs to exist as
  a file rather than just be printable.
- Invoice status (`unpaid` → `partial`/`paid`) is driven automatically by
  the `trg_invoice_status_after_payment` trigger from Module 1's schema
  the moment a completed payment is recorded against it — which is why
  `invoice_view.php` already has a "Record Payment" button pointed at
  `billing/payments.php`. **That page doesn't exist until Module 6** —
  clicking it now will 404, which is expected at this point in the build.

### Testing this module

- Create a manual invoice for a customer, with and without picking a
  package — confirm the live total updates as you change amount/VAT/late
  fee
- Click "Generate Monthly Invoices" — should create one invoice per active
  customer with a package, and skip any that already have an open invoice
  (run it twice in a row — the second run should generate 0)
- Open an invoice and click Print/Save as PDF — sidebar and topbar should
  disappear in the print preview, leaving a clean invoice sheet
- Try editing an invoice that has a completed payment recorded against it
  (you'll need Module 6 for that) — should be blocked with a clear message
- Cancel an unpaid invoice — status should update everywhere; try
  cancelling a paid one — should be blocked

## What's in Module 6: Payments

- `classes/Payment.php` — records payments against an invoice (or as a
  general customer payment with no invoice), auto-generates receipt
  numbers, and voids/reverses a completed payment (which unwinds the
  linked invoice's `amount_paid`/status by hand, since the auto-update
  trigger only fires on insert)
- A nice side effect that falls out of this naturally: if a payment fully
  settles an invoice and the customer was suspended/expired, their status
  flips back to active — same "status only, router sync comes in Module 8"
  caveat as Module 3's Activate/Suspend/Reconnect buttons
- `api/payment.php` — `create`/`void`
- `api/customer_invoices.php` — small read-only endpoint that powers the
  "Apply to Invoice" dropdown, listing only that customer's open invoices
- `billing/payments.php` — filterable list plus an inline "Record a
  Payment" panel (no separate page — picking a customer live-loads their
  open invoices, picking an invoice fills in the balance due as the
  default amount). Landing here from `invoice_view.php`'s "Record
  Payment" button (added in Module 5) now works — that link is no longer
  a dead end.
- `billing/receipts.php` — printable receipt, same print-friendly layout
  as the Module 5 invoice view
- Removed the dead-end "Receipts" sidebar link from Module 1's scaffold —
  a receipt only makes sense per-payment, so it's reached from the
  Payments list, not as a standalone page

### Testing this module

- From an unpaid invoice (Module 5), click "Record Payment" — customer
  and invoice should be pre-filled, amount defaulted to the balance due
- Record a partial payment — invoice status should become "partial"
  (check `billing/invoices.php`); pay the remainder — status becomes "paid"
- If that customer was suspended, confirm their status flips back to
  "active" the moment the invoice becomes fully paid
- Void a completed payment as Administrator — confirm the invoice's
  amount paid and status revert correctly; confirm Cashier can't see the
  void button and `api/payment.php` rejects a direct void call from that role
- Record a general payment with no invoice selected — confirm it appears
  in the list with "—" under Invoice and generates a receipt fine

## What's in Module 7: M-Pesa Daraja Integration

- `config/mpesa.php` — reads Daraja credentials from `.env`, switches
  sandbox/production base URL off `MPESA_ENV`
- `classes/Mpesa.php` — OAuth token fetch with disk caching (tokens are
  valid ~1hr, no need to re-auth on every push), STK Push, STK Query, and
  idempotent callback handling. Two specific things this was built to get
  right:
  - **A "still processing" STK Query response is treated as pending, not
    failed.** Error code `500.001.1001` just means the customer hasn't
    tapped Enter PIN yet — `requery()` returns `status: pending` for that,
    not a false failure.
  - **Safaricom retries callbacks.** `finalizeTransaction()` is a no-op if
    the transaction isn't still `pending` when the callback (or a manual
    requery) arrives, so a duplicate delivery can't create two Payment
    records for the same STK push.
- `database/migrations/001_mpesa_customer_invoice.sql` — adds
  `customer_id`/`invoice_id` to `mpesa_transactions` (also baked into
  `database/isp.sql` for anyone installing fresh from here). **Run this
  migration if you already imported the schema before this module** —
  see Installation below.
- `api/mpesa_stkpush.php` — staff-initiated push (cashier sends the
  prompt from an invoice; the Customer Portal module will add a
  self-service version of the same flow later)
- `api/mpesa_callback.php` — the public webhook Safaricom calls; **must be
  a real, publicly reachable HTTPS URL** (`MPESA_CALLBACK_URL` in
  `.env`) — Safaricom cannot reach `localhost`, a private LAN IP, or an
  unexposed XAMPP install. Use ngrok or a real domain for testing.
- `api/mpesa_status.php` — fast DB-only poll used while the front-end
  waits for the customer to respond
- `api/mpesa_requery.php` — manual "re-check" backed by the STK Query API,
  for a transaction that's been stuck pending (callback never arrived)
- `billing/invoice_view.php` now has a **Pay with M-Pesa** button — sends
  the prompt, polls automatically, reloads the invoice on success
- `billing/mpesa_transactions.php` — troubleshooting view of the last 100
  STK attempts with status and a re-check button for anything stuck

### Installation note for this module

If you already ran `database/isp.sql` before now:
```bash
mysql -u root -p isp_billing < database/migrations/001_mpesa_customer_invoice.sql
```
Fresh installs don't need this — it's already in `isp.sql`.

Then fill in `.env`:
```
MPESA_ENV=sandbox
MPESA_CONSUMER_KEY=...
MPESA_CONSUMER_SECRET=...
MPESA_SHORTCODE=...       # 174379 for the standard Daraja sandbox
MPESA_PASSKEY=...
MPESA_CALLBACK_URL=https://<a-publicly-reachable-host>/api/mpesa_callback.php
```

### Testing this module

- On XAMPP/localhost, `MPESA_CALLBACK_URL` can't point at `localhost` —
  Safaricom has nothing to reach. Use `ngrok http 80` (or similar) and put
  the ngrok HTTPS URL in `.env`, or test against a real staging domain.
- Send a payment prompt from an unpaid invoice with the Daraja sandbox
  test number — approve it on the sandbox simulator — confirm the invoice
  flips to paid and a Payment/receipt is created automatically
  (`payments.notes` will say "Auto-recorded from M-Pesa STK Push callback")
- Trigger a push and deliberately let it sit — open
  `billing/mpesa_transactions.php`, confirm it shows "pending", click
  Re-check — should stay pending (not flip to failed) if the customer
  genuinely hasn't responded yet
- Cancel the prompt on the test phone (or let it time out) — confirm it
  correctly lands as "failed" with a real reason, not silently stuck
- Check `storage_mpesa_token.json` gets created at the project root and
  that `/api/mpesa_callback.php` and other API responses never leak
  `MPESA_CONSUMER_SECRET` or the cached token — try fetching
  `https://yourdomain.com/storage_mpesa_token.json` directly in a browser,
  it should be blocked by `.htaccess`

## What's in Module 8: MikroTik Router Integration

- `classes/RouterosApiClient.php` — a from-scratch pure-PHP RouterOS API
  protocol client (binary length-prefixed word/sentence encoding, plain
  and API-SSL connections, both modern plain login and legacy MD5
  challenge-response for older RouterOS). No Composer dependency, on
  purpose — this needs to run on stock shared hosting/cPanel.
- `classes/Router.php` — router record CRUD plus every live operation:
  test connection, PPPoE secret create/update/enable/disable/delete,
  Hotspot user create/update/enable/disable/delete, disconnect an active
  PPPoE or Hotspot session, reboot, trigger a config backup (saved on the
  router itself — see note below), ping, a one-shot bandwidth snapshot,
  and pulling recent router-side logs. Every live call is wrapped so a
  router being offline never throws past this class — you get
  `['success' => false, 'message' => ...]` back, and it's logged to
  `router_logs` either way.
- **`Router::syncCustomerAccount()`** is the bridge to Module 3: given a
  customer record, it pushes their PPPoE secret or Hotspot user to their
  assigned router and sets it enabled/disabled to match their status.
  `api/activate.php`, `suspend.php`, `reconnect.php`,
  `add_customer.php`, and `edit_customer.php` all call this now — the
  "status only, router sync comes later" caveat from Modules 3 and 6 is
  gone. The push is **best-effort**: if the router is unreachable, the
  customer's DB status/record still saves, and the UI shows a
  non-blocking warning toast instead of failing the whole request.
- `api/router.php` — CRUD (`create`/`update`/`delete`) plus live actions
  (`test_connection`, `reboot`, `backup`, `ping`, `disconnect_pppoe`,
  `disconnect_hotspot`, `get_active_sessions`, `get_live_logs`)
- `routers/routers.php`, `add_router.php`, `edit_router.php` — router
  management, matching the Customer/Package module pattern
- `routers/router_view.php` — live status, a ping tool, active PPPoE/
  Hotspot session tables with a disconnect button per row, and recent
  activity from `router_logs`. Live data loads on demand (button-click),
  not automatically on page load, so an offline router doesn't stall the
  page.
- `routers/test_connection.php` — the standalone diagnostic page named in
  the original spec structure; runs the test server-side and explains
  common failure causes (API service disabled, firewall, wrong creds)

### What backup/restore does and doesn't do here

`triggerBackup()` runs RouterOS's own `/system/backup/save` — the
`.backup` file is created and stored **on the router**, which is what
actually matters for disaster recovery. Automatically downloading that
file into this app's `downloads/` folder needs FTP/SFTP file transfer,
which isn't wired up in this module — retrieve the file via WinBox or FTP
using the filename the Backup button reports. Restore-from-file isn't
implemented at all yet, since it's a destructive, reboot-triggering
operation better done deliberately via WinBox until a proper upload-then-
restore flow gets built and tested against real hardware.

### Schema change — migration required for your existing install

`mpesa_transactions` needed `customer_id`/`invoice_id` (Module 7) — if
you haven't already run `database/migrations/001_mpesa_customer_invoice.sql`,
do that before this module too, since `Router::syncCustomerAccount()`
doesn't touch that table but the two modules were built back-to-back
against the same evolving schema.

### Testing this module

- Add a router with real MikroTik API credentials (enable the `api`
  service under `/ip service` on the router if it's disabled) and click
  **Test Connection** — should show identity, RouterOS version, uptime,
  latency
- Assign a customer to that router with a PPPoE username/password, save —
  confirm a secret with that name actually appears under
  `/ppp/secret/print` on the router (RouterOS Winbox or terminal)
- Suspend that customer from their profile — confirm the secret becomes
  `disabled=yes` on the router and any active session is dropped
- Reactivate — confirm it flips back to `disabled=no`
- Disconnect the router's network cable (or block the port in a firewall)
  and try suspending a customer again — the customer's status should
  still update in the system, with a warning toast about the router push
  failing, rather than the whole request failing
- On `routers/router_view.php`, click Refresh under Active Sessions —
  confirm real PPPoE/Hotspot sessions show up if any customers are
  actually connected, and that Disconnect actually drops a live session
- Try the Ping tool against `8.8.8.8` from the router's perspective

## What's in Module 9: Automatic Service Control + Scheduler/Cron

- `classes/Scheduler.php` — orchestrates every automated task:
  - **Hourly**: re-checks any M-Pesa STK Push still "pending" after a
    grace period (covers a callback that never arrived); anything still
    unresolved after 6 hours gets marked failed instead of staying stuck
    forever
  - **Daily**: generates recurring invoices for active customers
    (`Invoice::generateRecurringForAllActive()`, already safe to call
    repeatedly — skips anyone with an open invoice), marks overdue
    invoices, **auto-suspends expired customers** (this is the actual
    "Automatic Service Control" piece — status update + router
    disable/disconnect via the same `Router::syncCustomerAccount()` path
    Module 8 built), prunes `sessions_log` rows older than 90 days, and
    identifies (but doesn't yet send) payment reminders
  - **Backups** (separate schedule, run nightly off-peak): `mysqldump` of
    the database, plus triggering a config backup on every router
- `cron/hourly.php`, `daily.php`, `backup.php` — thin entrypoints. Each
  works two ways: real crontab (`php cron/daily.php`) **or** URL-triggered
  cron for hosts that only offer that (common on shared cPanel plans),
  gated by `CRON_SECRET` in `.env` — HTTP execution is refused entirely
  if that's not set, not silently allowed
- `reports/scheduler_status.php` — "did cron actually run?" dashboard:
  last hourly/daily/backup run time (red if overdue), recent scheduler
  activity log, and the list of customers with a payment due soon
- Reminders are **identified, not sent** — `Scheduler::customersNeedingReminder()`
  is ready for the SMS/Email Integration modules to consume; sending them
  now would mean building throwaway code against a channel that doesn't
  exist yet

### Setting up cron

Pick real crontab if your host supports it (`crontab -e` or cPanel's
"Cron Jobs" page):
```
0 * * * *   php /home/USER/public_html/ISP-BILLING/cron/hourly.php >> /home/USER/isp_cron.log 2>&1
0 1 * * *   php /home/USER/public_html/ISP-BILLING/cron/daily.php  >> /home/USER/isp_cron.log 2>&1
30 2 * * *  php /home/USER/public_html/ISP-BILLING/cron/backup.php >> /home/USER/isp_cron.log 2>&1
```

If your plan only offers "Cron via URL", set `CRON_SECRET` in `.env`
(generate one with `php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"`)
and use:
```
0 * * * *   curl -s "https://yourdomain.com/cron/hourly.php?token=YOUR_SECRET" > /dev/null
0 1 * * *   curl -s "https://yourdomain.com/cron/daily.php?token=YOUR_SECRET"  > /dev/null
30 2 * * *  curl -s "https://yourdomain.com/cron/backup.php?token=YOUR_SECRET" > /dev/null
```

Database backups land in `backups/` at the project root, which
`backups/.htaccess` blocks from ever being served over HTTP — same
treatment as `.env` and the M-Pesa token cache.

### Testing this module

- Run `php cron/daily.php` by hand from a terminal — confirm it prints a
  summary and `reports/scheduler_status.php` shows a fresh "Last Daily
  Run"
- Set a customer's `expiry_date` to yesterday (directly in the DB or via
  Edit Customer) while they're `active`, run `cron/daily.php` — confirm
  they flip to `expired` and, if assigned to a router, their PPPoE
  secret/Hotspot user gets disabled
- Trigger an M-Pesa STK push, let it sit without approving/declining,
  wait past the 3-minute grace period, run `cron/hourly.php` — confirm it
  requeries (check `billing/mpesa_transactions.php`)
- Run `php cron/backup.php` — confirm a `.sql` file appears in `backups/`
  and a row lands in the `backups` table; try fetching
  `https://yourdomain.com/backups/<filename>.sql` directly in a browser —
  should be blocked
- Try hitting `cron/daily.php` directly in a browser with no `?token=` —
  should get a 403, not run the job

## What's in Module 10: SMS Integration

- `classes/Http.php` — shared cURL wrapper for outbound API calls (new
  integrations from here on use this instead of writing their own
  curl boilerplate; `classes/Mpesa.php` predates it and keeps its own)
- `config/sms.php` — provider selection + per-provider credentials from
  `.env`
- `classes/SMS.php` — provider-agnostic `send()` plus template methods
  for every event the spec calls out: `sendWelcome()`, `sendActivation()`,
  `sendSuspension()`, `sendInvoiceNotice()`, `sendPaymentConfirmation()`,
  `sendReminder()`. Every attempt — success or failure — is logged to
  `sms_logs`, regardless of provider.
- **Four drivers, one interface**: Africa's Talking (default), Twilio,
  Beem Africa, TextSMS. Switch providers by changing `SMS_PROVIDER` in
  `.env` — nothing else in the codebase needs to know which one is active.
  ⚠️ These are built against each provider's publicly documented REST API
  — provider APIs do change over time, so test against sandbox/trial
  credentials before relying on this in production, and check current
  docs if a send starts failing with an auth or endpoint error.
- **Wired into what's already built, best-effort everywhere**: welcome SMS
  on customer creation, activation/suspension SMS from the profile page
  actions, payment confirmation SMS after a payment is recorded, invoice
  notice SMS for manually-created invoices. An SMS failure never blocks
  the underlying action — it's logged to `sms_logs` and `error_log()`,
  not surfaced as a blocking error (unlike the router push, which does
  surface a warning toast, since a failed SMS is lower-stakes than a
  customer's connection not actually being enabled).
- Bulk "Generate Monthly Invoices" (Module 5) deliberately does **not**
  send SMS synchronously for every invoice in one request — that's a
  potential timeout/rate-limit problem for a large customer base and
  belongs in a queued job, which isn't in scope here.
- **Closes the loop from Module 9**: `Scheduler::sendPaymentReminders()`
  now actually sends the reminder SMS for customers with a payment due
  within 3 days, instead of just identifying them. `cron/daily.php`'s
  summary now reports `reminders_sent`/`reminders_failed`.
- `reports/sms_logs.php` — filterable log of every SMS attempt, for
  chasing down delivery problems

### Setup

Pick a provider in `.env` and fill in its section:
```
SMS_PROVIDER=africastalking     # or: twilio, beem, textsms
AT_USERNAME=sandbox             # use your live username in production
AT_API_KEY=...
AT_SENDER_ID=                   # optional
```
Africa's Talking defaults to their sandbox endpoint when `AT_USERNAME=sandbox`
— switch to your live username to hit the production endpoint.

### Testing this module

- Set `SMS_PROVIDER` and its credentials, register a test customer with
  your own phone number — confirm the welcome SMS arrives and
  `reports/sms_logs.php` shows `sent`
- Deliberately misconfigure a credential (wrong API key) and register
  another customer — confirm the customer still saves successfully and
  `sms_logs` shows `failed` with the provider's error message, rather
  than the whole request failing
- Record a payment against an invoice — confirm the payment confirmation
  SMS goes out
- Run `php cron/daily.php` with a customer whose invoice is due in the
  next 3 days — confirm they get a reminder and the cron summary shows
  `reminders_sent: 1`
- Switch `SMS_PROVIDER` to a different one with valid test credentials —
  confirm sending still works with zero code changes elsewhere

## What's in Module 11: Email Integration

- `classes/PdfWriter.php` — a from-scratch, single-page PDF generator
  writing raw PDF 1.4 syntax directly (objects, content stream, xref
  table, trailer). Uses only the standard 14 PDF base fonts
  (Helvetica/Helvetica-Bold), so there's no font embedding to deal with.
  No library, same philosophy as `RouterosApiClient.php` — this needs to
  run on stock shared hosting with nothing beyond core PHP.
- `classes/DocumentPdf.php` — builds the actual invoice/receipt PDF
  content using `PdfWriter`'s primitives, laid out to match
  `billing/invoice_view.php`/`receipts.php`'s HTML
- `classes/SmtpClient.php` — a from-scratch SMTP client over PHP streams:
  STARTTLS or implicit TLS, AUTH LOGIN, and multipart/mixed MIME
  (plain + HTML body, plus attachments) — no PHPMailer/Composer
- `config/email.php`, `classes/Email.php` — same shape as
  `classes/SMS.php`: `send()` plus template methods
  (`sendWelcome`, `sendActivation`, `sendReminder`, `sendInvoice`,
  `sendReceipt`, `sendForgotPassword`), every attempt logged to
  `email_logs`
- **This is where the "Print/Save as PDF" stopgap from Modules 5–6
  graduates into a real file**: `sendInvoice()`/`sendReceipt()` generate
  an actual PDF via `DocumentPdf` and attach it — not a suggestion to
  print, an actual file that lands in the customer's inbox
- Wired in alongside the SMS sends from Module 10, same best-effort
  pattern: welcome/activation/invoice/receipt/reminder emails fire
  automatically where SMS already did, and failures log to `email_logs`
  without blocking the underlying action
- **New**: "Email Invoice" / "Email Receipt" buttons on
  `billing/invoice_view.php` and `billing/receipts.php` for sending (or
  re-sending) on demand, via `api/email_document.php`
- `authentication/forgot_password.php` (Module 1) now actually emails the
  reset link via SMTP instead of only logging it — the debug-mode
  on-screen link stays as a fallback when `APP_DEBUG=true`
- `reports/email_logs.php` — filterable log of every email attempt

### Setup

```
SMTP_HOST=smtp.yourprovider.com
SMTP_PORT=587
SMTP_ENCRYPTION=tls          # tls (STARTTLS, typical for port 587) | ssl (port 465) | none
SMTP_USERNAME=you@yourdomain.com
SMTP_PASSWORD=...
SMTP_FROM_EMAIL=billing@yourdomain.com
SMTP_FROM_NAME="Your ISP Name"
```

### Testing this module

- Configure SMTP with a real mailbox (Gmail with an app password, or your
  hosting's SMTP), register a test customer with your own email — confirm
  the welcome email arrives and `reports/email_logs.php` shows `sent`
- Create a manual invoice — confirm the invoice email arrives **with a
  PDF attachment**, and that the PDF actually opens and shows the right
  invoice number, amounts, and due date
- Record a payment — confirm the receipt email + PDF attachment
- Deliberately break `SMTP_PASSWORD` and register another customer —
  confirm the customer still saves, and `email_logs` shows `failed` with
  the SMTP error, rather than the request failing
- Use "Forgot Password" from the login page with a real staff email —
  confirm the reset email arrives and the link works
- Click "Email Invoice" on an existing invoice a second time — confirm it
  resends without creating a duplicate invoice or payment

## What's in Module 12: Support Ticket System + Technician Portal

- **Schema addition**: `support_tickets.category` (installation/repair/
  maintenance/other) — see `database/migrations/002_ticket_category.sql`
  for existing installs, already in `isp.sql` for fresh ones
- `classes/SupportTicket.php` — ticket CRUD, technician assignment,
  status transitions (open → in_progress → resolved → closed), the reply
  thread (`ticket_replies`), and technician completion notes with
  optional GPS coordinates of the visit
- `api/ticket.php` — `create`, `assign`, `update_status`, `add_reply`,
  `set_completion`
- `support/tickets.php` — searchable/filterable list (status, priority)
- `support/add_ticket.php` — new ticket form: customer, category,
  priority, subject/description, screenshot upload, "attach my current
  location"
- `support/ticket_view.php` — the ticket detail page: full info, GPS map
  link, screenshot, status buttons, technician (re)assignment, a
  completion-notes panel with its own GPS capture, and a reply thread
- `technician/dashboard.php` — **My Assigned Jobs**: a technician sees
  only tickets assigned to them (server-side enforced — a technician
  hitting `ticket_view.php?id=` for someone else's ticket gets a 403, not
  just a hidden link); Super Admin/Administrator can preview any
  technician's queue via `?technician_id=`
- Ticket updates notify the customer by SMS (`SMS::sendTicketUpdate()`,
  reusing Module 10) when staff reply or the ticket resolves/closes —
  this is the practical version of "customer can track status" until the
  Customer Portal module gives them a page of their own to check
- Fixed the dead `href="#"` Support Tickets sidebar link that's been
  sitting there since Module 1's scaffold

### Honest scope note

The original spec's "Customer can: Open Ticket, Upload Screenshot, Track
Status..." describes customer *self-service*. That needs a customer login
session, which doesn't exist until the Customer Portal module. Everything
else — creating tickets (on a customer's behalf, e.g. from a phone call,
which is the realistic day-to-day flow for phone support anyway),
tracking, replying, resolving, technician assignment, GPS-tagged
completion — is fully built now. When the Customer Portal lands, it'll
call the same `SupportTicket` class and reuse `support/ticket_view.php`'s
reply mechanism with `author_type = 'customer'`, which the schema and
`addReply()` already support.

### Testing this module

- Create a ticket for a customer with a screenshot and your current
  location attached — confirm both show up on the ticket view
- Assign it to a technician, log in as that technician, confirm
  `technician/dashboard.php` shows it and `support/ticket_view.php`
  is reachable
- Log in as a *different* technician and try to open that same ticket's
  URL directly — should get a 403
- Reply as staff — confirm the customer gets an SMS (check
  `reports/sms_logs.php` if you don't have a real phone handy)
- Mark it resolved, then closed — confirm the status badge updates and
  another SMS goes out
- As the assigned technician, add completion notes with GPS — confirm
  they appear on the ticket and the map link works

## Roadmap (next modules)

1. ~~Foundation, Database & Authentication~~ ✅
2. ~~Dashboard & Reports~~ ✅
3. ~~Customer Management~~ ✅
4. ~~Packages~~ ✅
5. ~~Billing & Invoicing~~ ✅
6. ~~Payments~~ ✅
7. ~~M-Pesa Daraja Integration~~ ✅
8. ~~MikroTik Router Integration~~ ✅
9. ~~Automatic Service Control + Scheduler/Cron~~ ✅
10. ~~SMS Integration~~ ✅
11. ~~Email Integration~~ ✅
12. ~~Support Ticket System, Technician Portal~~ ✅
13. Customer Portal — self-service login, ticket creation/replies (the
    piece deliberately deferred from this module), M-Pesa payment, usage
    stats, invoice/receipt PDF downloads
14. File Exports (Excel/PDF beyond the CSV already in reports), Global Search
15. Settings, Installation Wizard, REST API, full documentation set
