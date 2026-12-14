# 1904 Core

WordPress plugin powering 1904 Café, Car Wash, the customer app and staff operations. See [the Claude handover](docs/CLAUDE-HANDOVER.md) for the production layout and current features.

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
Requires WordPress Multisite and PHP 8.0+. Production extensions are tracked under `deployment/wp-content/`. Review their load order and installation steps in the handover before deploying.
