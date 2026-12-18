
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

## 2026-12-18 cafe inventory consumption tracker (DRAFT, not deployed)
- New module `includes/modules/inventory.php` (prefix `ivc_`) + `assets/inventory.css/.js`. Screens under the Stock area of the Expenses tab: `?tab=expenses&rq=inv&iv=home|count|sheet|upload|buy|items` (routed from `c1904_rq_route`, tab + bar link added in `requisitions.php`).
- Own tables via own migration (site option `c1904_ivc_db`=1): `ivc_meta` (latest cost, reorder level), `ivc_buys` (purchases: EXCEL/MANUAL/OPENING/REQ), `ivc_close` (morning counts with opening, bought, used, value). Item list reuses `inv_items`. Option `ivc_hashes` = imported file hashes (duplicate-upload guard).
- Rule: used = opening + bought - closing; yesterday's closing is today's opening; value at weighted average cost. Reorder alert email (accountant, HR, CEO) when a count takes an item to its reorder level.
- Hook: `requisitions.php` fires `c1904_rq_item_stocked` when a bought requisition line is added to stock; the module records it as a purchase.
- Roles: count = accountant + CEO/super admin; purchases/upload/items = accountant, HR, CEO; view = anyone who can see requisitions.

## 2026-12-18 (later) inventory sidebar + fuel as an item (DRAFT, not deployed)
- Sidebar: new button "Inventory" (icon `box`) via filter `c1904_staff_nav` (one line in `includes/shell.php`, handler in `modules/inventory.php`). HR and accountant get it in place of the old Stock button (Stock check is a tab inside Inventory). CEO, managers, CFO get it before More. Not in the cafe app nav.
- Daily sheet shows what the cafe sold that day (counter + website from `cafe_orders` lines, Chowdeck from `chowdeck_orders.items`, Lagos day) and material cost % of sales. Overview: hero value, 7-day used bars, reorder cards, search. Upload page offers Excel upload or type by hand, plus a blank template (`?ivc_tpl=1`).
- Expenses: Fuel is no longer a category. New group "Running costs" with items Petrol, Diesel (LITRES) and Cooking gas (KG), seeded once by `modules/expense-framework.php` (option `exf_seed`); it also strips "Fuel" from option `c1904_expense_categories`. An expense whose item is fuel (name matches fuel/petrol/diesel/pms) stores litres = item quantity, can never be "Both", and counts in the Fuel by side panel (`c1904_is_fuel_row`). Old expenses with category Fuel are unchanged. Requisitions: fuel items cannot be General. Category order is now food, supplies, equipment, running costs, water, electricity, then custom.
- Files touched: expenses.php, expense-extras.php, expense-day.php, expense-items.php, requisitions.php, shell.php, ui.php, assets/expense-extras.js.
