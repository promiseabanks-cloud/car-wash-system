# Repository workflow

Read the 1904 handover before changing production. This project uses two private GitHub repositories. The website repository owns the public WordPress theme. The car-wash-system repository owns 1904 Core and the production extensions under deployment.

- Pull the current default branch and check production for drift before editing.
- Commit and push every authorised code change to the repository that owns it. Capture emergency live edits in Git during the same work session.
- Record changes to settings, services, database schema or operational data in the handover or a dated deployment note. Do not put secrets, personal information or raw database exports in Git.
- Verify the normal user path, permissions, and deployed file or version after making a live change. Keep a rollback path.
- Keep the handover current and link any related change in the other repository.

Feature modules live in `includes/modules/` (see `docs/MODULES.md`); do not add PHP to `wp-content/novamira-sandbox/`. Read `docs/FOR-CODEX.md` before writing code.

## Git and the live site must match

`main` is the one true copy. On 25 December 2026 it was rebuilt from the live site: 16 code files had been changed live and saved nowhere.

- Start every change from `main`, never from an old `claude/project-thread-*` branch. Those are history.
- Before editing and after deploying, compare with `tools/live-files.php` and `tools/live-check.py`. Merge into `main` in the same session as the deploy.
- Try risky changes on the test copy first. See `tools/test-copy/README.md`.
- Backups go in `/home/s1904/1904-backups/` on the server. Never put them under `wp-content`: nginx serves anything there to the public.
