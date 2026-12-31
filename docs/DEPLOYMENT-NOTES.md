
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

## 2026-12-14 takeout pack fee
One flat fee per counter takeout order (default 700 naira, site option `c1904_takeout_fee`, editable under Settings > Cafe counter; 0 = off; `c1904_takeout_since` = start time). Stored as an order line id 0 "Takeout pack fee". Code: `includes/takeout-fee.php`; hooks in `cafe.php` (`c1904_cafe_create_order`), `assets/cafe.js` (`sum()`), `modules/z-tax.php` (`t14_counter`), `modules/offline.php` (`oc19_save`, quick cash; a queued sale made before the change still syncs without the fee), `modules/edit-order.php` (fee kept out of the editable lines and recomputed on edit; orders older than the fee start never gain it). Website orders have no takeout choice and carry no fee. Live backup `1904-backups/takeout-20261214222450`. Tested on live with rolled-back dummy orders.

## 2026-12-17 takeout freeze fix (not yet deployed)
Switching a counter line from Eat in to Takeout froze the page. Cause: `takeout-fee.php` watched the cart lines with a MutationObserver and re-painted the counter whenever the dining selects looked different. The re-paint rebuilds the lines (and wipes the selects for a moment), which looked like "takeout turned off", which re-painted again, in an endless loop. Fix: the fee script now ignores the half-built state (rows without selects), debounces, and stops after 4 redraws a second. The fee itself is unchanged: one flat 700 naira (`c1904_takeout_fee`, Settings > Cafe counter) per takeout order, shown in the total with a note. Deploy file: `includes/takeout-fee.php` only. Browser reproduction rig: lines/selects harness with the patched cafe.js, fee script and fulfil script.

## 2026-12-17 Pastry sync, batch numbers, send to kitchen before payment
- modules/pastry-sync.php: stock re-syncs within 20 s of any change; counter shows "N left" and refreshes.
- modules/kitchen.php: batch number guard (First..Eighth; a number already recorded for that pastry/day is refused).
- modules/kitchen-presend.php (new): counter "Send to kitchen" button; ticket option kq19_pre_<uuid>, sent tracker kq19sent_<order_key>; kitchen.php subtracts already-sent quantities when the paid order arrives (same order_key), so nothing is cooked twice. Live kitchen.php md5 48e49e1b, presend 7f5a459b. Backup 1904-backups/takeout-freeze-20261217/kitchen-before-presend.php.

## 2026-12-27 Offline wash log and speed pass (LIVE 22:19 Lagos)
- New `includes/modules/offline-wash.php` (ow19_), `assets/offline-wash.js`, `assets/offline-wash.css`. The log form saves through `?ow19=save`; with no answer from the server the wash waits in IndexedDB `1904Wash` and is sent later, once, with its real time (max 7 days). Wallet payments, edits and missed washes still need the internet.
- `includes/modules/install.php` (service worker): serves the saved blank log form (Cache Storage `wash19`) when a page cannot load, or after 9 s of waiting on the log; navigation preload on.
- `c1904_record_wash()`, `t14_wash()`, `c1904_wash_logged_today()` and `c1904_duplicate_wash_error()` take an optional time/day. Without it they behave as before.
- Speed: the two app fonts are served from `assets/fonts/` instead of Google; Reports shows the newest 40 washes with "Show all"; car wash only staff no longer load the cafe order and rider files.
- No table or setting changes. Data: transients `ow19_<md5>` (30 days).
- Backup: `/home/s1904/1904-backups/offline-wash-20261227/`. Undo: delete the module, copy the old files back, then delete the two new assets and `assets/fonts/`. Washes still waiting on a device then stay there until the feature returns, so check for waiting washes first.

