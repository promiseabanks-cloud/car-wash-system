<?php
defined('ABSPATH')||exit;
function rf19_allowed($o){
 return $o && $o->status==='OK' && $o->source==='COUNTER' && !$o->wallet_tx_id && empty($o->pay_ref) && (int)$o->amount>0 && in_array($o->payment_method,['CASH','TRANSFER','POS'],true) && get_current_blog_id()===3 && cafe1904_waiter_access() && audit1904_owner($o);
}
function rf19_nonce($o){
 return 'rf19_'.$o->id.'_'.hash('sha256',wp_json_encode([$o->items,(int)$o->amount,$o->payment_method,(int)$o->cashier_id,$o->customer_name,$o->status]));
}
function rf19_password($pass){
 $u=wp_get_current_user();
 $k='oc1904_tries_'.$u->ID;
 $n=(int)get_transient($k);
 if(!$u->ID||$n>=5||!is_string($pass)||$pass===''||strlen($pass)>4096)return false;
 if(!wp_check_password($pass,$u->user_pass,$u->ID)){set_transient($k,$n+1,300);return false;}
 if($n)delete_transient($k);
 return true;
}
function rf19_gross($o){
 return preg_match('/^Partial refund · Original ([0-9]+)$/D',(string)$o->void_reason,$m)?(int)$m[1]:(int)$o->amount;
}
function rf19_form($o){
 if(!rf19_allowed($o))return '';
 $amount=esc_html(c1904_naira($o->amount));
 ob_start(); ?>
 <details class="ui-card no-print" style="padding:14px;margin:10px 0">
 <summary style="font-weight:700;color:#992d24;cursor:pointer">Refund · <?=$amount?> available</summary>
 <form method="post" class="ui-form" style="margin-top:14px" data-confirm="Confirm the selected refund amount? This records money already returned." data-confirm-title="Record refund" data-confirm-ok="Record refund" data-tone="danger">
 <?php wp_nonce_field(rf19_nonce($o),'rf19_token',false); ?>
 <input type="hidden" name="rf19_id" value="<?=(int)$o->id?>">
 <fieldset style="border:0;padding:0"><legend>Refund type</legend>
 <label><input required type="radio" name="rf19_kind" value="full" onchange="this.form.rf19_amount.disabled=true;this.form.rf19_amount.value='';this.form.dataset.confirm='Record a full refund of <?=$amount?>?'"> Full remaining balance · <?=$amount?></label><br>
 <?php if((int)$o->amount>1): ?><label><input required type="radio" name="rf19_kind" value="part" onchange="this.form.rf19_amount.disabled=false;this.form.rf19_amount.focus()"> Partial refund</label><?php endif; ?>
 <label class="ui-field"><span>Partial amount (₦)</span><input disabled required type="number" name="rf19_amount" inputmode="numeric" min="1" max="<?=(int)$o->amount-1?>" step="1" oninput="this.form.dataset.confirm='Record a partial refund of ₦'+Number(this.value).toLocaleString('en-NG')+'?'"></label></fieldset>
 <p>This records a completed refund only. It cannot send money. If the customer paid another way, use Edit payment method instead.</p>
 <label class="ui-field"><span>Refund reason</span><input required maxlength="120" name="rf19_reason"></label>
 <?php if($o->payment_method!=='CASH'): ?><label class="ui-field"><span>Bank or terminal refund reference</span><input name="rf19_ref" required maxlength="60" placeholder="Reference only, no card details"></label><?php endif; ?>
 <label><input type="checkbox" name="rf19_paid" value="1" required> I verified that the selected amount was returned to the customer via <?=esc_html(c1904_payment_methods()[$o->payment_method]??$o->payment_method)?>.</label>
 <label class="ui-field"><span>Your account password</span><input type="password" name="rf19_pass" required autocomplete="current-password" maxlength="4096"></label>
 <p class="ui-fine">Accounts, CEO and super admins will be notified. You cannot undo this here.</p>
 <button class="ui-btn ui-btn--danger">Record refund</button></form></details>
 <?php return ob_get_clean();
}
function rf19_commit($id,$p,$table){
 global $wpdb;
 $reason=trim(sanitize_text_field($p['rf19_reason']??''));
 $ref=trim(sanitize_text_field($p['rf19_ref']??''));
 if(!$reason||mb_strlen($reason)>120||mb_strlen($ref)>60||($p['rf19_paid']??'')!=='1')return false;
 if(false===$wpdb->query('START TRANSACTION'))return false;
 try{
 $o=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d FOR UPDATE",$id));
 if(!rf19_allowed($o)||!wp_verify_nonce($p['rf19_token']??'',rf19_nonce($o))||($o->payment_method!=='CASH'&&!$ref))return false;
 $balance=(int)$o->amount;
 $kind=$p['rf19_kind']??'';
 if(!in_array($kind,['full','part'],true))return false;
 $full=$kind==='full';
 $raw=$p['rf19_amount']??'';
 if($full&&$raw!=='')return false;
 if(!$full&&(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,11}$/D',$raw)||(int)$raw>=$balance))return false;
 $sum=$full?$balance:(int)$raw;
 $left=$balance-$sum;
 $gross=rf19_gross($o);
 $detail=($full?'Full balance refund':'Partial refund').' · '.c1904_naira($sum).' · '.$o->payment_method.' · Original '.c1904_naira($gross).' · Net '.c1904_naira($left);
 if($ref)$reason.=' · Ref '.$ref;
 $uid=get_current_user_id();
 $update=$full?['status'=>'VOID','amount'=>$gross,'void_reason'=>'Refunded in full','voided_by'=>$uid]:['amount'=>$left,'void_reason'=>'Partial refund · Original '.$gross];
 if(1!==$wpdb->update($table,$update,['id'=>$id,'status'=>'OK']))return false;
 $event=audit1904_log($o,$detail,$reason);
 if(!$event)return false;
 $ok=false!==$wpdb->query('COMMIT');
 return $ok?$event:false;
 }finally{if(empty($ok))$wpdb->query('ROLLBACK');}
}
add_action('init',function(){
 if(get_current_blog_id()!==3||($_SERVER['REQUEST_METHOD']??'')!=='POST')return;
 $legacy=sanitize_key($_POST['c1904_staff_action']??'')==='cafe_void';
 if(!$legacy&&!isset($_POST['rf19_id']))return;
 $id=absint($_POST[$legacy?'order_id':'rf19_id']??0);
 $o=c1904_cafe_get_order($id);
 if(!$o||!cafe1904_waiter_access())wp_die('Access denied.','',['response'=>403]);
 $p=wp_unslash($_POST);
 $valid=$legacy?wp_verify_nonce($p['_c1904']??'','c1904s_cafe_void'):(rf19_allowed($o)&&wp_verify_nonce($p['rf19_token']??'',rf19_nonce($o)));
 if(!$valid)wp_die('Refresh the order and check your access.','',['response'=>403]);
 $url=c1904_staff_link('cafe_receipt',['id'=>$id]);
 if(!rf19_password($p['rf19_pass']??'')){
 c1904_redirect_with($legacy?c1904_staff_link('cafe_sales'):$url,'No change saved. Enter your own password. After five failed attempts wait five minutes.',true);exit;
 }
 if($legacy){
 if(rf19_gross($o)>(int)$o->amount)wp_die('Open the receipt and refund the remaining balance instead.');
 return;
 }
 $event=rf19_commit($id,$p,c1904_table('cafe_orders'));
 if($event)audit1904_notify($event);
 c1904_redirect_with($url,$event?'Refund recorded. No money was sent by the app.':'Refund not recorded. Check the receipt and refund details before retrying.',!$event);exit;
},8);
add_action('template_redirect',function(){
 if(get_current_blog_id()!==3||!cafe1904_waiter_access())return;
 $tab=$_GET['tab']??'';
 if($tab==='cafe_receipt'){
 $o=c1904_cafe_get_order(absint($_GET['id']??0));
 $form=rf19_form($o);
 $summary='';
 if($o&&($o->void_reason==='Refunded in full'||rf19_gross($o)>(int)$o->amount)){
 $gross=rf19_gross($o);$net=$o->status==='VOID'?0:(int)$o->amount;
 $summary='<div class="cafe-receipt__pay"><span>Original</span><b>'.esc_html(c1904_naira($gross)).'</b></div><div class="cafe-receipt__pay"><span>Refunded</span><b>−'.esc_html(c1904_naira($gross-$net)).'</b></div><div class="cafe-receipt__total"><span>NET PAID</span><b>'.esc_html(c1904_naira($net)).'</b></div>';
 }
 ob_start(function($h)use($form,$summary){
 if($summary)$h=preg_replace_callback('~<div class="cafe-receipt__total">.*?</div>~s',fn()=>$summary,$h,1);
 $tag='<div class="cafe-actions no-print">';
 return str_replace([$tag,'VOIDED · Refunded in full'],[$tag.$form,'REFUNDED IN FULL'],$h);
 });
 }elseif(in_array($tab,['cafe_sales','cafe_orders'],true)){
 ob_start(function($h){
 $needle='<input type="hidden" name="c1904_staff_action" value="cafe_void">';
 return str_replace($needle,$needle.'<input type="password" name="rf19_pass" placeholder="Your account password" aria-label="Your account password" required autocomplete="current-password">',$h);
 });
 }
},-86);
