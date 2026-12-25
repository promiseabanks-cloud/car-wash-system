# Test copy of the site

`test.`, `test-app.`, `test-admin.` and `test-clock.1904solutions.com` run on the same server as the live site, with their own folder, database and server user. The whole test site is behind a browser password.

- `copy.sh` makes or refreshes it from the live site. It only reads the live site.
- `scrub.php` replaces names, phones, emails and plates, removes every key and token, makes one test login per role, then searches the copy for anything real. If something is left, the test site stays off.
- `guard.php` stops email and all outside contact, and points links to the test addresses.

Timed jobs do not run on the test copy, and payments, Chowdeck and Gokada cannot work there. A new table or column that holds personal details must be added to the plan in `scrub.php`.
