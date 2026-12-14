<?php
defined('ABSPATH')||exit;
function audit1904_senior(){
    return is_user_logged_in() && (is_super_admin()||current_user_can('c1904_ceo'));
}
function audit1904_reader(){
    return c1904_is_staff_site() && (audit1904_senior()||in_array('c1904_accountant',wp_get_current_user()->roles,true));
}
function audit1904_operator(){
    return cafe1904_waiter_access() && (bool)array_intersect(wp_get_current_user()->roles,['c1904_clerk','c1904_admin','c1904_manager']);
}
function audit1904_owner($o){
    return audit1904_senior()||($o && audit1904_operator() && (int)$o->cashier_id===get_current_user_id() && substr($o->created_at,0,10)===c1904_today());
}
function audit1904_field(){
    if(audit1904_senior())return;
    echo '<label class="ui-field"><span>Your account password</span><input name="oc_password" type="password" required autocomplete="current-password" maxlength="4096"></label><p class="ui-fine">This correction will be marked Edited. Accounts, the CEO and super admins will be notified.</p>';
}
function audit1904_verify($password){
    if(audit1904_senior())return true;
    $u=wp_get_current_user();
    $key='oc1904_tries_'.$u->ID;
    $tries=(int)get_transient($key);
    if(!$u->ID||$tries>=5||!is_string($password)||$password===''||strlen($password)>4096)return false;
    if(!wp_check_password($password,$u->user_pass,$u->ID)){
        set_transient($key,$tries+1,300);
        return false;
    }
    if($tries)delete_transient($key);
    return true;
}
function audit1904_check($id,$password){
    if(audit1904_verify($password))return true;
    $GLOBALS['oc_reauth_error']='No change saved. Check your own account password. After five failed attempts, wait five minutes.';
    return false;
}
function audit1904_recipients(){
    $ids=get_users(['role__in'=>['c1904_accountant','c1904_ceo'],'fields'=>'ID']);
    foreach(get_super_admins() as $login){
        $u=get_user_by('login',$login);if($u)$ids[]=$u->ID;
    }
    return array_unique(array_map('intval',$ids));
}
function audit1904_log($o,$summary,$reason){
    global $wpdb;
    $key='oc1904_alert_'.$o->id.'_'.wp_generate_uuid4();
    $event=['order'=>(int)$o->id,'ref'=>c1904_cafe_receipt_no($o),'time'=>current_time('mysql'),'editor'=>wp_get_current_user()->display_name,'actor'=>get_current_user_id(),'detail'=>$summary,'reason'=>$reason];
    if($wpdb->insert($wpdb->options,['option_name'=>$key,'option_value'=>maybe_serialize($event),'autoload'=>'no'])!==1)return false;
    return $key;
}
function audit1904_notify($key){
    if(!$key)return;
    wp_schedule_single_event(time()+1,'audit1904_send',[$key]);
}
add_action('audit1904_send',function($key){
    if(!c1904_is_staff_site()||!str_starts_with($key,'oc1904_alert_'))return;
    $a=get_option($key);
    if(!$a)return;
    foreach(audit1904_recipients() as $id){
        $u=get_userdata($id);
        if(!$u||!is_email($u->user_email))continue;
        wp_mail($u->user_email,'1904 Café · Edited order '.$a['ref'],implode("\n",['A counter order was edited.',$a['ref'].' · '.$a['time'].' Lagos','Edited by '.$a['editor'],$a['detail'],'Review the correction in the staff app.',home_url('/')]));
    }
});
function audit1904_inbox(){
    global $wpdb;
    $last=(int)get_user_meta(get_current_user_id(),'oc1904_seen',true);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT option_id,option_value FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 30",$wpdb->esc_like('oc1904_alert_').'%'));
    if(!$rows)return '';
    $top=(int)$rows[0]->option_id;
    $n=count(array_filter($rows,fn($r)=>$r->option_id>$last));
    ob_start(); ?>
    <details class="ui-card no-print" style="margin:10px 0;padding:14px;overflow-wrap:anywhere"><summary style="cursor:pointer;font-weight:700">Café order edits <?= $n?' · '.$n.($n===30?'+':'').' unread':'' ?></summary>
    <div style="max-height:340px;overflow:auto">
    <?php foreach($rows as $r){$a=maybe_unserialize($r->option_value); ?>
    <p><b><?=esc_html(($r->option_id>$last?'New · ':'').$a['ref'].' · '.$a['editor'])?></b><br><?=esc_html($a['time'].' · '.$a['detail'])?><br><?=esc_html('Reason: '.$a['reason'])?>
    <?php if(audit1904_senior()): ?><a href="<?=esc_url(c1904_staff_link('cafe_receipt',['id'=>$a['order']]))?>">Review receipt</a><?php endif; ?></p>
    <?php } ?></div>
    <?php if($n): ?><form method="post"><?php wp_nonce_field('oc_seen_'.$top,'oc_seen_token',false);?><button class="ui-btn ui-btn--sm" name="oc_seen" value="<?=$top?>">Mark all read</button></form><?php endif; ?>
    </details>
    <?php return ob_get_clean();
}
add_action('init',function(){
    if(!isset($_POST['oc_seen'])||!audit1904_reader())return;
    $id=absint($_POST['oc_seen']);check_admin_referer('oc_seen_'.$id,'oc_seen_token');
    update_user_meta(get_current_user_id(),'oc1904_seen',$id);
    wp_safe_redirect(wp_get_referer()?:home_url('/'));exit;
},8);
function audit1904_flags($h,$tab,$id){
    global $wpdb;
    preg_match_all('/<b>CF-(\d+) · /u',$h,$matches);
    $ids=array_map('intval',$matches[1]);
    if($tab==='cafe_receipt' && $id)$ids[]=$id;
    if(!$ids)return $h;
    $names=[];foreach(array_unique($ids) as $v){$names[]='oc1904_rev_'.$v;$names[]='counter1904_history_'.$v;}
    $found=array_flip($wpdb->get_col($wpdb->prepare("SELECT option_name FROM $wpdb->options WHERE option_name IN (".implode(',',array_fill(0,count($names),'%s')).")",$names)));
    $badge='<span class="no-print" style="display:inline-block;border-radius:8px;background:#ffdf90;color:#50320b;font:700 12px system-ui;padding:4px 8px">Edited</span> ';
    foreach(array_unique($ids) as $v){
        if(!isset($found['oc1904_rev_'.$v])&&!isset($found['counter1904_history_'.$v]))continue;
        $ref=c1904_cafe_receipt_no((object)['id'=>$v]);
        $h=str_replace('<b>'.$ref.' · ',$badge.'<b>'.$ref.' · ',$h);
        if($tab==='cafe_receipt'&&$id===$v)$h=str_replace('<div class="cafe-actions no-print">','<div class="cafe-actions no-print">'.$badge,$h);
    }
    return $h;
}
add_action('template_redirect',function(){
    if(!function_exists('c1904_is_staff_site')||!c1904_is_staff_site()||!c1904_is_staff()||isset($_GET['cafe_display']))return;
    $tab=$_GET['tab']??'';$id=absint($_GET['id']??0);
    $flags=in_array($tab,['cafe_receipt','cafe_orders','cafe_sales'],true);
    $inbox=audit1904_reader()&&$tab!=='cafe_receipt'?audit1904_inbox():'';
    if(!$flags&&!$inbox)return;
    ob_start(function($h)use($tab,$id,$flags,$inbox){
        if($flags)$h=audit1904_flags($h,$tab,$id);
        if($inbox)$h=preg_replace_callback('~<main [^>]*id="main"[^>]*>~',fn($m)=>$m[0].$inbox,$h,1);
        return $h;
    });
},-130);
