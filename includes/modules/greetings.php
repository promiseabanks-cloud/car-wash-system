<?php
defined('ABSPATH') || exit;
function cx1904_given_name($raw){
    if(!is_string($raw))return '';
    $first='';
    $words=preg_split('/\s+/u',trim(sanitize_text_field($raw)));
    foreach($words as $w){ // Skip a leading title (Mr, Mrs, Dr, Chief...) so the screen greets the name, not "Mr".
        $w=rtrim($w,'.');
        if($w==='')continue;
        if(count($words)>1&&preg_match('/^(mr|mrs|ms|miss|mister|dr|prof|chief|engr|pastor|alhaji|alhaja|hajia|madam|sir|oga|aunty|auntie|uncle|barr|hon|rev|elder|deacon|evang)$/iu',$w))continue;
        $first=$w;break;
    }
    return preg_match("/^[\p{L}\p{M}][\p{L}\p{M}'’\-]{0,27}$/u",$first)?$first:'';
}
function cx1904_screen_personalise($code,$stage,$name){
    if(!defined('C1904_CAFE_SCREEN_PREFIX') || !is_string($code))return;
    $code=c1904_cafe_clean_code($code);
    if(!c1904_cafe_code_ok($code))return;
    $name=cx1904_given_name($name);
    add_filter('pre_update_site_option_'.C1904_CAFE_SCREEN_PREFIX.$code,function($v)use($name,$stage){
        if(($v['state']??'')===$stage && isset($v[$stage]) && is_array($v[$stage])){
            $v[$stage]['first']=$name;
        }
        return $v;
    });
}
add_filter('rest_request_before_callbacks',function($res,$handler,$r){
    if($r->get_route()==='/c1904/v1/cafe-screen/push')
        cx1904_screen_personalise($r['code'],'order',$r['first']);
    return $res;
},10,3);
add_action('init',function(){
    if(empty($_POST['screen_code']) || empty($_POST['order_key']) || !function_exists('c1904_is_staff_site') || !c1904_is_staff_site() || !current_user_can('c1904_staff'))return;
    $name=wp_unslash($_POST['customer_name']??'');
    if(!$name && ($_POST['payment_method']??'')==='WALLET' && !empty($_POST['customer_id'])){
        $u=get_userdata(absint($_POST['customer_id']));
        if($u)$name=$u->first_name?:$u->display_name;
    }
    cx1904_screen_personalise($_POST['screen_code'],'thanks',$name);
},1);
