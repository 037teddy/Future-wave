# Future Wave Designs

Automated design-service platform: registration, design requests, automatic
designer assignment, watermarked preview/revision cycle, payment, and locked
final download.

## Setup (XAMPP)

1. Copy this folder into `htdocs/future_wave` (or your web root).
2. Start Apache and MySQL in the XAMPP control panel.
3. Import the schema: open phpMyAdmin and run `database/schema.sql`
   (this creates the `future_wave_designs` database, seeds the two
   services, and creates a default admin account).
4. Default admin login: phone `0700000000`, password `Admin@123`.
   **Change this password immediately** by adding a "change password"
   flow or updating it directly in phpMyAdmin.
5. Visit `http://localhost/future_wave/` in your browser.

## Service credentials

Set `SMTP_USER`, `SMTP_PASS`, and `SMTP_FROM` in the Apache/PHP environment to
enable email. `SMTP_HOST` (defaults to `smtp-relay.brevo.com`), `SMTP_PORT`
(defaults to `587`), and `SMTP_FROM_NAME` are optional. Set `SWIFT_API_KEY` to
enable Swift Wallet payments. Keep these values out of source control.

## Current pricing

- Logo Design: **KSh 1** (set for testing — update via Admin > Manage Services)
- Business Card Design: **KSh 3,500**

## Styling

Every page now shares one stylesheet (`assets/css/style.css`) and a common
header/nav + footer (`includes/header.php` / `includes/footer.php`), so
tables, forms, buttons, badges and alerts look consistent across the whole
system. `index.php` is now a real landing page (hero section, service
cards, "how it works") instead of a blank redirect — logged-out visitors
get Login/Register links, logged-in users get a link straight to their
dashboard.

## What's included

- Client registration/login, request submission, dashboard, preview review
  (approve/request revision), and the (currently disabled) payment page.
- Designer dashboard, watermarked preview upload, final file upload
  (locked until payment is confirmed).
- Admin dashboard with basic stats, user/designer management, service
  price management.
- Automatic designer assignment by specialization + lightest workload
  (`includes/functions.php` → `assign_designer()`).
- Locked download endpoint that checks the `payments` table server-side
  before releasing any file — never trusts a client-side "paid" claim.

## Not yet wired up: Swift Wallet payment

`client/pay.php` is a placeholder. Once you share the Swift Wallet API
docs/credentials, the following will be built:

- `payment/swift_wallet_initiate.php` — starts the transaction and
  records a `pending` row in the `payments` table.
- `payment/swift_wallet_callback.php` — receives Swift Wallet's server-to-server
  confirmation, verifies it, and flips the payment to `paid` (this is what
  actually unlocks the download — never the client's word alone).

## Folder structure

```
future_wave/
├── config/db.php              # DB connection
├── includes/auth.php          # session + role guards
├── includes/functions.php     # auto-assignment engine, status helpers
├── auth/                      # register, login, logout
├── client/                    # dashboard, request submission, preview review, pay (stub)
├── designer/                  # dashboard, preview upload, final upload
├── admin/                     # dashboard, manage users, manage services
├── download/download.php      # payment-gated file download
├── uploads/previews/          # watermarked preview images
├── uploads/final/             # unwatermarked final files
└── database/schema.sql
```
