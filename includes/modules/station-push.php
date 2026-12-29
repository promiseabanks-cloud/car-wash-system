<?php
defined('ABSPATH')||exit;
function kb19_bar(){return cafe1904_service_role()==='c1904_barista';}
function kb19_drink($i){
 return in_array((int)$i->category_id,[1,11,12],true)||preg_match('/\b(juice|espresso|coffee|cappuccino|mocha|americano|latte|frappe|tea|zobo|milkshake|smoothie|lemonade|hot chocolate|iced chocolate|bottled water|cocktail|mocktail|soda)\b/i',$i->name);
}
function kb19_items($bar){
 $map=[];$groups=[];
 foreach(c1904_cafe_menu() as $g)if(preg_match('/\b(drinks?|juices?|beverages?|coffee|smoothies?|milkshakes?|cocktails?|mocktails?)\b/i',$g['cat']->name))$groups[]=$g['cat']->id;
 foreach(c1904_cafe_items(false) as $it){
 // Ready-to-serve counter drinks need neither a bar nor a kitchen ticket.
 if(preg_match('/^(?:bottled\s+water|(?:(?:1904|fresh)\s+)*zobo)$/iu',trim($it->name)))continue;
 $drink=in_array($it->category_id,$groups)||kb19_drink($it);
 if($drink!==$bar)continue;
 $map[$it->id]=$bar||!c1904_co_ready_now($it)?'fresh':'ready';
 }
 return $map;
}
function kb19_b64($v){return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
function kb19_keys(){
 $pair=get_option('kb19_keys');
 if($pair)return $pair;
 if(!function_exists('openssl_pkey_new'))return false;
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
 if(!$key||!openssl_pkey_export($key,$pem,wp_salt('secure_auth')))return false;
 $p=openssl_pkey_get_details($key)['ec'];
 $pub=kb19_b64(chr(4).str_pad($p['x'],32,chr(0),STR_PAD_LEFT).str_pad($p['y'],32,chr(0),STR_PAD_LEFT));
 add_option('kb19_keys',['public'=>$pub,'key'=>$pem],'',false);
 return get_option('kb19_keys');
}
function kb19_auth($host){
 $pair=kb19_keys();if(!$pair)return false;
 $msg=kb19_b64('{"typ":"JWT","alg":"ES256"}').'.'.kb19_b64(wp_json_encode(['exp'=>time()+3600,'aud'=>'https://'.$host,'sub'=>'https://1904solutions.com/']));
 $k=openssl_pkey_get_private($pair['key'],wp_salt('secure_auth'));
 if(!$k||!openssl_sign($msg,$sig,$k,OPENSSL_ALGO_SHA256))return false;
 $i=2;$raw='';
 for($j=0;$j<2;$j++){
 if(ord($sig[$i++])!==2)return false;
 $len=ord($sig[$i++]);$raw.=str_pad(ltrim(substr($sig,$i,$len),chr(0)),32,chr(0),STR_PAD_LEFT);$i+=$len;
 }
 return 'vapid t='.$msg.'.'.kb19_b64($raw).', k='.$pair['public'];
}
function kb19_host($endpoint){
 if(!is_string($endpoint)||strlen($endpoint)>2048||!preg_match('~^https://(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)*push\.apple\.com|(?:[a-z0-9-]+\.)*notify\.windows\.com)/[a-zA-Z0-9_:.%/?=&+-]+$~D',$endpoint,$m))return false;
 return $m[1];
}
function st26_notify($ep,$auth,$ref,$test=false){
 $key='st26_alert_'.hash('sha256',$ep);
 set_transient($key,['ref'=>$ref,'test'=>$test],180);
 $r=wp_safe_remote_post($ep,['timeout'=>4,'redirection'=>0,'headers'=>['Authorization'=>$auth,'TTL'=>'120','Urgency'=>'high','Content-Length'=>'0'],'body'=>'']);
 return (int)wp_remote_retrieve_response_code($r);
}
add_action('init',function(){
 if(get_current_blog_id()===3&&isset($_GET['stationNotice'])){
 nocache_headers();$ep=wp_unslash($_POST['endpoint']??'');if(!kb19_host($ep)||!is_user_logged_in()||!st26_station())wp_send_json(false,403);
 $h=hash('sha256',$ep);$sub=get_option('kb19_sub_'.$h);
 if(!$sub||(int)$sub['user']!==get_current_user_id()||$sub['bar']!==kb19_bar()||!hash_equals($sub['session'],hash('sha256',wp_get_session_token())))wp_send_json(false,403);
 wp_send_json(get_transient('st26_alert_'.$h));
 }
 if(!isset($_GET['kb19push'])||get_current_blog_id()!==3)return;
 if(!in_array(cafe1904_service_role(),['c1904_kitchen','c1904_chef','c1904_linechef','c1904_assistant','c1904_barista'],true)||!wp_verify_nonce($_SERVER['HTTP_X_KITCHEN']??'','k1904_live')||$_SERVER['REQUEST_METHOD']!=='POST')wp_send_json(false,403);
 $ep=wp_unslash($_POST['endpoint']??'');
 if(!kb19_host($ep))wp_send_json(false,400);
 $key='kb19_sub_'.hash('sha256',$ep);
 if($_GET['kb19push']==='test'){
 $a=get_option($key);if(!$a||$a['user']!==get_current_user_id()||!hash_equals($a['session'],hash('sha256',wp_get_session_token())))wp_send_json(false,403);
 $key2='st26_test_'.get_current_user_id();if(get_transient($key2))wp_send_json(false,429);
 set_transient($key2,1,20);
 $auth=kb19_auth(kb19_host($ep));if(!$auth)wp_send_json(false,503);
 $code=st26_notify($ep,$auth,'',true);
 if(in_array($code,[404,410],true))delete_option($key);
 wp_send_json(['accepted'=>$code>=200&&$code<300,'code'=>$code]);
 }
 if($_GET['kb19push']==='off')delete_option($key);
 else update_option($key,['endpoint'=>$ep,'user'=>get_current_user_id(),'bar'=>kb19_bar(),'session'=>hash('sha256',wp_get_session_token())],false);
 wp_send_json(true);
},7);
/** Counter sales and confirmed Chowdeck orders enter the same station queues. */
function kb19_order_in_prep($o){
 return $o && $o->status==='OK' && ($o->source==='COUNTER' || ($o->source==='CHOWDECK' && $o->stage==='PREPARING') || ($o->source==='ONLINE' && in_array($o->stage,['NEW','PREPARING'],true)));
}
function kb19_dispatch($id){
 global $wpdb;
 if(get_current_blog_id()!==3||!$id)return;
 $subs=$wpdb->get_results($wpdb->prepare("SELECT option_name,option_value FROM $wpdb->options WHERE option_name LIKE %s",$wpdb->esc_like('kb19_sub_').'%'));
 if(!$subs)return;
 $o=c1904_cafe_get_order($id);if(!kb19_order_in_prep($o))return;
 $auth=[];
 foreach([false,true] as $bar){
 $lines=kb19_items($bar);
 if(!array_filter(c1904_cafe_lines($o),fn($l)=>($lines[$l['id']]??'')==='fresh'))continue;
 $sent='kb19_sent_'.$id.'_'.(int)$bar;
 if(get_transient($sent))continue;
 set_transient($sent,1,DAY_IN_SECONDS);
 foreach($subs as $row){
 $a=maybe_unserialize($row->option_value);if(!is_array($a)||$bar!==$a['bar'])continue;
 $user=get_userdata($a['user']);$sessions=get_user_meta($a['user'],'session_tokens',true);
 if(!$user||empty($sessions[$a['session']])||$sessions[$a['session']]['expiration']<time()||!array_intersect($user->roles,$bar?['c1904_barista']:['c1904_chef','c1904_linechef','c1904_assistant','c1904_kitchen'])){delete_option($row->option_name);continue;}
 $host=kb19_host($a['endpoint']);if(!$host)continue;
 $auth[$host]??=kb19_auth($host);if(!$auth[$host])continue;
 $code=st26_notify($a['endpoint'],$auth[$host],c1904_cafe_receipt_no($o));
 if(in_array($code,[404,410],true))delete_option($row->option_name);
 }
 }
}
function kb19_schedule($id){
 if(!$id||get_current_blog_id()!==3)return;
 add_action('shutdown',function()use($id){
 if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
 try{kb19_dispatch((int)$id);}catch(Throwable $e){error_log('1904 station notification failed');}
 },100);
}
add_filter('wp_redirect',function($url){
 if(get_current_blog_id()===3&&($_POST['c1904_staff_action']??'')==='cafe_sale'){
 parse_str(wp_parse_url($url,PHP_URL_QUERY)?:'',$args);
 if(($args['tab']??'')==='cafe_receipt'&&!empty($args['new']))kb19_schedule(absint($args['id']??0));
 }
 return $url;
},99);
add_action('kb19_quick','kb19_schedule');
