# Feature modules (includes/modules/)

On 2026-12-14 the 31 files Codex had written to `wp-content/novamira-sandbox/` were moved into the plugin as `includes/modules/<name>.php`
(the `1904-` prefix was dropped; contents are byte-identical). `includes/modules.php` loads them alphabetically on `plugins_loaded` priority 0.
The sandbox copies are disabled on the live site (Novamira "disable file" marker), not deleted, so rolling back is: delete
`includes/modules.php`'s require line in `cafe-gokada.php`, or create `wp-content/1904-modules.off`, and enable the sandbox files again.

Kill switch: create `wp-content/1904-modules.off` (or `define('C1904_MODULES_OFF', true)`) and every module is skipped; the core keeps working alone.
A module that throws while loading is skipped and listed in site option `c1904_modules_err`.

| Module | Prefix | What it does | Data it owns |
|---|---|---|---|
| cafe-service, cafe-waiters | cafe1904_, w19_ | Waiter/service role, waiter menu, table service | options cafe1904_waiter_order_<id>, cafe1904_waiter_profiles |
| chuchu | chu_ | Chuchu voice/text assistant bar in the staff app. Overseers (super admin, CEO, admin) get totals-only answers from Gemini (sales, expenses, profit, concerns); floor staff get navigation help only. Settings card under Devices and account | options chu_on, chu_key (secret), chu_model, chu_ceo_title; assets/chuchu.js and .css |
| christmas | xm_ | Christmas look on the website and every app, 1 December to 6 January, with an off switch in Settings | option c1904_xmas |
| departments | dm19_ | Department views and pay view | reads rq tables, options kq19_close_, m14_record_ |
| design, screen, display-done, greetings, order-flow | ds19_, cxds_, cx1904_, cxflow_ | Customer screen design, pairing, "done" display, greeting, order flow tweaks | option cxds_design_ |
| edit-order, edit-alerts, payment-edit, refunds | oc1904_, audit1904_, counter1904_, rf19_ | Edit a sale, alert on edits, change payment method, refunds | options oc1904_log_/rev_, counter1904_history_ |
| health | hl_ | Health page `/wp-json/c1904/v1/health` for outage alerts (200 or 503) | transient hl_state |
| finance-hub | fh_, fx19_ | Requisition workflow with approvals, procurement, internal control, budgets, reconciliation | reuses tables rq, rq_items, rq_log, rq_files, inv_items; options fh_budget_*, fh_limit, fh_routed |
| requisition-edit | rqe_ | Fixing mistakes in purchase requests: edit, fix and send again, cancel, send back, correct purchase figures. Called by finance-hub | none, writes rq, rq_items, rq_log |
| finance-view | fv_ | Finance reports by job role | reads finance_audit, rq |
| fulfil | dining1904_ | Eat-in / takeout per line at the counter | option dining1904_<orderId> = [itemId => takeoutQty] |
| install, preview, privacy, staff-tools, speed, station-push | staff1904_, pv19_, sol1904_, st26_, fast1904_, kb19_ | App install prompt, preview mode, privacy headers, staff tools and demand, speed, push to stations | options kb19_keys, kb19_sub_, c1904_idle_mode |
| kitchen | k1904_, kq19_ | Kitchen board, pastry batches ("ready now"), HR attendance form | options k1904_batch_<day>_<uuid> = [id,name,time,qty,actor,by,recorded], k1904_people |
| membership, membership-app, membership-staff, membership-mail | c1904_mb_ | 1904 Membership: one plan, paid from the wallet or at the counter; short 1904 ID (two letters and 2 to 3 digits) for every account; free washes; one QR on the customer screen to check in and out; members list; joining, reminder and low wallet emails | tables 1904_members, 1904_member_visits, 1904_member_washes; site options c1904_member (rules), c1904_member_db; user meta c1904_short_id; site transients c1904_mb_s_*, c1904_mb_k_*; daily job c1904_mb_daily (staff site, 9 am) |
| membership-offline | c1904_mbo_ | Member check-in while the counter has no internet: list and signing pass for the desktop app, signed codes, late check-ins (through offline-queue) |
| wrapped | wr_ | 1904 Wrapped: the year in review for staff at 1904solutions.com/wrapped/<key>. Reads washes, cafe orders, kitchen batches and tickets, waiter tags and clock-ins; numbers refresh every 10 minutes. No key, no page | site option c1904_wrapped_key (delete it to close the page), site transient c1904_wrapped2; assets/wrapped.js, wrapped-audio.js, wrapped.css, wrapped-og.png, assets/wrapped/ (photos, music, GSAP). Notes: docs/wrapped/ |
| unslop | c1904_unslop_ | The "unslop" look: semantic colour tokens, 4 text styles, 8-point spacing, outline icons, Liquid Glass on the floating layer only (assets/unslop.css, loaded last) | off: define C1904_UNSLOP_OFF or option c1904_unslop_off=1 |
| theme-pages | c1904_tp_ | Dark theme and a sun/moon switch for the stand-alone staff pages that print their own HTML (Finance desk, Kitchen, Barista, Cafe Manager, Waiter, Preferences, Demand) (assets/theme-pages.css) | off: define C1904_THEME_PAGES_OFF. Theme choice is localStorage `c1904-theme`, same as the main app |
| work-as | c1904_wa_ | "Work as a role": a super admin really works as any staff role in this log-in, under their own name (unlike "View as", which only looks) | key `c1904_wa` in the log-in session, 12 hours; start and stop in the finance audit log (ACCESS) |
| missed-wash | m14_ | Missed wash records and mails | options m14_record_, m14_mail_ |
| offline | oc19_ | Quick cash offline counter | option oc19_<orderId> |
| offline-wash | ow19_ | Car wash log without internet: queue on the device, sent once later; saved copy of the blank log form | transients ow19_<md5>; IndexedDB 1904Wash; Cache Storage wash19 (served by the worker in install.php) |
| open-orders, receipt-copies | ot1904_ | Open orders; receipt copies. Both rewrite assets/cafe.js text at runtime | none |
| qr-menu | c1904_ | Table QR menu, basket sent to counter | none |
| receipt-printers | cafe1904_ | Printer settings | option cafe1904_printers_v1 |
| tax-rates, z-tax | tx16_, t14_ | VAT and consumption tax (currently OFF), Z report, tax-aware counter and online order paths (`t14_counter`, `t14_place`) | options tx16_cafe, t14_wash, t14_* logs |
| transaction-dates | tx1904_ | Date filters, P&L, expense ranges | none |

