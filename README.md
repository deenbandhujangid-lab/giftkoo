# Giftkoo — corporate gift voucher platform

**Laravel 12** (backend, PHP 8.2+) + **React** (frontend) + **MySQL**.
Runs on normal PHP hosting such as Hostinger — no Node server is needed on the live site.

```
giftkoo/
  laravel/    the application. THIS folder is what goes on the server.
  frontend/   React source code. "npm run build" puts the finished website into laravel/public.
```

## How it works

```
Super admin  -> creates company -> recharges company wallet
Company      -> sends Giftkoo vouchers to employees (manual or bulk CSV) -> wallet is debited
Employee     -> gets email with Giftkoo code + PIN -> signs up / logs in -> enters code + PIN
             -> chooses brand + value -> brand voucher code is shown + emailed + saved in My Account
```

A Giftkoo voucher can be used in parts: ₹1,000 can become Amazon ₹500 + Flipkart ₹500.
Brand vouchers come from stock that the super admin uploads (Brands & Stock).

## Run on your computer

First time (MySQL must be running in XAMPP, with an empty database named `giftkoo`):

```
npm run setup                                  packages for laravel and frontend
cd laravel
php artisan migrate --seed                     creates tables + prints the super admin password
php artisan db:seed --class=DemoSeeder         optional: sample brands and templates
```

Then, from the `giftkoo` folder:

```
npm start
```

Builds the React site and starts Laravel. Open **http://localhost:8000**

While changing React code (page refreshes itself on save) use two terminals:
`npm run dev:backend` and `npm run dev:frontend`, then open http://localhost:5173

Settings (database, email, voucher validity) are in `laravel/.env`.

### Emails

While `MAIL_MAILER=log` in `.env`, no real email is sent. Every email is saved in
**Super Admin → Email Log**, where you can open it and read the code/PIN — enough for testing.
For real emails set `MAIL_MAILER=smtp` and fill `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`.

## Put it on Hostinger

1. On your computer run `npm run build` (the website is now inside `laravel/public`).
2. Upload everything **inside** `laravel/` (including `vendor/`) into `public_html`.
3. In `public_html` create a file named `.htaccess` with these two lines, so visitors only reach the `public` folder:
   ```
   RewriteEngine On
   RewriteRule ^(.*)$ public/$1 [L]
   ```
4. In hPanel create a MySQL database, then edit `.env` on the server:
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain.com
   DB_DATABASE=...   DB_USERNAME=...   DB_PASSWORD=...
   SESSION_SECURE_COOKIE=true
   MAIL_MAILER=smtp  (+ your Hostinger email SMTP details)
   ```
5. Create the tables — either with SSH: `php artisan key:generate`, then `php artisan migrate --seed --force`
   — or without SSH: export your local `giftkoo` database in phpMyAdmin and import it on Hostinger.
6. PHP version must be 8.2 or newer (hPanel → PHP Configuration). Folders `storage/` and `bootstrap/cache/` must be writable.

Important: `APP_KEY` in `.env` encrypts voucher PINs and brand codes. Choose it once before real
data is added and never change it afterwards. If you import the local database, keep the same `APP_KEY`.

(These steps follow the usual Hostinger + Laravel setup; they have not been run on a real Hostinger account yet.)

## Logins (one login page for everyone: `/login`)

| Role        | Created by                    | Goes to     |
|-------------|-------------------------------|-------------|
| Super admin | `php artisan migrate --seed`  | `/admin`    |
| Company     | Super admin (Companies → New) | `/company`  |
| Employee    | Signs up on the website       | `/account`  |

## Where the code is

```
laravel/
  .env                                   settings
  routes/web.php                         every address of the site, in one list
  app/Services/VoucherService.php        ALL money / voucher rules (recharge, issue, redeem, cancel)  <- read this first
  app/Services/Mailer.php                email sending + email design
  app/Http/Controllers/
    AuthController.php                   login, sign up, logout, change password
    AdminController.php                  super admin only
    CompanyController.php                company only
    EmployeeController.php               employee only
    SharedController.php                 send voucher, voucher list, templates (admin AND company)
  app/Http/Middleware/RequireRole.php    who may open which part
  app/Http/Middleware/ApiRules.php       JSON-only rule + money as numbers
  app/Models/                            one small class per table
  database/migrations/                   the tables (comments explain each one)
  database/seeders/                      first admin login, demo data
  public/                                built website + uploaded company logos

frontend/src/
  App.tsx        list of all pages and who may open them
  api.ts         the one place that calls the backend
  auth.tsx       who is logged in
  ui.tsx         shared helpers (money format, data loading, messages, CSV)
  layouts.tsx    sidebar layout (panels) and top-menu layout (website)
  style.css      the one stylesheet
  pages/site/    Home, Login + Register, Redeem, Account
  pages/admin/   Dashboard, Companies, Recharge, Brands, Lists (Redemptions, Employees, Email Log)
  pages/company/ Dashboard, Wallet, Profile
  pages/shared/  SendVoucher, Vouchers, Templates (admin AND company)
```

## Safety rules built in

- Wallet debit and voucher creation happen in one database transaction with the wallet row locked,
  so a company can never spend more than its balance.
- Resending an email never creates a new voucher or a second debit. A send request that arrives
  twice (double click) is only processed once.
- Two employees can never receive the same brand code.
- Voucher PINs and brand codes are stored encrypted. Panels never show a voucher PIN and show
  only the last 4 characters of brand codes.
- A voucher locks after 5 wrong PIN attempts (super admin can unlock it).
- The server checks the role on every request; a company only ever gets its own data.

## Not included yet

- Forgot-password by email (super admin can reset an employee/company password).
- Email / mobile OTP verification at sign up.
- Automatic brand vouchers from a supplier API (Xoxoday / GyfTR) — stock is uploaded manually.
- Multiple countries / currencies — everything is in ₹.
- Bulk upload accepts `.csv` only (not `.xlsx`).
- Bulk emails are sent one by one during the request; for very large batches on shared hosting,
  send in smaller files (a few hundred rows).