## 2026-12-30 1904 Membership and QR check-in (LIVE 2026-12-30 19:53 Lagos)
- Backup of the 41 plugin and theme files it replaced, plus `cafe-desks.php`: `/home/s1904/1904-backups/membership-20261230/old/` (`plugin/`, `theme/`). `new/manifest.json` there lists the md5 of every file before and after. The new files were put on the test copy too, but its pages were not opened: Promise chose to go live without that check.
- Replaces the co-working desk plans (day pass, Regular, Resident), which were built but never switched on. `includes/cafe-desks.php` is gone. Its empty tables and options (`c1904_cafe_plans`) stay in the database untouched.
- New modules `membership.php` (rules and money), `membership-app.php` (Member tab, check-in), `membership-staff.php` (Member QR button, Members screen, free wash on the wash log), `membership-mail.php` (emails). Assets `membership*.css/js`, `jsqr.min.js` (reads the code with the phone camera, Apache 2.0), `assets/email/member-*.jpg`.
- Tables `1904_members`, `1904_member_visits`, `1904_member_washes` are created on the first request. They hold account ids and dates, no names or phones.
- Rules: site option `c1904_member` (on, price 32000, washes 4, gap 7 days, wash "Normal wash", vehicles, low wallet 5000). The CEO and super admins change them on Cafe > Members > Price and rules.
- A membership is 30 days after the day it is bought, per month: bought on 30 December, the last day is 29 January. Renewing early adds the days on the end.
- A membership sale is one `1904_cafe_orders` row with source MEMBER, so sales, finance and tax screens count it once. It never goes to the kitchen. Voiding it on the Sales screen ends the membership and puts wallet money back.
- A free wash is saved at 0 naira with payment `MEMBER`; the washer's 40% is worked out on the wash's normal price.
- Every account gets a short 1904 ID in user meta `c1904_short_id` the first time it is shown. The long 1904-00012 number still finds the customer.
- New hooks: `c1904_wallet_moved` (wallet.php), `c1904_cafe_order_voided` (cafe.php), `c1904_customer_welcome` (emails.php), `c1904_mb_started`.
- Daily job `c1904_mb_daily`, 9 am Lagos, on the staff site.
- Undo: put the old files back and delete the four modules. The tables can stay. Members who already paid would then need to be looked after by hand, so check `1904_members` first.
- Goes with the website change that adds the /membership/ page.

