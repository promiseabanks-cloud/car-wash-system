# 1904 Solutions handover for Claude

**Production snapshot taken 14 December 2026, Africa/Lagos**

## Where Codex picked up

Claude had built the platform, staff roles, Counter, payments and the customer display. Codex began on 11 December with an XP-80 receipt that printed the staff interface and used an extra sheet. Work continued through Novamira on the live network. The earlier [12 December continuity note](https://github.com/promiseabanks-cloud/1904-Solutions-Website/blob/main/1904-Claude-Continuity.md) has printer calibration and pairing details. In this snapshot the active public theme reports 0.9.3 and the plugin header reports 0.20.0. Compare the deployed sources and version headers independently.

## Start here

1904 is a WordPress Multisite installation on Lytehosting. The public theme is in [1904-Solutions-Website](https://github.com/promiseabanks-cloud/1904-Solutions-Website). The shared business plugin and production extensions are tracked in [car-wash-system](https://github.com/promiseabanks-cloud/car-wash-system). The product uses one WordPress network and shares core tables. Confirm the active site and user's department before inspecting or changing records.

| Site ID | Host | Purpose |
| --- | --- | --- |
| 1 | 1904solutions.com | Public website and Café menu |
| 2 | app.1904solutions.com | Customer app, bookings, wallet and order flow |
| 3 | admin.1904solutions.com | Staff, POS, Café stations, Car Wash and Finance |
| 4 | clock.1904solutions.com | Staff clock |

The live theme folder is `wp-content/themes/1904`. The website repository historically uses `theme/1904-solutions` as its source folder. The plugin is installed as `wp-content/plugins/1904-core` and is network activated. The recovered extension files are tracked under `deployment/wp-content/novamira-sandbox/` and the must-use code under `deployment/wp-content/mu-plugins/` in the app repository. Deployment paths are significant. Some extensions run on every WordPress request through Novamira and hook into the core plugin. A normal plugin install alone does not install these extensions.

## Work completed

- **Café counter and printing.** Dedicated print layout and printer setup guide, customer and cashier receipts as separate print jobs, customer names and waiter attribution, parked orders, payment method correction, order edits, password confirmation, edited-order notices, and full or partial refunds. The tested XP-80 profile used 72 mm printable width on 80 mm paper, 0 mm before, 15 mm after each job, cut per job and Paper Saving Both. See `1904-receipt-*.php`, `1904-open-orders.php`, `1904-cafe-waiters.php`, `1904-payment-edit.php`, `1904-edit-order.php`, `1904-edit-alerts.php` and `1904-refunds.php`.
- **Customer display and QR menu.** Paired display setup, order and payment states, a personalised greeting, and a Done action that returns the cashier to the counter and releases the display. The animated menu work was retained for later use when the lighter menu list was preferred. QR menu baskets use short pickup codes, names and dining choices. See `1904-screen.php`, `1904-greetings.php`, `1904-display-done.php`, `1904-order-flow.php`, `1904-qr-menu.php` and `1904-fulfil.php`.
- **Stations and staff.** Shared staff roles include Waiter, Head Chef, Chef, Assistant Chef and Barista. Café Manager replaced the earlier Kitchen Manager label in the staff experience. Station pages prioritise the current order, track fulfilment, report product demand and help track pastry batches and stock. Order alerts use Web Push for opted-in devices, with a separate sound preference. Staff tools include profile and password settings. Head Chefs may add Chefs. See `1904-kitchen.php`, `1904-cafe-service.php`, `1904-station-push.php`, `1904-install.php` and `1904-staff-tools.php`.
- **Finance and oversight.** Finance is in main navigation for eligible staff, with revenue, expenses, profit and loss, approvals, procurement, payments, reconciliation, role assignment and department views. The demo and Super Admin “View as” tools are available. Treat View as as read-only. Car Wash clerks and admins get a read-only view of washer earnings. Management can confirm washer pay. Review `1904-finance-hub.php`, `1904-finance-view.php`, `1904-departments.php`, `1904-preview.php` and `1904-transaction-dates.php`.
- **Tax.** Finance → Tax has independent Café VAT (7.5%) and consumption tax (5%) switches. The implementation adds enabled taxes to Café prices and excludes bottled water. Each transaction can store its original rates and tax breakdown. Whole-naira payment rounding is recorded separately. Partial refunds allocate tax proportionally. At handover both Café switches and both Car Wash switches were off. Report and receipt state comes from the saved transaction. See `1904-z-tax.php` and `1904-tax-rates.php`. Confirm the business's tax policy before enabling any new scope.
- **Missed washes.** Car Wash clerks and managers can record an already paid walk-in against the original Lagos service date and time with a reason and audit record. Duplicate checks use the service date. The feature emails the CEO and Super Admin and supports audited service-date corrections. Wallet debits are excluded from this historical workflow. See `1904-missed-wash.php`.
- **PWA and speed.** Quick Cash uses local encrypted queues, reconciliation and order IDs to avoid duplicate saves. Installed-app assets and manifest handling were updated. Authenticated pages and live orders need fresh responses. See `1904-offline.php`, `1904-install.php` and `1904-speed.php`.
- **Chowdeck.** The live website is the source for item names, prices and product photos. At last reconciliation 40 priced live items matched Chowdeck. Three current items lacked verified website photos: 1904 Cheesy Chilli Dogs, 1904 Club Sandwich and Sweet Stack Combo. Fourteen older listings were selected for permanent removal, pending explicit confirmation at that point. Verify the merchant dashboard before mutating it. The import and availability state live in Chowdeck, not in Git. Use the existing listing reference when updating items.

## Where to make changes

| Concern | Starting point |
| --- | --- |
| Core routing and permissions | `includes/shell.php`, `includes/access.php`, `includes/units.php` |
| Café sales and online orders | `includes/cafe.php`, `includes/cafe-online.php`, `includes/cafe-screens.php`, `assets/cafe.js` |
| Car Wash and washer payroll | `includes/washes.php`, `includes/wash-edit.php`, `includes/washers.php` |
| WordPress table and data shapes | `includes/db.php` and per-feature schema setup |
| Theme homepage, Café and styling | Website repository under `theme/1904-solutions/` |
| Feature modules (formerly the Novamira sandbox, moved into the plugin 2026-12-14) | App repository `includes/modules/`, see `docs/MODULES.md` and `docs/FOR-CODEX.md` |

Look at both the core and overrides. Checkout, receipt, service worker, date and navigation behaviour may be modified by hooks even when the core file remains unchanged. Some overrides match script text or guard a template by hash. When updating the base plugin, recheck the hook priority, anchor and fallback behaviour. Keep real dates in Lagos time, verify role and department permissions on the server, and preserve the transaction's original prices, tax and audit information.

## Deploy and verify

1. Pull both repositories before editing. Check the active theme and plugin paths, live extension list and target site. Compare production against Git before overwriting.
2. Stage changes and take a restorable backup. Test PHP syntax, JavaScript syntax where applicable, and the normal user flow without a real payment or external alert.
3. For a sales change verify Café POS, online and QR baskets, printed and emailed receipts, Quick Cash sync, refunds, finance reporting and customer display. For station changes verify a registered device gets a real system notification. Test permissions with a simulated role before using a live staff account.
4. Deploy exact reviewed files through the applicable hosting or Novamira workflow. Check that the live files match the committed source, verify the affected dashboard, and record any configuration or data operation as a handover update.
5. Commit and push every future change to the relevant repository. If an urgent live hotfix comes first, capture it in Git during the same work session and record the deployment and verification.

## Production state outside Git

WordPress content, roles and per-user grants, menu prices and image assignments, customer data, receipts, orders, stock, finance records, PWA device subscriptions, uploaded media and the hosting/DNS configuration are operational state. Back these up through their own systems. Never commit credentials, private VAPID keys, payment keys, WordPress config, customer exports, browser profiles or raw databases. Use a staging copy with mail, payments and push delivery disabled for tests.

Cloudflare and Lytehosting settings are managed separately. An apex proxy switch was planned for a Lagos overnight window. Verify actual DNS and TLS state before assuming it ran. VPS migration and hosting-panel selection were discussed and deferred.

## Verification and open checks

- Confirm mobile spacing on actual devices and test phone alert delivery from an opted-in station.
- Verify final paid totals, independent tax settings, partial refunds and the first live missed-wash alert before using them for financial close.
- Confirm Chowdeck off-menu cleanup and review the three current listings missing official photos.
- Restore a backup in staging before any server migration. Production was captured from live source files, without reconstructing individual work-session commits.
