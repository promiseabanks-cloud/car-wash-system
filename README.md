# 1904 Core

WordPress plugin powering the 1904 Solutions car wash system.

Network-activated across the 1904 Solutions multisite. It provides the customer
app (bookings, vehicle garage, wallet) and the staff app (wash logging, clerk
tracker, customers, reports, expenses, washers and weekly pay), plus wash types
and pricing, Paystack wallet top-ups, role-based access and email alerts.

## Layout

- `1904-core.php` — plugin header, constants and includes.
- `includes/` — feature modules (washes, wallet, washers, staff screens, REST,
  settings, security, etc.).
- `assets/` — the app shell styles/scripts (`app.css`, `app.js`, `sw.js`),
  icons and email assets.
- `templates/` — the full-screen app shell template.

## Install

Copy this folder to `wp-content/plugins/1904-core/` and Network Activate it.
Requires WordPress Multisite and PHP 8.0+.
