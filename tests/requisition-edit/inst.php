<?php
$_SERVER['HTTP_HOST']='1904solutions.com';$_SERVER['REQUEST_URI']='/';define('WP_INSTALLING',true);putenv('NONET=1');
require '/tmp/wpl/wp/wp-load.php';require ABSPATH.'wp-admin/includes/upgrade.php';require ABSPATH.'wp-admin/includes/network.php';
wp_install('1904','root','root@1904solutions.com',false,'','pw');
foreach($wpdb->tables('ms_global') as $t=>$p)$wpdb->$t=$p;
install_network();populate_network(1,'1904solutions.com','root@1904solutions.com','1904','/',true);echo "ok\n";
