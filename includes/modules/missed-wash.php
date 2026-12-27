<?php
defined('ABSPATH')||exit;
function m14_allowed(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||!c1904_is_staff()||!is_super_admin())return false;
 return true; // Only super admin may add or edit missed washes (Promise 2026-12-19).
 $r=wp_get_current_user()->roles;
 return !!array_intersect($r,['c1904_clerk','c1904_manager'])||(in_array('c1904_admin',$r,true)&&fv_job(wp_get_current_user())==='carwash');
}
function m14_when($s){
 $t=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$s,wp_timezone());
 return $t&&$t->format('Y-m-d\TH:i')===$s&&$t->getTimestamp()<=time()&&$t->format('Y')>='2000'?$t->format('Y-m-d H:i:s'):'';
}
function m14_notify($id,$audit,$mode='recorded'){
 $to=c1904_rq_users('c1904_ceo');
 foreach(get_super_admins() as $login)if($u=get_user_by('login',$login))$to[]=$u->user_email;
 $sent=[];$w=c1904_get_wash($id);
 $body="Missed wash #$id\nRecorded by ".wp_get_current_user()->display_name." (staff #".get_current_user_id().")\nService time: $w->created_at Lagos\nLogged at: ".$audit['logged']." Lagos\nService: $w->wash_name\nWasher: $w->washer_name\nAmount: NGN $w->amount\nPayment: $w->payment_method\nReason: ".$audit['why']."\nReview the service day in Car Wash history.";
 foreach(array_unique(array_map('strtolower',$to)) as $email)if(is_email($email))$sent[hash('sha256',$email)]=wp_mail($email,"1904 Solutions | Missed wash #$id $mode",$body);
 update_option('m14_mail_'.$id,$sent,false);
 return $sent&&!in_array(false,$sent,true);
}
function m14_save($p){
 global $wpdb;
 if(!m14_allowed())return 'Only a Car Wash clerk or manager can log a missed wash.';
 $at=m14_when((string)($p['m14_at']??''));$why=trim(sanitize_textarea_field($p['m14_why']??''));
 if(!$at||!$why)return 'Enter the original Lagos date and time and a reason. Future times are not allowed.';
 if(!empty($p['booking_id'])||!in_array($p['payment_method']??'',['CASH','TRANSFER','POS'],true))return 'Use cash, transfer or card for an already paid walk-in. No wallet charge will be made.';
 $d=['created_at'=>$at,'recorded_by'=>get_current_user_id(),'status'=>'OK','payment_method'=>$p['payment_method'],'customer_id'=>absint($p['customer_id']??0),'plate'=>c1904_normalize_plate($p['plate']??''),'vehicle_type'=>c1904_clean_vehicle($p['vehicle_type']??''),'time_of_day'=>substr($at,11,2)<12?'MORNING':(substr($at,11,2)<17?'AFTERNOON':'EVENING')];
 foreach(['client_name','client_phone','make','model','color','year']as $k)$d[$k]=sanitize_text_field($p[$k]??'');
 if(!$d['plate']||!$d['client_name']||!$d['color']||!$d['make']||!$d['vehicle_type'])return 'Complete the customer, vehicle and number plate fields.';
 if($d['customer_id']&&!get_userdata($d['customer_id']))return 'Check the customer selection.';
 $washer=c1904_get_washer(absint($p['washer_id']??0));
 if(!$washer||!$washer->active)return 'Select an active washer.';
 $d['washer_id']=$washer->id;$d['washer_name']=$washer->name;
 $r=c1904_pick_items($p,$d['vehicle_type'],(array)($p['amounts']??[]),true);
 if(is_wp_error($r))return $r->get_error_message();
 [$items,$total]=$r;
 if(!$items||$total<=0||(int)$total!==absint($p['m14_amount']??0))return 'The payment must match the selected services. Check prices before saving.';
 $d+=['items'=>wp_json_encode($items),'amount'=>$total,'wash_type_id'=>$items[0]['id'],'wash_name'=>c1904_items_label($items)];
 $audit=['by'=>get_current_user_id(),'logged'=>c1904_now(),'service'=>$at,'why'=>$why,'amount'=>$total,'washer'=>$washer->id];
 $d['remark']='Missed entry · logged '.$audit['logged'].' · '.$why.' '.sanitize_textarea_field($p['remark']??'');
 $table=c1904_table('washes');$plate=strtoupper(str_replace(' ','',$d['plate']));$day=substr($at,0,10);
 $key='m14_'.md5($day.$plate);
 if(1!=(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$key)))return 'Another entry is being saved. Check history and retry.';
 try{
 $dup=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE status='OK' AND DATE(created_at)=%s AND UPPER(REPLACE(plate,' ',''))=%s LIMIT 1",$day,$plate));
 if($wpdb->last_error)return 'Unable to verify history.';
 if($dup)return 'Already recorded on this date as wash #'.$dup.'.';
 if(false===$wpdb->query('START TRANSACTION'))return 'Unable to start saving.';
 try{
 if(!$wpdb->insert($table,$d))throw new Exception();
 $id=(int)$wpdb->insert_id;
 if(!$wpdb->insert($wpdb->options,['option_name'=>'m14_record_'.$id,'option_value'=>maybe_serialize($audit),'autoload'=>'no']))throw new Exception();
 if(false===$wpdb->query('COMMIT'))throw new Exception();
 }catch(Throwable $e){$wpdb->query('ROLLBACK');return 'Could not save the missed wash. Check history.';}
 }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));}
 $ok=m14_notify($id,$audit);
 c1904_redirect_with(c1904_staff_link('log',['missed'=>1]),"Saved missed wash #$id for $day. ".($ok?'Alerts submitted.':'Email failed. Inform the CEO and Super Admin. Do not resubmit.'),!$ok);exit;
}

