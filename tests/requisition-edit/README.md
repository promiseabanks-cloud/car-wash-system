# Purchase request test

`flow.js` plays every role (managers, buyer, accountant, CEO, internal control) through a request in a real browser, on a throwaway WordPress on your own machine. Never put these files on a server: `login-as.php` logs anyone in without a password.

1. Unzip WordPress into `/tmp/wpl/wp`, copy this plugin to its `wp-content/plugins/1904-core`, and copy `wp-config.sample.php` there as `wp-config.php` and `login-as.php` into `wp-content/mu-plugins/`.
2. Make a local MariaDB database, user and password `wpl`, `wpl`, `local`.
3. Copy the other files to `/tmp/wpl`, then run `php inst.php`, `php setup.php`, `php users.php`.
4. Run `php -S 127.0.0.1:80 -t wp router.php` and, in another window, `node flow.js`.
