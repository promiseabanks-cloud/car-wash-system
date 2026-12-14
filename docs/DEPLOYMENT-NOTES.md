
## 2026-12-14 Chowdeck link, phase A (Claude)
- New `includes/chowdeck.php` (live md5 4a4fa7d4) and `assets/chowdeck.css`. Screen: admin app, Cafe > Payments, `?tab=cafe_pay&view=chowdeck`, super admin only. Required from `cafe-gokada.php`.
- Hooks: `cafe-admin.php` (route to the screen), `cafe.php` and `cafe-online.php` (a pastry stock guard right after the sold-out check).
- Network options (private, not in Git): `c1904_cd_key`, `c1904_cd_ref`, `c1904_cd_whsec`, `c1904_ps_on` (OFF), `c1904_ps_items`, `c1904_cd_map`, `c1904_cd_log`.
- Webhook: `/wp-json/c1904/v1/chowdeck`, checks `x-chowdeck-signature`; logs events only, no order import yet.
- Pastry stock = batches recorded on the kitchen form (options `k1904_batch_<day>_*`) minus paid sales; resets each day; once switched on, sold-out follows it on the site, counter and Chowdeck.
- Backup: `wp-content/1904-backups/chowdeck-a-20261214214007`.

## 2026-12-14 Settings hub (Claude)
- New `includes/settings-hub.php` (live 53ae587f) and `assets/settings-hub.css`. Screen `?tab=more&view=settings`, for super admin and managers; cards appear only for what the person may open (prices, staff, cafe, card payments, Gokada, Chowdeck, finance, Codex's finance staff/tax pages, HR, receipt printers, profile).
- Hooks: `templates/shell.php` adds a Settings item before More in the sidebar (hidden in the phone tab bar), `includes/staff-screens.php` routes the hub and puts a Settings link at the top of More, `includes/ui.php` has a `settings` icon, `cafe-gokada.php` requires the hub.
- Backup: `wp-content/1904-backups/settings-hub-20261214214800`.

## 2026-12-14 modules moved into the plugin
31 sandbox files copied byte-identical to `includes/modules/`, loaded by `includes/modules.php` (required at the end of `cafe-gokada.php`). Sandbox copies disabled with Novamira's marker files (`.<file>.disabled`); remove the markers and `includes/modules.php`'s require to roll back. Kill switch: `wp-content/1904-modules.off`.
