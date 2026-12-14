<?php
defined('ABSPATH') || exit;
function cxds_outlets() {
    $rows = function_exists('cafe1904_printer_profiles') ? cafe1904_printer_profiles() : array('default'=>array('name'=>'Default'));
    return array_map(function($r){ return $r['name']; },$rows);
}
function cxds_error($message,$status=400) { return new WP_Error('cxds',$message,array('status'=>$status)); }
function cxds_action($r) {
    $op=$r->get_url_params()['op'];
    $uid=get_current_user_id();
    $code=c1904_cafe_clean_code((string)$r['code']);
    $v=$code ? c1904_cafe_screen_get($code) : null;
    if ($op==='invite') {
        $token=bin2hex(random_bytes(12));
        set_site_transient('cxds_inv_'.$token,array('user'=>$uid),120);
        return array('token'=>$token);
    }
    if (in_array($op,array('claim','wait'),true)) {
        $token=(string)$r['token'];
        if (!preg_match('/^[a-f0-9]{24}$/D',$token)) return cxds_error('Invalid link.');
        $key='cxds_inv_'.$token;
        $inv=get_site_transient($key);
        if (!$inv) return cxds_error('Link expired. Start again or use the code.',410);
        if ($op==='claim') {
            if (!$v || !empty($v['paired']) || isset($inv['code']) || !delete_site_transient($key)) return cxds_error('Use the code shown on this screen.',409);
            $inv['code']=$code;
            set_site_transient($key,$inv,45);
            return array('ok'=>true);
        }
        if ($inv['user']!==$uid) return cxds_error('Start a new link.',403);
        if (isset($inv['code'])) delete_site_transient($key);
        return array('code'=>$inv['code']??'');
    }
    $linked=!empty($v['paired']);
    $seen=(int)get_site_transient('cxds_seen_'.$code);
    $age=$seen ? max(0,time()-$seen) : null;
    $outlets=cxds_outlets();
    $meta=get_site_transient('cxds_meta_'.$code) ?: array();
    $id=$meta['outlet']??'default';
    if (!isset($outlets[$id])) $id='default';
    $manager=current_user_can('c1904_manage');
    if ($op==='status') {
        $result=array('linked'=>$linked,'age'=>$age,'name'=>$meta['name']??'','outlet'=>$id);
        if ($r['detail']) {
            $result['outlets']=$outlets;
            $result['manager']=$manager;
            $result['admin']=current_user_can('manage_network_options');
            if ($manager) $result['design']=get_site_option('cxds_design_'.$id,array());
        }
        return $result;
    }
    if (!$linked) return cxds_error('Link a customer screen first.',409);
    if ($op==='test') {
        $mode=(string)$r['mode'];
        if (!in_array($mode,array('order','thanks','idle','clear'),true)) return cxds_error('Choose a test.');
        if ($mode==='clear') delete_site_transient('cxds_test_'.$code);
        else {
            if ($age===null || $age>20) return cxds_error('Open or reload the customer screen first.');
            if (($v['state']==='order' && time()-$v['at']<=600)||($v['state']==='thanks' && time()-$v['at']<=20)) return cxds_error('A sale is on screen. Try again when idle.',409);
            set_site_transient('cxds_test_'.$code,$mode,15);
        }
        return array('ok'=>true);
    }
    if (!$manager) return cxds_error('Manager access required.',403);
    if ($op==='name') {
        $dest=(string)$r['outlet'];
        if (!isset($outlets[$dest])) return cxds_error('Choose an outlet.');
        if ($dest!==$id && !current_user_can('manage_network_options')) return cxds_error('Only a network admin can assign outlets.',403);
        set_site_transient('cxds_meta_'.$code,array('outlet'=>$dest,'name'=>mb_substr(sanitize_text_field($r['name']),0,48)),YEAR_IN_SECONDS);
        return array('ok'=>true);
    }
    if ($op==='design') {
        $a=array();
        foreach(array('welcome','thanks','brand','feature','promo') as $field) $a[$field]=mb_substr(sanitize_text_field((string)$r[$field]),0,100);
        foreach(array('logo','image') as $field) {
            $url=trim((string)$r[$field]);
            if ($url && (!preg_match('~^https://([a-z0-9-]+[.])*1904solutions[.]com/~i',$url) || !esc_url_raw($url))) return cxds_error('Choose an HTTPS image hosted on 1904solutions.com.');
            $a[$field]=esc_url_raw($url);
        }
        $a['seconds']=max(5,min(60,(int)$r['seconds']));
        if (!current_user_can('manage_network_options')) {
            $before=get_site_option('cxds_design_'.$id,array());
            foreach(array('brand','logo') as $field) $a[$field]=$before[$field]??'';
        }
        update_site_option('cxds_design_'.$id,$a);
        return array('ok'=>true);
    }
    return cxds_error('Unknown action.');
}
add_action('rest_api_init',function(){
    register_rest_route('c1904/v1','/cafe-screen/hub/(?P<op>invite|wait|claim|status|name|design|test)',array(
        'methods'=>'POST','callback'=>'cxds_action',
        'permission_callback'=>function($r){
            if (!function_exists('c1904_cafe_enabled') || !c1904_is_staff_site() || !c1904_cafe_enabled()) return false;
            return $r->get_url_params()['op']==='claim' || (current_user_can('c1904_staff') && c1904_in_unit('cafe'));
        }
    ));
});
add_filter('rest_post_dispatch',function($res,$server,$r){
    if ($r->get_route()!=='/c1904/v1/cafe-screen/state' || !$r['display'] || $res->get_status()!==200) return $res;
    $a=$res->get_data();
    if (empty($a['known'])) return $res;
    $code=c1904_cafe_clean_code((string)$r['code']);
    $key='cxds_seen_'.$code;
    if (time()-(int)get_site_transient($key)>=7) set_site_transient($key,time(),DAY_IN_SECONDS);
    if (!empty($a['paired'])) {
        $meta=get_site_transient('cxds_meta_'.$code);
        $out=$meta['outlet']??'default';
        $a['design']=get_site_option('cxds_design_'.$out,array());
        if ($a['state']==='idle') $a['demo']=get_site_transient('cxds_test_'.$code) ?: '';
        elseif (get_site_transient('cxds_test_'.$code)) delete_site_transient('cxds_test_'.$code);
        $res->set_data($a);
    }
    return $res;
},10,3);

// The standalone template uses the plugin release as its cache key.
add_filter('template_include',function($template){
    if (defined('C1904_DIR') && $template===C1904_DIR.'templates/cafe-display.php') {
        $stamp=filemtime(C1904_DIR.'assets/cafe-display.js');
        ob_start(function($html)use($stamp){
            return str_replace('assets/cafe-display.js?ver=', 'assets/cafe-display.js?ver='.$stamp.'.', $html);
        });
    }
    return $template;
},110);
