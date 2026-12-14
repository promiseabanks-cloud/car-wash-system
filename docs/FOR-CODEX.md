# For Codex: how to write code in this project

Claude originated this plugin and Promise uses Claude and Codex interchangeably. Read this before writing anything. Read `AGENTS.md`, `docs/CLAUDE-HANDOVER.md` and `docs/MODULES.md` too.

## What changed on 2026-12-14
Everything you had in `wp-content/novamira-sandbox/` now lives in the plugin at `includes/modules/<name>.php`, loaded by `includes/modules.php`. The sandbox copies on the live site are disabled. **Do not write PHP to the sandbox any more.** The repository is the source of truth; main is what runs.

## Where code goes
- A new feature = a new file `includes/modules/<feature>.php` (starts with `defined('ABSPATH')||exit;`, a docblock saying what it does and what it owns, one function prefix per file, listed in `docs/MODULES.md`). It is picked up automatically; no edits elsewhere.
- Screens: the staff shell has a fixed whitelist of screens (`includes/shell.php`, never edit it, and never edit `1904-core.php`). Add a screen as a route on an existing tab through query params (for example `?tab=more&view=settings`) or an anchored hook in the owning file. Settings screens get a card in `c1904_hub_groups()` (`includes/settings-hub.php`) so everything is under the sidebar Settings page.
- Do not rewrite core JS or CSS text with regex at request time. Edit the asset file (`assets/cafe.js` etc.) once, with a small hook such as a `window.c1904...` function or a custom event the module can fill in.
- Settings and secrets: options only. Keys (Chowdeck, Gokada, Paystack) go in the private settings box on the site, never in chat, Git, or docs. Wrap secrets write-only and masked as `includes/chowdeck.php` does.
- Tables: create through `includes/db.php` (versioned) and access via `c1904_table('name')`. Options are mostly site options (`get_site_option`).

## Rules that always apply
1. **One order path rule**: anything that changes an order total or line must be applied in all of `c1904_cafe_create_order`, `t14_counter`, `t14_place` and `oc19_save` (see MODULES.md). Order lines with `id` 0 are fees, not menu items; skip them in stock, kitchen and tax per-item code.
2. **Pastry stock** lives in `includes/chowdeck.php` (`c1904_ps_*`). It reads your kitchen batch options. Keep the batch option shape.
3. **Requisitions**: use finance-hub. Do not add a second flow on the `rq` tables.
4. Deploy: md5-gated, backed up, verified; commit and push every change; record schema or settings changes in `docs/DEPLOYMENT-NOTES.md`; no secrets in Git. If a module is suspect, create `wp-content/1904-modules.off` to take all modules off at once.
5. Before editing a file, `git pull` and compare md5s with live, because Claude also edits live in anchored patches.

## Where Claude's work lives (do not duplicate)
`includes/requisitions.php` (stock count, payroll advice), `finance-channels.php` (finance desk, history), `expense-review.php`, `chowdeck.php` (Chowdeck link, pastry ledger), `settings-hub.php`, `cafe-gokada*.php`, `cafe-delivery.php`, `cafe-flow.php`, `cafe-pwa.php`.