## 2026-12-30 Check out, QR on the customer screen only, Work as a role (LIVE 2026-12-30 20:27 Lagos)
- One QR for both: the first scan of the day checks in, the next checks out, a third brings the person back in. Still one visit a day. A second scan within 10 seconds is the same scan. "I am still here" undoes a check-out for 10 minutes. A new day always starts with checking in. `1904_member_visits` gets `out_at` and `moved_at` (added by itself, `c1904_member_db` = 2).
- Member QR never shows on the staff device. It goes to the linked customer screen, or the only one that is on; with several it asks once; with none it helps turn one on (second monitor, or a tablet's code).
- New `includes/modules/work-as.php` + `assets/work-as.css`: super admins only. Role, side and finance access are answered from the chosen role for that browser's log-in; nothing is written to the account. Sales are real and carry the person's own name.
- Undo: put the old files back and delete the two new ones. The two extra columns can stay.
- Backup: `/home/s1904/1904-backups/membership-inout-20261230/` (`old/`, `new/manifest.json`).

## 2026-12-30 1904 Desktop: member code and slides on its own customer screen (LIVE 2026-12-30 21:23 Lagos, app 0.2.32)
- The desktop app draws its own customer screen and the website could not reach it: Member QR said "No customer screen is on", and the slides only ran after the Counter page itself (`/?tab=cafe`) had been open. Its page also blocked photos from 1904solutions.com.
- App (`desktop/`): `window.desktopScreen.member()` takes the code from the counter page and shows it on a second display only (never on the cashier's); greets people as they scan. The menu is read from the public customer screen feed every 10 minutes and kept in `screen.json`, so slides run on every page, from start-up and offline. The Counter counts at `/` too. Thank-you shows straight from the receipt page. The customer screen reopens if it was on last time. Fonts are bundled.
- Site: `membership-staff.php` (`show` with `desk` returns the code to a signed-in cashier's app) and `membership-staff.js`. App versions before this one get "Update the 1904 app".
- After each build: rewrite `uploads/1904-desktop/latest.json`.
- Backup: `/home/s1904/1904-backups/desktop-qr-20261230/`.

## 2026-12-30 Dark mode on the cafe side (LIVE 21:40 Lagos)
- `assets/cafe-app.css` only: selected chips, payment button, initials, best seller numbers and red buttons are readable in dark mode; links use the cafe green. Backup `1904-backups/dark-mode-20261230/`.

## 2026-12-30 Member check-in without internet (LIVE 21:52 Lagos, app 0.2.35)
- New `modules/membership-offline.php` (c1904_mbo_). `?oc19q=members` gives the app the member list (first name, ID, end date, washes, in or out today; no phone numbers) and a pass to sign codes with. `?oc19q=visit` takes a check-in made offline: once per key, at most 7 days old, only for a membership that ran that day. A late entry never undoes a newer scan; it can only make the first arrival earlier.
- Signed code: `D` + counter + five-minute slot + signature, accepted by `c1904_mb_key_ok()` for about ten minutes. The pass changes daily and works for two more days. A phone with its own data can therefore check in while the counter is offline. A phone on the cafe Wi-Fi has no internet, so the cashier types the ID.
- App: `desktop/members.cjs` (code, QR, in or out), `ui/members.js` (button, bar, Members view). The list is refreshed only after someone opens a page or scans, never on a timer, so an unused counter still signs out by itself. Kept encrypted on the PC and wiped at sign-out.
- Order of going live: website files first, then `latest.json`. Undo: put back `membership.php`, `offline-queue.php`, `membership-staff.js` and delete `membership-offline.php`. Backup `1904-backups/offline-members-20261230/` (`old/`, `latest.json`).

## 2026-12-31 Unslop look (LIVE 2026-12-31 ~08:50 Lagos, PR #22)
- New `includes/modules/unslop.php` + `assets/unslop.css` (loaded last, head and again in the footer). 8-point spacing and four text styles applied across 27 stylesheets; tokens at the top of `assets/app.css`. Emoji and glyph icons swapped for the outline set (welcome email, close buttons, Gokada checks). No new tables or options except the off switch `c1904_unslop_off`.
- Off: `define( 'C1904_UNSLOP_OFF', true )` or set option `c1904_unslop_off` to 1. That removes colour, glass and type from unslop.css; the snapped spacing stays.
- Undo fully: put back the files in `/home/s1904/1904-backups/unslop-20261231/old/` and delete `modules/unslop.php` and `assets/unslop.css`.
- Live base was main plus PR #19 for `app.css` and `app-sides.css` (the only drift); both were replaced by the unslop versions, which carry the same shadow change.
- Not verified on logged-in screens from the build container (no login); verified 200 and no errors on app. and admin. login pages.

## 2026-12-31: light and dark pass over both apps (LIVE 10:03 Lagos)

- `assets/unslop.css`: `--accent-text` token (accent used as text, lifted in dark), stronger soft glass, phone nav pill as wide as its label, tidy-ups. `assets/unslop.js` (new) bends the light under the phone bars on Chromium only; other browsers keep the frosted look.
- New `includes/modules/theme-pages.php` + `assets/theme-pages.css`: dark theme for the pages that print their own HTML.
- `includes/modules/install.php`: the install tags were put before EVERY `<title>`, including the tooltips inside SVG charts, which blanked the Chowdeck charts. Only the page's own title now.
- `assets/app.js`: counting numbers keep their own format (Items sold showed a naira sign).
- Undo: put back the files in `/home/s1904/1904-backups/theme-pass-20261231/old/` and delete `modules/theme-pages.php`, `assets/theme-pages.css`, `assets/unslop.js`.