add_action('init',function(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||empty($_POST['c1904_staff_action']))return;
 $a=$_POST['c1904_staff_action'];
 if(in_array($a,['edit_wash','wash_remark','remark','set_remark'],true)&&get_option('m14_record_'.absint($_POST['wash_id']??0))&&!m14_allowed())wp_die('Only Car Wash managers and clerks may edit a missed entry.','',['response'=>403]);
 if($a!=='log_wash'||empty($_POST['m14']))return;
 if(isset($_GET['pv19'])||!m14_allowed()||!wp_verify_nonce($_POST['_c1904']??'','c1904s_log_wash'))wp_die('Access denied.','',['response'=>403]);
 $msg=m14_save(wp_unslash($_POST));
 unset($_POST['c1904_staff_action']);c1904_flash($msg,'error');
},6);
add_action('wp_footer',function(){
 if(!m14_allowed()||isset($_GET['edit'])||isset($_GET['booking']))return;
 ?>
 <script>(()=>{const f=document.getElementById('c1904-log');if(!f||f.querySelector('[name=wash_id]'))return;
 const wrap=document.createElement('div');wrap.className='ui-card';wrap.style.cssText='padding:16px;margin-bottom:14px;border:1px solid #c6a357;border-radius:16px';
 wrap.innerHTML='<label style="display:flex;align-items:center;gap:10px;font-weight:700"><input type="checkbox" name="m14" value="1" style="width:20px;height:20px"> Record a missed wash</label><fieldset style="border:0;padding:10px 0 0;min-width:0"><p class="ui-fine">For an already paid walk-in. Uses current service prices. The CEO and Super Admin will receive an email.</p><label>Service date and time · Lagos<input type="datetime-local" name="m14_at" required></label><label>Amount received (₦)<input name="m14_amount" type="number" min="1" step="1" required></label><label>Why was it missed?<input name="m14_why" maxlength="180" required></label></fieldset>';
 f.prepend(wrap);
 const check=f.elements.m14,fields=wrap.querySelector('fieldset'),submit=f.querySelector('[type=submit]'),orig=submit.textContent;
 const old=<?=wp_json_encode(array_map('sanitize_text_field',array_intersect_key(wp_unslash($_POST),array_flip(['m14','m14_amount','m14_at','m14_why']))),JSON_HEX_TAG|JSON_HEX_AMP)?>;
 for(const [k,v] of Object.entries(old))if(k==='m14')check.checked=true;else f.elements[k].value=v;
 if(<?=isset($_GET['missed'])?'true':'false'?>){check.checked=true;const row=check.closest('label');row.style.display='none';row.insertAdjacentHTML('afterend','<b>Details of the missed wash</b>')}
 function toggle(){fields.hidden=fields.disabled=!check.checked;fields.style.display=check.checked?'grid':'none';fields.style.gap='10px';submit.textContent=check.checked?'Save missed wash':orig;for(const el of f.querySelectorAll('[name=payment_method][value=WALLET]')){if(check.checked){if(!el.disabled)el.dataset.m14off=1;el.checked=false};if(check.checked)el.disabled=true;else if(el.dataset.m14off)el.disabled=false}}
 check.onchange=toggle;toggle();
 })()</script><?php
},99);

