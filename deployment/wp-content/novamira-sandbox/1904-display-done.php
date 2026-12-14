<?php
defined('ABSPATH') || exit;
// Acknowledge a specific receipt without overwriting a concurrent cart update.
function cx1904_done_key($code,$no) {
    return 'cx1904_done_'.hash('sha256',$code.'|'.$no);
}
function cx1904_finish_display($code,$no) {
    $v=c1904_cafe_screen_get($code);
    if (empty($v['paired'])) return array('result'=>'unlinked');
    if (($v['state']??'')==='idle' || (($v['state']??'')==='thanks' && time()-(int)$v['at']>20)) return array('result'=>'idle');
    if ($v['state']!=='thanks' || !$no || ($v['thanks']['no']??'')!==$no) return array('result'=>'different');
    $key=cx1904_done_key($code,$no);
    set_site_transient($key,1,60);
    if (!get_site_transient($key)) return new WP_Error('display_busy','Try again.',array('status'=>503));
    return array('result'=>'done');
}
add_action('rest_api_init',function(){
    register_rest_route('c1904/v1','/cafe-screen/done',array(
        'methods'=>'POST',
        'permission_callback'=>function(){
            return function_exists('c1904_cafe_enabled') && c1904_is_staff_site() && c1904_cafe_enabled() && current_user_can('c1904_staff') && c1904_in_unit('cafe');
        },
        'callback'=>function($r){
            $code=c1904_cafe_clean_code((string)$r['code']);
            $order=c1904_cafe_get_order(absint($r['order_id']));
            if (!$order || !c1904_cafe_code_ok($code)) return new WP_Error('display_invalid','Check the receipt and display.',array('status'=>400));
            return cx1904_finish_display($code,c1904_cafe_receipt_no($order));
        }
    ));
});
add_filter('rest_post_dispatch',function($response,$server,$r){
    if ($r->get_route()!=='/c1904/v1/cafe-screen/state' || $response->get_status()!==200) return $response;
    $a=$response->get_data();
    if (($a['state']??'')==='thanks' && !empty($a['thanks']['no']) &&
        get_site_transient(cx1904_done_key(c1904_cafe_clean_code((string)$r['code']),$a['thanks']['no']))) {
        $a['state']='idle';
        $a['thanks']=null;
        $response->set_data($a);
    }
    return $response;
},20,3);
