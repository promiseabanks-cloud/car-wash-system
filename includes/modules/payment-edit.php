<?php
defined('ABSPATH') || exit;
function counter1904_methods(){
    return array_intersect_key(c1904_payment_methods(),array_flip(['CASH','POS','TRANSFER']));
}
function counter1904_eligible($o){
    return $o && !str_starts_with((string)($o->void_reason??''),'Partial refund · Original ') && $o->status==='OK' && $o->source==='COUNTER' && empty($o->pay_ref) && empty($o->wallet_tx_id)
        && isset(counter1904_methods()[$o->payment_method]) && cafe1904_waiter_access()
        && (current_user_can('c1904_manage') || current_user_can('c1904_admin') ||
            ((int)$o->cashier_id===get_current_user_id() && substr($o->created_at,0,10)===c1904_today()));
}
function counter1904_payment_form($o){
    if(!counter1904_eligible($o))return '';
    $history=get_option('counter1904_history_'.$o->id,[]);
    $methods=counter1904_methods();
    ob_start(); ?>
    <details id="correct-payment" class="no-print ui-card" style="padding:14px;margin:10px 0">
    <summary style="cursor:pointer;font-weight:700">Edit payment method · <?=esc_html($methods[$o->payment_method])?></summary>
    <form method="post" class="ui-form" style="margin-top:14px" data-confirm="Confirm the replacement payment has been received. This only updates the sales record." data-confirm-title="Correct payment method" data-confirm-ok="Save correction">
    <?php wp_nonce_field('counter1904_'.$o->id.'_'.$o->payment_method.'_'.count($history),'counter1904_token',false); ?>
    <input type="hidden" name="counter1904_correct" value="<?=(int)$o->id?>">
    <p class="ui-fine">Confirm payment first. This changes the receipt and reports only. It does not charge or refund anyone.</p>
    <label class="ui-field"><span>Paid by</span><select name="replacement" required><option value="">Select new method</option>
    <?php foreach($methods as $key=>$label) if($key!==$o->payment_method) echo '<option value="'.$key.'">'.esc_html($label).'</option>'; ?>
    </select></label><label class="ui-field"><span>Reason for correction</span><input name="correction_reason" required maxlength="180" placeholder="Transfer reversed, customer paid cash"></label>
    <?php audit1904_field(); ?>
    <button class="ui-btn ui-btn--block">Save correction</button></form>
    <?php foreach(array_reverse($history) as $row)echo '<p class="ui-fine">'.esc_html($methods[$row['from']].' → '.$methods[$row['to']].' · '.$row['when'].' · '.$row['by'].' · '.$row['reason']).'</p>'; ?>
    </details><?php return ob_get_clean();
}
add_action('template_redirect',function(){
    if(($_GET['tab']??'')!=='cafe_receipt'||!cafe1904_waiter_access())return;
    $o=c1904_cafe_get_order(absint($_GET['id']??0));
    $form=counter1904_payment_form($o);
    if(!$form)return;
    ob_start(fn($html)=>str_replace('<div class="cafe-actions no-print">','<div class="cafe-actions no-print">'.$form,$html));
},-85);
function counter1904_correct($id,$to,$reason,$token,$password=''){
    global $wpdb;
    $methods=counter1904_methods();
    if(!$id || !isset($methods[$to]) || !$reason || mb_strlen($reason)>180 || !cafe1904_waiter_access())return false;
    $table=c1904_table('cafe_orders');
    $key='counter1904_history_'.$id;
    if(!audit1904_senior()){
        $target=c1904_cafe_get_order($id);
        if(!counter1904_eligible($target)||!wp_verify_nonce($token,'counter1904_'.$id.'_'.$target->payment_method.'_'.count(get_option($key,[])))||!audit1904_check($id,$password))return false;
    }
    if(false===$wpdb->query('START TRANSACTION'))return false;
    $done=false;
    try{
        $o=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d FOR UPDATE",$id));
        if(!counter1904_eligible($o)||$o->payment_method===$to)return false;
        $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s FOR UPDATE",$key));
        if($wpdb->last_error)return false;
        $history=$raw===null?[]:maybe_unserialize($raw);
        if(!is_array($history)||!wp_verify_nonce($token,'counter1904_'.$id.'_'.$o->payment_method.'_'.count($history)))return false;
        $history[]=['from'=>$o->payment_method,'to'=>$to,'actor'=>get_current_user_id(),'by'=>wp_get_current_user()->display_name,'when'=>current_time('mysql'),'reason'=>$reason];
        $data=['option_value'=>maybe_serialize($history)];
        $saved=$raw===null?$wpdb->insert($wpdb->options,$data+['option_name'=>$key,'autoload'=>'no']):$wpdb->update($wpdb->options,$data,['option_name'=>$key]);
        if($saved!==1 || $wpdb->update($table,['payment_method'=>$to],['id'=>$id,'status'=>'OK','payment_method'=>$o->payment_method])!==1)return false;
        $event=audit1904_log($o,'Payment · '.$methods[$o->payment_method].' → '.$methods[$to].' · '.c1904_naira($o->amount),$reason);
        if(!$event)return false;
        $done=false!==$wpdb->query('COMMIT');
        if($done)$GLOBALS['oc_committed_event']=$event;
    }finally{
        if(!$done)$wpdb->query('ROLLBACK');
    }
    wp_cache_delete($key,'options');
    wp_cache_delete('notoptions','options');
    return $done;
}
add_action('init',function(){
    if(!isset($_POST['counter1904_correct'])||!cafe1904_waiter_access())return;
    $id=absint($_POST['counter1904_correct']);
    $token=sanitize_text_field(wp_unslash($_POST['counter1904_token']??''));
    $to=strtoupper(sanitize_key($_POST['replacement']??''));
    $reason=trim(sanitize_text_field(wp_unslash($_POST['correction_reason']??'')));
    $ok=counter1904_correct($id,$to,$reason,$token,wp_unslash($_POST['oc_password']??''));
    if($ok)audit1904_notify($GLOBALS['oc_committed_event']);
    c1904_redirect_with(c1904_staff_link('cafe_receipt',['id'=>$id]),$ok?'Payment method corrected. Reprint the updated receipt.':($GLOBALS['oc_reauth_error']??'Unable to save. Check access and refresh the receipt before retrying.'),!$ok);
    exit;
},9);
