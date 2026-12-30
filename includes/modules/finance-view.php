<?php
defined('ABSPATH')||exit;
function fv_jobs(){return ['cafe'=>'Café manager','carwash'=>'Car Wash manager','buyer'=>'Procurement Officer','control'=>'Internal Control','accounts'=>'Accountant','viewer'=>'Reports only'];}
function fv_roster(){
 static $staff=null;
 if($staff!==null)return $staff;
 $staff=[];
 $roles=array_values(array_filter(array_keys(wp_roles()->roles),fn($v)=>str_starts_with($v,'c1904_')));
 foreach(get_users(['blog_id'=>3,'role__in'=>$roles,'orderby'=>'display_name','order'=>'ASC']) as $u)$staff[$u->ID]=$u;
 return $staff;
}
function fv_fixed($u){
 return is_super_admin($u->ID)||array_intersect($u->roles,['administrator','c1904_ceo','c1904_cfo','c1904_accountant','c1904_control','c1904_procurement','c1904_manager']);
}
function fv_job($u){
 if($u->ID===2147483619&&$u===wp_get_current_user()&&isset($GLOBALS['pv19_assignment']))return $GLOBALS['pv19_assignment'];
 if(!$u->ID||!is_user_member_of_blog($u->ID,3)||is_super_admin($u->ID))return '';
 $v=get_option('fv_job_'.$u->ID,'');
 return isset(fv_jobs()[$v])?$v:'';
}
function fv_team(){
 $n=['Manager'=>0,'Café manager'=>0,'Car Wash manager'=>0,'Accountant'=>0,'Procurement Officer'=>0,'Internal Control'=>0];
 foreach(fv_roster() as $u){
 $j=fv_job($u);
 if(!$j)foreach(['c1904_accountant'=>'accounts','c1904_procurement'=>'buyer','c1904_control'=>'control'] as $k=>$v)if(in_array($k,$u->roles,true))$j=$v;
 if(!$j&&in_array('c1904_kitchen',$u->roles,true))$j='cafe';
 if(!$j&&in_array('c1904_manager',$u->roles,true))$j=get_user_meta($u->ID,'c1904_unit',true);
 if(in_array($j,['both','carwash','cafe'],true)){
 $n['Manager']++;
 if($j!=='carwash')$n['Café manager']++;
 if($j!=='cafe')$n['Car Wash manager']++;
 }elseif(isset(fv_jobs()[$j],$n[fv_jobs()[$j]]))$n[fv_jobs()[$j]]++;
 }
 return $n;
}
function fv_assign($p){
 global $wpdb;
 fh_need(fh_who()==='executive','Executive access required.');
 $id=absint($p['staff']??0);$u=fv_roster()[$id]??null;$job=$p['grant']??'';
 fh_need($u&&$id!==get_current_user_id()&&(!fv_fixed($u)||is_super_admin())&&!is_super_admin($id)&&($job==='remove'||isset(fv_jobs()[$job])),'Select an eligible staff member and access level.');
 $old=fv_job($u);$new=$job==='remove'?'':$job;
 fh_need($old!==$new,'No access change selected.');
 if($old==='buyer'||(!$old&&in_array('c1904_procurement',$u->roles,true))){
 foreach($wpdb->get_col("SELECT note FROM ".c1904_table('rq')." WHERE status NOT IN ('CLOSED','REJECTED')") as $json)fh_need((int)(json_decode($json,true)['buyer']??0)!==$id,'Close or reject this buyer’s open requests before reassignment.');
 }
 $key='fv_job_'.$id;
 $ok=$new?update_option($key,$new,false):delete_option($key);
 fh_need($ok,'Access was not changed. Reload this page.');
 c1904_fin_audit('Finance access',$u->display_name.' #'.$id.' · '.(fv_jobs()[$old]??'Default').' → '.(fv_jobs()[$new]??'Default'));
 return fh_url('access');
}
function fv_access(){
 if(fh_who()!=='executive')return;
 fh_begin('access');
 echo '<h2>Assign Finance access</h2><p>Select a staff member from 1904. One Finance assignment applies at a time. Their regular job stays unchanged.</p><div class="row"><label>Staff member<select name="staff" required><option value="">Choose a name</option>';
 foreach(fv_roster() as $u){
 if((fv_fixed($u)&&!is_super_admin())||is_super_admin($u->ID)||$u->ID===get_current_user_id())continue;
 echo '<option value="'.(int)$u->ID.'">'.esc_html($u->display_name.' · '.$u->user_email.' · '.(fv_jobs()[fv_job($u)]??'Default')).'</option>';
 }
 echo '</select></label><label>Finance access<select name="grant" required><option value="">Choose access</option>';
 foreach(fv_jobs()+['remove'=>'Remove assignment · restore default'] as $k=>$v)echo '<option value="'.$k.'">'.$v.'</option>';
 echo '</select></label></div><small>Managers see their department. Accounts can verify, record releases and reconcile. Internal Control reviews evidence. Reports only shows both departments. Choose different people for each duty.</small><button>Save access</button></form><section><h2>Staff directory</h2>';
 foreach(fv_roster() as $u){
 $role=wp_roles()->roles[current($u->roles)]['name']??'Staff';
 echo '<div class="pair"><span>'.esc_html($u->display_name).'<br><small>'.esc_html($role).'</small></span><b>'.esc_html(fv_jobs()[fv_job($u)]??(fv_fixed($u)?'From staff role':'Default')).'</b></div>';
 }
 echo '<p>Super admins can reassign Finance access for all staff. Removing an assignment restores access from the staff role.</p></section>';
}
function fv_period(){
 $today=c1904_today();$ts=strtotime($today.' 12:00 UTC');
 $d=tx1904_day($_GET['date']??'');
 $preset=['today'=>['Today',$today,$today],'yesterday'=>['Yesterday',gmdate('Y-m-d',$ts-86400),gmdate('Y-m-d',$ts-86400)],'week'=>['This week',gmdate('Y-m-d',$ts-(gmdate('N',$ts)-1)*86400),$today],'month'=>['This month',substr($today,0,7).'-01',$today]];
 $k=sanitize_key($_GET['period']??'today');
 if(!isset($preset[$k]))$k='today';
 return [$d?:$preset[$k][1],$d?:$preset[$k][2],$d?'date':$k,$preset];
}
function fv_range($page){
 [$a,$b,$k,$options]=fv_period();
 echo '<div class="pair fvPeriod"><nav>';
 foreach($options as $key=>$r)echo '<a class="'.($k===$key?'active':'').'" href="'.esc_url(fh_url($page,['period'=>$key])).'">'.$r[0].'</a>';
 echo '</nav><form method="get" class="row"><input type="hidden" name="tab" value="expenses"><input type="hidden" name="finance" value="'.esc_attr($page).'"><input aria-label="Finance date" type="date" name="date" value="'.esc_attr($b).'" max="'.c1904_today().'" onchange="this.form.submit()"><noscript><button>View</button></noscript></form></div>';
}
function fv_money($v){return ($v<0?'−':'').'₦'.number_format(abs($v),round($v,2)==round($v)?0:2);}
function fv_totals($a,$b,$units){
 global $wpdb;
 $x=['sales'=>0,'count'=>0,'washer'=>0,'expenses'=>0,'channels'=>[],'sources'=>[],'costs'=>[],'units'=>[],'categories'=>[],'void'=>0,'refund'=>0,'refunds'=>0];
 foreach($units as $k=>$label){
 $cw=$k==='carwash';
 $t=c1904_table($cw?'washes':'cafe_orders');
 $src=$cw?"IF(booking_id>0,'Booking','Walk-in')":"CASE source WHEN 'CHOWDECK' THEN 'Chowdeck' WHEN 'ONLINE' THEN 'Online' WHEN 'MEMBER' THEN 'Membership' ELSE 'Counter' END";
 $share=$cw?'IF(washer_id>0,amount,0)':'0';
 $rows=$wpdb->get_results($wpdb->prepare("SELECT payment_method AS method,$src AS origin,COUNT(*) AS n,SUM(amount) AS total,SUM($share) AS base FROM $t WHERE status='OK' AND created_at>=%s AND created_at<%s GROUP BY method,origin",$a.' 00:00:00',gmdate('Y-m-d',strtotime($b.' +1 day')).' 00:00:00'));
 $unit=['sales'=>0,'count'=>0,'by'=>[]];
 if($cw&&function_exists('c1904_mb_free_total'))$x['washer']+=c1904_mb_free_total($a,$b);
 foreach($rows as $r){
 $amt=(float)$r->total;$method=c1904_payment_labels()[$r->method]??($r->method?:'Other');
 $x['count']+=(int)$r->n;$unit['count']+=(int)$r->n;$x['sales']+=$amt;$unit['sales']+=$amt;
 $x['washer']+=(float)$r->base;
 $unit['by'][$method]=($unit['by'][$method]??0)+$amt;
 $x['channels'][$method]=($x['channels'][$method]??0)+$amt;
 $origin=$label.' · '.$r->origin;$x['sources'][$origin]=($x['sources'][$origin]??0)+$amt;
 }
 $x['units'][$label]=$unit;
 $stats=$wpdb->get_results($wpdb->prepare("SELECT status,void_reason,amount FROM $t WHERE created_at>=%s AND created_at<%s AND (status='VOID' OR (status='OK' AND void_reason LIKE 'Partial refund%%'))",$a.' 00:00:00',gmdate('Y-m-d',strtotime($b.' +1 day')).' 00:00:00'));
 foreach($stats as $o){
 if(!$cw&&($o->void_reason==='Refunded in full'||str_starts_with($o->void_reason,'Partial refund · Original '))){
 $x['refunds']++;$x['refund']+=$o->status==='VOID'?(float)$o->amount:max(0,rf19_gross($o)-$o->amount);
 }else $x['void']++;
 }
 }
 $x['washer']=round($x['washer']*C1904_WASHER_SHARE);
 foreach(c1904_expenses_between($a,$b) as $e){
 if($e->status!=='OK'||(!isset($units[$e->unit])&&count($units)!==2))continue;
 $label=$units[$e->unit]??'Shared';$x['expenses']+=(float)$e->amount;
 $x['costs'][$label]=($x['costs'][$label]??0)+$e->amount;
 $x['categories'][$e->category]=($x['categories'][$e->category]??0)+$e->amount;
 }
 $x['tax']=function_exists('t14_data')?t14_data($a,$b,$units):['vat'=>0,'cons'=>0];$x['taxDue']=($x['tax']['vat']+$x['tax']['cons'])/100;
 $x['net']=$x['sales']-$x['taxDue']-$x['washer']-$x['expenses'];return $x;
}
function fv_line($name,$amt,$extra=''){
 echo '<div class="pair"><span>'.esc_html($name).($extra!==''?'<br><small>'.esc_html($extra).'</small>':'').'</span><b>'.esc_html(fv_money($amt)).'</b></div>';
}
function fv_bars($title,$data){
 echo '<section><h2>'.esc_html($title).'</h2>';
 if(!$data)echo '<small>No activity in this period.</small>';
 arsort($data);$sum=max(1,array_sum($data));
 foreach($data as $label=>$amt){
 echo '<div class="fvBar"><div class="pair"><span>'.esc_html($label).'</span><b>'.esc_html(fv_money($amt)).'</b></div><div class="fvTrack"><i style="width:'.min(100,max(0,round(100*$amt/$sum,2))).'%"></i></div></div>';
 }
 echo '</section>';
}
function fv_chowdeck_payouts($a,$b){
 global $wpdb;
 $table=c1904_table('chowdeck_orders');
 return $wpdb->get_row($wpdb->prepare(
  "SELECT COUNT(*) AS orders, COUNT(payout) AS paid,
    SUM(payout) AS recorded,
    SUM(CASE WHEN status='success' AND payout IS NULL AND gross IS NOT NULL THEN 1 ELSE 0 END) AS awaiting,
    SUM(CASE WHEN status='success' AND payout IS NULL THEN ROUND(gross * (1 - rate / 100), 2) ELSE 0 END) AS estimate
   FROM $table WHERE status <> 'rejected' AND placed_at >= %s AND placed_at < %s",
  $a.' 00:00:00',gmdate('Y-m-d',strtotime($b.' +1 day')).' 00:00:00'
 ));
}
function fv_report($page,$role){
 global $wpdb;
 [$a,$b,$key]=fv_period();$args=$key==='date'?['date'=>$a]:['period'=>$key];
 $units=fh_units();$x=fv_totals($a,$b,$units);$full=count($units)===2;
 $view=in_array($role,['executive','accounts','control','cfo','viewer','manager'],true);
 fv_range($page);
 $label=gmdate('j M Y',strtotime($a)).($a===$b?'':' – '.gmdate('j M Y',strtotime($b)));
 echo '<div class="pair"><small>'.esc_html($label.' · Lagos · '.implode(' + ',$units)).'</small><a class="chip" href="'.esc_url(fh_url($page,$args)).'">Refresh</a></div>';
 if($view){
 echo '<a class="pair fvPanel" href="'.esc_url(fh_url('tax',$args)).'"><strong>Tax · '.fv_money($x['taxDue']).'</strong><small>VAT '.fv_money($x['tax']['vat']/100).' · Consumption '.fv_money($x['tax']['cons']/100).' →</small></a>';
 echo '<div class="fvNumbers">';
 foreach([['Sales',$x['sales'],$x['count'].' paid transactions','revenue'],['Expenses',$x['expenses'],'Recorded spending','spend'],isset($units['carwash'])?['Washer pay',$x['washer'],'Share of eligible washes','pnl']:['Average order',$x['count']?$x['sales']/$x['count']:0,'Per paid order',isset(dm19_tabs()['cafesales'])?'cafesales':'revenue'],[$full?'Net after costs':'Department net',$x['net'],$full?'After tax, expenses and washer pay':'Before shared expenses','pnl']] as [$title,$v,$desc,$dest])echo '<a class="fvMetric" href="'.esc_url(fh_url($dest,$args)).'">'.esc_html($title).'<b>'.esc_html(fv_money($v)).'</b><small>'.esc_html($desc).'</small></a>';
 echo '</div>';
 }
 if($view&&in_array($page,['home','revenue'],true)){
 echo '<div class="fvGrid">';
 foreach($x['units'] as $name=>$unit){
 echo '<section><div class="pair"><h2>'.esc_html($name).'</h2><small>'.$unit['count'].' sales · '.round(100*$unit['sales']/max(1,$x['sales'])).'%</small></div><strong class="fvValue">'.esc_html(fv_money($unit['sales'])).'</strong>';
 foreach($unit['by'] as $k=>$v)fv_line($k,$v);
 if(!$unit['count'])echo '<p>No paid sales.</p>';
 echo '</section>';
 }
 echo '</div><div class="fvGrid">';fv_bars('Sales sources',$x['sources']);fv_bars('Payment methods',$x['channels']);echo '</div>';
 if(isset($units['cafe'])&&function_exists('c1904_cds_can_view')&&c1904_cds_can_view()){
 $payouts=fv_chowdeck_payouts($a,$b);
 if(isset($x['channels']['Chowdeck'])||!empty($payouts->orders)){
 echo '<section><h2>Chowdeck</h2>';
 fv_line('Gross merchant sales',$x['channels']['Chowdeck']??0,'Synced orders already included in Café sales');
 if(!empty($payouts->paid))fv_line('Recorded payouts',(float)$payouts->recorded,'Settlement amounts grouped by original order date');
 if(!empty($payouts->awaiting))fv_line('Estimated payout due',(float)$payouts->estimate,'Completed orders awaiting a recorded payout');
 if(empty($payouts->paid)&&empty($payouts->awaiting))echo '<small>No settlement amounts for this period.</small>';
 if(current_user_can('manage_network_options'))echo '<a class="chip" href="'.esc_url(c1904_cds_link(['r'=>'custom','from'=>$a,'to'=>$b])).'">View Chowdeck settlements</a>';
 echo '</section>';
 }
 }
 echo '<section><h2>Sales adjustments</h2>';fv_line('Café refunds · '.$x['refunds'],$x['refund'],'Already reflected in sales by original sale date');
 echo '<small>'.(int)$x['void'].' other voids excluded. Wallet payments count as sales, not new deposits.</small></section>';
 }
 if(in_array($page,['home','pnl','spend'],true)){
 echo '<div class="fvGrid">';fv_bars('Expenses by category',$x['categories']);fv_bars('Expenses by department',$x['costs']);echo '</div>';
 }
 if($page==='pnl'){
 echo '<section><h2>Profit &amp; loss</h2>';
 foreach($x['units'] as $k=>$u)fv_line($k.' sales',$u['sales']);
 if(isset($units['carwash']))fv_line('Washer pay',-$x['washer']);fv_line('Taxes collected',-$x['taxDue']);fv_line('Posted expenses',-$x['expenses']);fv_line('Net after recorded costs',$x['net']);
 if(isset($x['channels']['Chowdeck']))echo '<p>Café sales include gross Chowdeck sales. <a href="'.esc_url(fh_url('revenue',$args)).'">Revenue</a> shows payouts separately.</p>';
 echo '<p>Unreconciled advances are excluded. Only costs posted to Expenses and washer pay are deducted.</p></section>';
 }
 if($page==='revenue'){
 echo '<section><h2>Sales register</h2>';
 foreach($units as $k=>$name){
 $cw=$k==='carwash';
 echo '<details open><summary>'.esc_html($name.' · '.$x['units'][$name]['count'].' paid').'</summary>';
 foreach(($cw?c1904_washes_between($a,$b):c1904_cafe_orders_between($a,$b)) as $o){
 if(!in_array($o->status,['OK','VOID'],true))continue;
 $title=$cw?'Wash #'.$o->id.' · '.$o->wash_name:c1904_cafe_receipt_no($o).' · '.c1904_cafe_source_label($o->source??'');
 $desc=mysql2date('j M, g:i a',$o->created_at).' · '.(c1904_payment_labels()[$o->payment_method]??$o->payment_method);
 if($o->status==='VOID')$desc.=' · '.($o->void_reason==='Refunded in full'?'Refunded':'Voided');
 if(!$cw&&$o->status==='OK'&&rf19_gross($o)>$o->amount)$desc.=' · Partial refund '.fv_money(rf19_gross($o)-$o->amount);
 if(function_exists('t14_read')&&($t=t14_read($o)))$desc.=' · VAT '.t14_cash($t['vat']).' · Consumption '.t14_cash($t['cons']);
 if($cw&&($m=get_option('m14_record_'.$o->id)))$desc.=' · Missed entry by '.(get_userdata($m['by'])->display_name??'Staff').' on '.$m['logged'].' · '.$m['why'];
 fv_line($title,$o->status==='VOID'?0:$o->amount,$desc);
 }
 echo '</details>';
 }
 echo '</section>';
 }
 if($page==='spend'){
 echo '<section><h2>Expense register</h2>';
 foreach(c1904_expenses_between($a,$b) as $e){
 if(!$full&&!isset($units[$e->unit]))continue;
 $desc=$e->spent_on.' · '.c1904_expense_side_label($e).' · '.$e->category;
 if($e->status!=='OK')$desc.=' · Voided';
 fv_line($e->item?:$e->category,$e->status==='OK'?$e->amount:0,$desc);
 if($e->proof_file&&current_user_can('c1904_expenses'))echo '<a class="chip" target="_blank" rel="noopener" href="'.esc_url(c1904_private_file_url('expense',$e->id)).'">View evidence</a>';
 }
 echo '</section>';
 if(current_user_can('c1904_expenses'))fv_tools('Expense entry, receipts and exports','/?tab=expenses&ledger=1');
 }
}
function fv_tools($title,$url){
 echo '<details class="fvPanel"><summary>'.esc_html($title).'</summary><iframe loading="lazy" title="'.esc_attr($title).'" data-path="'.esc_url($url).'" style="border:0;width:100%;height:75vh"></iframe></details><script>document.querySelectorAll(".fvPanel").forEach(d=>d.ontoggle=()=>{const f=d.querySelector("iframe");if(d.open&&!f.getAttribute("src"))f.src=f.dataset.path})</script>';
}
function fv_more($page){
 global $wpdb;
 echo '<section>';
 if($page==='audit'){
 echo '<h2>Audit trail · Latest 100</h2>';
 foreach($wpdb->get_results("SELECT action,detail,user_name,created_at FROM ".c1904_table('finance_audit')." ORDER BY id DESC LIMIT 100") as $r)echo '<div class="pair"><span><b>'.esc_html($r->action.' · '.$r->user_name).'</b><br>'.esc_html($r->detail).'</span><small>'.esc_html($r->created_at).'</small></div>';
 }elseif($page==='stock'){
 echo '<h2>Stock checks</h2>';
 $proc=c1904_inv_latest('proc');$acct=c1904_inv_latest('acct');$items=c1904_inv_items();
 if(!$items)echo '<p>No stock counts recorded yet.</p>';
 foreach($items as $i)echo '<div class="pair"><b>'.esc_html($i->name.' · '.$i->unit).'</b><span>'.esc_html('Procurement '.($proc[$i->id]->qty??'—').' · Accounts '.($acct[$i->id]->qty??'—')).'</span></div>';
 if(c1904_inv_side())fv_tools('Manage stock counts','/?tab=expenses&rq=stock');
 }elseif($page==='payroll'){
 echo '<h2>Payroll advice</h2>';$advice=c1904_adv_all();
 if(!$advice)echo '<p>No payroll advice submitted.</p>';
 foreach($advice as $a)echo '<div class="pair"><b>'.esc_html(c1904_adv_ref($a->id).' · '.$a->title).'</b><span>'.esc_html(c1904_adv_states()[$a->status][0]??$a->status).'</span></div>';
 fv_tools('Review payroll advice','/?tab=expenses&rq=advice');
 }
 echo '</section>';
}
function fv_tabs($role,$mine){
 $tabs=['home'=>'Overview'];
 if(in_array($role,['executive','accounts','control','manager','cfo','viewer'],true))$tabs+=['revenue'=>'Revenue','spend'=>'Expenses','pnl'=>'Profit & loss'];
 elseif(current_user_can('c1904_expenses'))$tabs['spend']='Expenses';
 if(!in_array($role,['viewer','hr'],true))$tabs+=['mine'=>'My tasks · '.count($mine),'list'=>'Requests'];
 if(in_array($role,['admin','manager'],true))$tabs['new']='+ Request';
 if(in_array($role,['executive','cfo','control'],true))$tabs['audit']='Audit';
 if(c1904_rq_can_see()&&current_user_can('c1904_expenses'))$tabs+=['stock'=>'Stock','payroll'=>'Payroll advice'];
 if($role==='executive')$tabs+=['access'=>'Staff access','settings'=>'Setup'];
 return $tabs;
}