## Reconciliation findings (2026-12-14)

1. **Two requisition workflows share the same tables.** Core `includes/requisitions.php` (Claude, HR raises, statuses ACCOUNTS, CEO, APPROVED, DISBURSED, PROOF, CLOSED, REJECTED) and `modules/finance-hub.php` (Codex, statuses REQUEST, QUOTE, VERIFY, SIGN, LIMIT, RELEASE, BUY, RECEIVE, CHECK, REWORK, POST, CLOSED, REJECTED, with procurement and internal control roles). Live `rq`, `rq_items`, `inv_items`, `inv_counts` are all empty today, so no records conflict, but a row created by one workflow is not understood by the other. **finance-hub is the intended requisition flow** (Promise confirmed the finance workflow). `requisitions.php` stays for the stock count, payroll advice and expense flags until its requisition part is retired. Do not create requisitions from both.
2. **Pastry stock**: `modules/kitchen.php` records batches; `includes/chowdeck.php` reads those batch options and subtracts counter, website and Chowdeck sales. Never change the batch option shape without updating `c1904_ps_made`.
3. **Order creation has three copies**: core `c1904_cafe_create_order` (cafe.php), `t14_counter` and `t14_place` (modules/z-tax.php, used when tax is ON) and `oc19_save` (modules/offline.php). Any rule that changes an order total or line (stock guard, takeout fee) must be applied in all of them. Tax is OFF today, so only the first is live for most sales.
4. **Runtime patchers**: open-orders, receipt-copies, speed, z-tax rewrite `assets/cafe.js`, `cafe-display.js` and `cafe-online.js` text with regex at request time. These break silently if those assets change. Fold them into the assets when next touched.
5. Pending: the HR-only requisition start and Stock page "Start count" button asked on 10 Dec are not built; they must wait for the decision in point 1.
