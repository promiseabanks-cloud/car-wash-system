# Test copy of the site

`test.`, `test-app.`, `test-admin.` and `test-clock.1904solutions.com` run on the same server as the live site, with their own folder, database and server user. The whole test site is behind a browser password.

- `copy.sh` makes or refreshes it from the live site. It only reads the live site.
- `scrub.php` replaces names, phones, emails and plates, removes every key and token, makes one test login per role, then searches the copy for anything real. If something is left, the test site stays off.
- `guard.php` stops email and all outside contact, and points links to the test addresses.

Timed jobs do not run on the test copy, and payments, Chowdeck and Gokada cannot work there. A new table or column that holds personal details must be added to the plan in `scrub.php`.

## Using it

The site lives in `/home/t1904/htdocs/test.1904solutions.com` (database `t1904test`). The live site's server user can write to its `1904-core` plugin and `1904` theme folders, so a change can be put there through Novamira on the live site, tried, and then deployed live.

Refresh from live, as root:

    bash /root/test-copy/copy.sh /home/t1904/htdocs/test.1904solutions.com t1904 t1904test t1904test <db password file>

A refresh makes new logins (`/root/1904-test-logins.txt`) and resets file permissions, so give access again afterwards:

    cd /home/t1904/htdocs/test.1904solutions.com/wp-content
    setfacl -R -m u:s1904:rwX -m d:u:s1904:rwX plugins/1904-core themes/1904
