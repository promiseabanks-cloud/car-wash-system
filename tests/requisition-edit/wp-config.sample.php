<?php
define('DB_NAME','wpl');define('DB_USER','wpl');define('DB_PASSWORD','local');define('DB_HOST','localhost');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
foreach(['AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT'] as $k)define($k,'local'.$k);
$table_prefix='wp_';define('WP_DEBUG',true);define('WP_DEBUG_LOG','/tmp/wpl/debug.log');define('WP_DEBUG_DISPLAY',false);define('WP_HTTP_BLOCK_EXTERNAL',true);define('DISABLE_WP_CRON',true);
if(!defined('WP_INSTALLING_NET')&&!getenv('NONET')){define('WP_ALLOW_MULTISITE',true);define('MULTISITE',true);define('SUBDOMAIN_INSTALL',true);define('DOMAIN_CURRENT_SITE','1904solutions.com');define('PATH_CURRENT_SITE','/');define('SITE_ID_CURRENT_SITE',1);define('BLOG_ID_CURRENT_SITE',1);}
if(!defined('ABSPATH'))define('ABSPATH',__DIR__.'/');require_once ABSPATH.'wp-settings.php';
