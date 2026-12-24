# Safe Cart

A secure transaction platform between buyers and sellers, built as a university project.

**Problem:** a student paid online for a purchase and never received the product.
**Solution:** document the agreement, record the payment as held, track delivery, confirm
receipt with an OTP, and resolve disputes through an admin — all inside one transaction.

## Technology stack

- Frontend: HTML5, CSS3, Bootstrap 5 (CDN), small JavaScript helpers
- Backend: PHP 8.4 + Laravel (Blade templates)
- Database: MySQL (via Laravel migrations)
- Auth: Laravel sessions, hashed passwords, CSRF protection, role middleware

No React/Vue/Node build step is required.

## Local/test accounts (created by the seeder)

| Role   | Email                 | Password   |
|--------|-----------------------|------------|
| Admin  | admin@safecart.test   | password   |
| Seller | seller@safecart.test  | password   |
| Buyer  | buyer@safecart.test   | password   |

These seeded accounts are for local testing only; change the passwords before any real deployment.

## Installation & running

Prerequisites: PHP 8.2+, Composer, MySQL running (e.g. XAMPP). On this machine PHP lives at
`C:\xampp\php\php.exe` and MySQL (MariaDB) runs on port 3306 with user `root` and no password.

```powershell
# 1. Create the project (only if the folder is empty)
php composer.phar create-project laravel/laravel safe-cart

# 2. Install dependencies
cd safe-cart
composer install

# 3. Configure environment (copy .env.example to .env, then set DB_* values)
cp .env.example .env        # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate

#    .env database section:
#    DB_CONNECTION=mysql
#    DB_HOST=127.0.0.1
#    DB_PORT=3306
#    DB_DATABASE=safe_cart
#    DB_USERNAME=root
#    DB_PASSWORD=

# 4. Create the database (MySQL, once)
mysql -u root -e "CREATE DATABASE safe_cart CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 5. Run migrations and seed local/test accounts
php artisan migrate:fresh --seed

# 6. Link uploaded files (product images / dispute evidence)
php artisan storage:link

# 7. Start the development server
php artisan serve
```

Then open <http://localhost:8000>.

On this XAMPP machine, replace `php` with `C:\xampp\php\php.exe` and `composer` with
`php composer.phar` if they are not on your PATH.

## Main workflows

### Happy path
1. Seller registers, adds a product (image, price, condition).
2. Seller creates a transaction (title, description, amount, expected delivery date, conditions)
   and gets a unique link `/t/{token}`.
3. Seller shares the link; the buyer opens it, reviews the agreement, accepts or rejects.
4. Buyer completes the **simulated** payment → payment recorded as `held`, transaction `paid`.
5. Seller updates delivery status (preparing → shipped → out for delivery → delivered).
   When the seller marks the order **delivered**, a random 6-digit OTP is generated and
   emailed to the buyer's registered email address (only its bcrypt hash is stored).
6. Buyer enters the emailed OTP to confirm receipt → transaction `completed`,
   simulated payment `released`. Codes expire after 10 minutes, are single-use, and lock after
   5 wrong attempts. The buyer can request a fresh code (resend) from the transaction page.

   **Local email:** this project uses Laravel's `log` mail driver (`MAIL_MAILER=log` in
   `.env`), so no real email leaves the machine — the message, including the code, is written
   to `storage/logs/laravel.log`. Open that file and search for
   “delivery confirmation code” to retrieve the OTP for testing. To send real email, set
   `MAIL_MAILER=smtp` with your SMTP credentials in `.env`.

### Dispute path
1. Buyer or seller opens a dispute (optionally with evidence) → transaction `disputed`,
   payment release and OTP confirmation are blocked while the dispute is open.
2. The other party posts responses and uploads evidence (images/PDF, max 5 MB).
3. Admin reviews the transaction, responses and evidence, then records a decision:
   `refund_buyer`, `release_seller`, or `no_action`. The payment status is updated accordingly.

## Payment simulation limitations

Payments are **simulated only**. No real money is charged, held, released, or refunded,
and no card details are collected or stored (the payment page has a single
"Simulate payment" button). `PaymentController` is kept
separate so a real escrow-capable gateway (checkout + webhook) can be connected later;
today it only records `pending / held / released / refunded / failed` statuses and a reference.
Delivery OTPs are emailed to the buyer (with the `log` driver they land in
`storage/logs/laravel.log` — see above) and are **never displayed on the page** or stored in
plain text: only bcrypt hashes are kept, expiring after 10 minutes, single-use, max 5 attempts.

## Database structure

`users` (with `role`: buyer/seller/admin), `products`, `transactions` (agreement snapshot +
token + status), `payments`, `deliveries`, `delivery_otps`, `disputes`,
`dispute_evidence`, `dispute_messages`, `notifications` — plus Laravel's default
`sessions/cache/jobs/password_reset_tokens`. All relationships use foreign keys; uploaded
files are stored on disk with only their path in the database.

## Project structure (simple on purpose)

- `app/Http/Controllers` — Auth, Dashboard, Product, Transaction, Payment, Dispute, Admin, Notification
- `app/Http/Middleware/RoleMiddleware.php` — `role:buyer` / `role:seller` / `role:admin`
- `app/Models` — one model per table
- `resources/views` — Blade pages grouped by area (public, auth, buyer, seller, admin, …)
- `routes/web.php` — all pages and actions

## Tests

```powershell
php artisan test
```

Feature tests cover registration/login redirects, role permissions, product + transaction
creation, agreement acceptance, simulated payment, OTP delivery confirmation (incl. duplicate
prevention), dispute creation with evidence, blocked OTP during disputes, and admin
refund/release decisions.
