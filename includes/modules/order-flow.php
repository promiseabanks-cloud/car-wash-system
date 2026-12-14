<?php
defined('ABSPATH') || exit;
function cxflow_key($code,$no){return 'cxflow_'.hash('sha256',$code.'|'.$no);}
function cxflow_print($code,$no){
    $v=c1904_cafe_screen_get($code);
    if(empty($v['paired'])||$v['state']!=='thanks'||($v['thanks']['no']??'')!==$no||time()-$v['at']>120)return ['result'=>'stale'];
    $key=cxflow_key($code,$no);
    if(get_site_transient($key)==='done')return ['result'=>'closed'];
    set_site_transient($key,time(),180);
    return ['result'=>'printed'];
}
add_action('rest_api_init',function(){
    register_rest_route('c1904/v1','/cafe-screen/printed',[
        'methods'=>'POST',
        'permission_callback'=>function(){return function_exists('c1904_is_staff_site')&&c1904_is_staff_site()&&current_user_can('c1904_staff')&&c1904_in_unit('cafe');},
        'callback'=>function($r){
            $o=c1904_cafe_get_order(absint($r['order_id']));
            if(!$o||$o->status!=='OK')return ['result'=>'unavailable'];
            return cxflow_print(c1904_cafe_clean_code((string)$r['code']),c1904_cafe_receipt_no($o));
        }
    ]);
});
function cxflow_watch($c,$guest,$sale=false){
    if(!defined('C1904_CAFE_SCREEN_PREFIX')||!c1904_cafe_code_ok($c))return;
    add_filter('pre_update_site_option_'.C1904_CAFE_SCREEN_PREFIX.$c,function($v)use($sale,$guest){
        unset($v['welcome']);
        if($sale && $v['state']==='thanks')$v['wait_print']=true;
        if(!$sale && $v['state']==='idle' && $guest)$v['welcome']=$guest;
        return $v;
    },15);
}
add_action('init',function(){
    if(!empty($_POST['order_key']) && !empty($_POST['screen_code']) && isset($_POST['cx_flow']) && function_exists('c1904_cafe_clean_code') && current_user_can('c1904_staff'))
        cxflow_watch(c1904_cafe_clean_code((string)$_POST['screen_code']),'',true);
},2);
add_filter('rest_request_before_callbacks',function($res,$handler,$r){
    if($r->get_route()==='/c1904/v1/cafe-screen/push' && function_exists('cx1904_given_name'))
        cxflow_watch(c1904_cafe_clean_code((string)$r['code']),cx1904_given_name($r['first']));
    return $res;
},11,3);
function cxflow_state($a,$v,$code){
    if(empty($v['paired']))return $a;
    $age=time()-(int)$v['at'];
    if($v['state']==='idle' && !empty($v['welcome']) && $age<90){
        $a['state']='welcome';$a['welcome']=$v['welcome'];
    }
    if($v['state']!=='thanks'||empty($v['wait_print'])||empty($v['thanks']['no'])||$age>145)return $a;
    $t=$v['thanks'];$stamp=get_site_transient(cxflow_key($code,$t['no']));
    $a['state']='idle';$a['thanks']=null;$a['order']=null;
    if($stamp==='done'||get_site_transient(cx1904_done_key($code,$t['no'])))return $a;
    if($stamp && time()-(int)$stamp<=20){$a['state']='thanks';$a['thanks']=$t;}
    elseif(!$stamp && $age<=120){
        $lines=$t['lines'];$count=0;
        foreach($lines as &$l){$count+=$l['qty'];$l['price']=round($l['line']/max(1,$l['qty']));}unset($l);
        $a['state']='order';$a['order']=['first'=>$t['first']??'','lines'=>$lines,'count'=>$count,'total'=>$t['total']];
    }
    return $a;
}
add_filter('rest_post_dispatch',function($res,$server,$r){
    $route=$r->get_route();
    if(!in_array($route,['/c1904/v1/cafe-screen/state','/c1904/v1/cafe-screen/done'],true)||$res->get_status()!==200)return $res;
    $code=c1904_cafe_clean_code((string)$r['code']);$v=c1904_cafe_screen_get($code);
    if(empty($v['paired']))return $res;
    if($route==='/c1904/v1/cafe-screen/done'){
        if($v['state']==='thanks' && !empty($v['wait_print'])){
            $o=c1904_cafe_get_order(absint($r['order_id']));
            if($o && c1904_cafe_receipt_no($o)===$v['thanks']['no'])set_site_transient(cxflow_key($code,$v['thanks']['no']),'done',180);
        }
    }else $res->set_data(cxflow_state($res->get_data(),$v,$code));
    return $res;
},8,3);