function m14_editable($row){
 return $row&&$row->status==='OK'&&m14_allowed()&&get_option('m14_record_'.$row->id);
}
add_action('init',function(){
 if(!isset($_POST['fix14'])||get_current_blog_id()!==3)return;
 global $wpdb;
 $id=absint($_POST['fix14']);$w=c1904_get_wash($id);
 if(isset($_GET['pv19'])||!m14_editable($w)||!wp_verify_nonce($_POST['token14']??'','fix14_'.$id.'_'.$w->created_at))wp_die('Refresh the wash log before editing.','',['response'=>403]);
 $at=m14_when(sanitize_text_field($_POST['when14']??''));$reason=sanitize_text_field(wp_unslash($_POST['why14']??''));
 if(!$at||$at===$w->created_at||!$reason)wp_die('Enter a different past time and explain the correction.');
 $day=substr($at,0,10);$plate=strtoupper(str_replace(' ','',$w->plate));$key='m14_'.md5($day.$plate);$table=c1904_table('washes');
 if(1!=(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$key)))wp_die('Please retry.');
 $a=['by'=>get_current_user_id(),'logged'=>c1904_now(),'service'=>$at,'why'=>'Changed from '.$w->created_at.' · '.$reason];$ok=false;
 try{
 $dup=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE status='OK' AND id<>%d AND DATE(created_at)=%s AND UPPER(REPLACE(plate,' ',''))=%s LIMIT 1",$id,$day,$plate));
 if(!$dup&&!$wpdb->last_error&&false!==$wpdb->query('START TRANSACTION')){
 $ok=1===$wpdb->update($table,['created_at'=>$at,'time_of_day'=>substr($at,11,2)<12?'MORNING':(substr($at,11,2)<17?'AFTERNOON':'EVENING')],['id'=>$id,'status'=>'OK','created_at'=>$w->created_at])&&$wpdb->insert($wpdb->options,['option_name'=>'m14_fix_'.$id.'_'.wp_generate_uuid4(),'option_value'=>maybe_serialize($a),'autoload'=>'no']);
 $ok=false!==$wpdb->query($ok?'COMMIT':'ROLLBACK')&&$ok;
 }
 }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));}
 if(!$ok)wp_die('Could not change the date. Check for another wash on the same day.');
 $sent=m14_notify($id,$a,'corrected');
 c1904_redirect_with(c1904_staff_link('log',['missed'=>1]),'Service date corrected. '.($sent?'Alerts submitted.':'Email failed. Notify management.'),!$sent);exit;
},6);
add_action('wp_footer',function(){
 if(!m14_allowed()||($_GET['tab']??c1904_home_screen())!=='log'||isset($_GET['edit']))return;
 global $wpdb;$list=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 40",$wpdb->esc_like('m14_record_').'%'));
 if(!$list)return;
 echo '<template id="recent14"><details class="ui-card"><summary>Correct a recent missed wash</summary>';
 foreach($list as $key){
 $id=absint(substr($key,11));$w=c1904_get_wash($id);if(!m14_editable($w))continue;
 echo '<details style="padding:12px"><summary>'.esc_html('#'.$id.' · '.$w->plate.' · '.$w->created_at).'</summary><form method="post" class="ui-form"><input name="fix14" type="hidden" value="'.$id.'"><input type="hidden" name="token14" value="'.esc_attr(wp_create_nonce('fix14_'.$id.'_'.$w->created_at)).'"><label>Correct service time · Lagos<input required type="datetime-local" name="when14" value="'.esc_attr(str_replace(' ','T',substr($w->created_at,0,16))).'"></label><label>Reason<input required name="why14" maxlength="180"></label><button class="ui-btn">Update and notify management</button></form></details>';
 }
 echo '</details></template><script>document.getElementById("c1904-log")?.before(document.getElementById("recent14").content.cloneNode(true))</script>';
},102);
