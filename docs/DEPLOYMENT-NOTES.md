
## 2026-12-14 Chowdeck link, phase A (Claude)
- New `includes/chowdeck.php` (live md5 4a4fa7d4) and `assets/chowdeck.css`. Screen: admin app, Cafe > Payments, `?tab=cafe_pay&view=chowdeck`, super admin only. Required from `cafe-gokada.php`.
- Hooks: `cafe-admin.php` (route to the screen), `cafe.php` and `cafe-online.php` (a pastry stock guard right after the sold-out check).
- Network options (private, not in Git): `c1904_cd_key`, `c1904_cd_ref`, `c1904_cd_whsec`, `c1904_ps_on` (OFF), `c1904_ps_items`, `c1904_cd_map`, `c1904_cd_log`.
- Webhook: `/wp-json/c1904/v1/chowdeck`, checks `x-chowdeck-signature`; logs events only, no order import yet.
- Pastry stock = batches recorded on the kitchen form (options `k1904_batch_<day>_*`) minus paid sales; resets each day; once switched on, sold-out follows it on the site, counter and Chowdeck.
- Backup: `wp-content/1904-backups/chowdeck-a-20261214214007`.
