<?php
$_SERVER['HTTP_HOST']='1904solutions.com';$_SERVER['REQUEST_URI']='/';
$db=new mysqli('localhost','wpl','local','wpl');
$db->query("update wp_site set domain='1904solutions.com'");$db->query("update wp_blogs set domain='1904solutions.com'");
$db->query("update wp_options set option_value='http://1904solutions.com' where option_name in('siteurl','home')");
$db->query("update wp_sitemeta set meta_value='http://1904solutions.com/' where meta_key='siteurl'");
require '/tmp/wpl/wp/wp-load.php';require_once ABSPATH.'wp-admin/includes/plugin.php';require_once ABSPATH.'wp-admin/includes/upgrade.php';
grant_super_admin(1);
foreach(['app','admin','clock'] as $s)echo $s,' ',json_encode(is_wp_error($x=wp_insert_site(['domain'=>"$s.1904solutions.com",'path'=>'/','title'=>$s,'user_id'=>1]))?$x->get_error_message():$x),"\n";
$r=activate_plugin('1904-core/1904-core.php','',true);echo is_wp_error($r)?$r->get_error_message():'active',"\n";
