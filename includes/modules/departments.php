<?php
defined('ABSPATH')||exit;
function dm19_tabs(){
 if(!in_array(fh_who(),['manager','executive'],true))return [];
 $u=fh_units();$out=[];
 if(isset($u['carwash']))$out+=['washerpay'=>'Washer pay','washlog'=>'Wash history','washstock'=>'Car Wash stock'];
 if(isset($u['cafe']))$out+=['kitchen'=>'Kitchen & pastries','cafesales'=>'Café history','cafestock'=>'Café stock'];
 return $out;
}
function dm19_week($date){
 $ts=strtotime($date.' 12:00 UTC');$start=$ts-86400*(int)gmdate('w',$ts);
 return [gmdate('Y-m-d',$start),gmdate('Y-m-d',$start+518400)];
}
function dm19_events($prefix){
 global $wpdb;
 return array_map('maybe_unserialize',$wpdb->get_col($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_id DESC",$wpdb->esc_like('dm19_'.$prefix.'_').'%')));
}
function dm19_pay($start,$end){
 $out=[];foreach(c1904_washer_earnings($start,$end) as $r)$out[$r['washer_id']]=$r+['paid'=>0,'history'=>[]];
 foreach(dm19_events('pay_'.$end) as $e){
 $k=$e['washer'];$out[$k]??=['washer_id'=>$k,'name'=>$e['name'],'pay'=>0,'cars'=>0,'gross'=>0,'paid'=>0,'history'=>[]];
 $out[$k]['paid']+=$e['amount'];$out[$k]['history'][]=$e;
 }
 return $out;
}
function dm19_hidden($k,$v){echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';}
function dm19_payview($readonly=false){
 $today=c1904_today();$date=tx1904_day($_GET['date']??'')?:$today;
 [$start,$end]=dm19_week(min($date,$today));$rows=dm19_pay($start,$end);
 echo '<section><small>WASHER PAY · LAGOS</small><h2>'.esc_html($start.' to '.$end).'</h2><p>Sunday to Saturday · '.esc_html(100*C1904_WASHER_SHARE).'% of eligible washes. '.($readonly?'View only. Managers record payments.':'Record payments only after money changes hands.').'</p><nav>';
 if($end<'2026-12-13')echo '<p class="flag">Historical week · Earlier payouts were not imported. Check cash vouchers and transfer records before paying. '.($readonly?'':'Use Paid to record a payment already made.').'</p>';
 foreach(['Previous week'=>$start.' -1 day','This week'=>$today,'Next week'=>$end.' +1 day'] as $label=>$rel){
 $day=gmdate('Y-m-d',strtotime($rel));if($day<=$today)echo '<a href="'.esc_url($readonly?add_query_arg(['tab'=>'washer_earnings','date'=>$day],home_url('/')):fh_url('washerpay',['date'=>$day])).'">'.$label.'</a>';}
 echo '</nav><div class="row">';
 foreach(['Earned'=>array_sum(array_column($rows,'pay')),'Recorded paid'=>array_sum(array_column($rows,'paid')),($end<'2026-12-13'?'Unverified balance':'Outstanding')=>array_sum(array_map(fn($r)=>max(0,$r['pay']-$r['paid']),$rows))] as $label=>$v)echo '<div class="tile">'.$label.'<b>'.esc_html(fv_money($v)).'</b></div>';
 echo '</div></section>';
 if(!$rows)echo '<section>No assigned washes this week. Check the previous week for Saturday payments.</section>';
 foreach($rows as $id=>$r){
 $due=$r['pay']-$r['paid'];
 echo '<section><div class="pair"><h2>'.esc_html($r['name']).'</h2><b>'.esc_html($due<0?'Review overpayment '.fv_money(-$due):($due?fv_money($due).($end<'2026-12-13'?' unverified':' outstanding'):'Paid ✓')).'</b></div><p>'.esc_html($r['cars'].' washes · '.fv_money($r['gross']).' gross · '.fv_money($r['pay']).' earned').'</p>';
 if(!$readonly)foreach($r['history'] as $e)echo '<p>'.esc_html(fv_money($e['amount']).' · '.$e['at'].' · '.$e['by'].' · '.$e['method'].' · '.$e['ref']).'</p>';
 if(!$readonly&&$due>0&&$end<=$today){
 echo '<details><summary class="chip">Paid · '.esc_html(fv_money($due)).'</summary>';
 fh_begin('dm_paid');foreach(['week'=>$end,'washer'=>$id,'amount'=>$due,'previous'=>$r['paid']] as $k=>$v)dm19_hidden($k,$v);
 echo '<label>Method<select name="method"><option>Cash</option><option>Transfer</option></select></label><label>Payment reference or cash voucher<input required name="ref" maxlength="80"></label><label><input type="checkbox" name="confirmed" required value="1"> I paid '.esc_html($r['name'].' '.fv_money($due)).'.</label><button>Confirm paid</button></form></details>';
 }elseif($due>0)echo '<small>Payday · '.$end.'</small>';
 echo '</section>';
 }
}
function dm19_save($p){
 global $wpdb;
 $act=$p['fh_action'];$page=['dm_paid'=>'washerpay','dm_count'=>'kitchen','dm_cafe'=>'cafestock','dm_carwash'=>'washstock'][$act]??'';
 fh_need(isset(dm19_tabs()[$page]),'Department manager access required.');
 $today=c1904_today();$once=$p['once']??'';fh_need(wp_is_uuid($once));
 $e=['at'=>current_time('mysql'),'by'=>wp_get_current_user()->display_name,'actor'=>get_current_user_id()];
 $args=[];
 fh_need((int)$wpdb->get_var("SELECT GET_LOCK('c1904_finance_3',5)")===1,'Busy. Try again.');
 try{
 fh_need(false!==$wpdb->query('START TRANSACTION'));
 if($act==='dm_paid'){
 $date=tx1904_day($p['week']??'');fh_need($date&&$date<=$today,'Payment opens on Saturday.');
 [$start,$end]=dm19_week($date);fh_need($date===$end);
 $id=absint($p['washer']??0);$r=dm19_pay($start,$end)[$id]??null;
 fh_need($r&&($p['confirmed']??'')==='1'&&$r['paid']==fh_num($p['previous']??'',true)&&$r['pay']-$r['paid']==fh_num($p['amount']??''),'The balance changed or is already settled. Refresh before recording payment.');
 fh_need(in_array($p['method']??'',['Cash','Transfer'],true));
 $e+=['washer'=>$id,'name'=>$r['name'],'amount'=>$r['pay']-$r['paid'],'ref'=>fh_txt($p['ref']??'',80),'method'=>$p['method'],'gross'=>$r['gross'],'cars'=>$r['cars']];
 $prefix='pay_'.$end;$args=['date'=>$date];$note=$end.' · '.$r['name'].' #'.$id.' · '.fv_money($e['amount']).' · '.$e['ref'];
 }elseif($act==='dm_count'){
 $data=k1904_data($today);fh_need($data['stock']&&$data['stockRev']===($p['revision']??'')&&$today===($p['day']??''),'Stock changed. Refresh and check your counts.');
 $qty=[];foreach($data['stock'] as $id=>$v){$q=fh_num($p['qty'][$id]??'',true);fh_need($q<=99999);$qty[$id]=(int)$q;}
 $e+=['qty'=>$qty,'expected'=>$data['stock']];$prefix='close_'.$today;$note='Café pastries · '.$today;
 fh_need(update_option('kq19_close_'.$today,$e,false));update_option('kq19_revision',wp_generate_uuid4(),false);
 }else{
 $side=substr($act,3);$prefix='stock_'.$side;
 $qty=$p['quantity']??'';fh_need(is_string($qty)&&preg_match('/^[0-9]{1,7}(?:[.][0-9]{1,2})?$/D',$qty),'Enter a non-negative physical count.');
 $e+=['item'=>fh_txt($p['item']??'',120),'unit'=>fh_txt($p['unit']??'',20),'qty'=>(float)$qty];
 $note=$side.' · '.$e['item'].' · '.$e['qty'].' '.$e['unit'];
 }
 fh_need($wpdb->insert($wpdb->options,['option_name'=>'dm19_'.$prefix.'_'.$once,'option_value'=>maybe_serialize($e),'autoload'=>'no']),'Already recorded. Refresh to check.');
 c1904_fin_audit($act==='dm_paid'?'Washer paid':'Stock count',$note);
 fh_need(false!==$wpdb->query('COMMIT'));$ok=true;
 }finally{if(empty($ok))$wpdb->query('ROLLBACK');$wpdb->get_var("SELECT RELEASE_LOCK('c1904_finance_3')");}
 return fh_url($page,$args);
}
function dm19_page($page){
 global $wpdb;
 $tabs=dm19_tabs();if(!isset($tabs[$page]))return;
 if($page==='washerpay'){dm19_payview();return;}
 $today=c1904_today();$day=min(tx1904_day($_GET['date']??'')?:$today,$today);
 if(in_array($page,['washlog','cafesales'],true)){
 $wash=$page==='washlog';[$a,$b,$period]=fv_period();fv_range($page);
 $pg=max(1,min(100000,absint($_GET['pg']??1)));$offset=($pg-1)*50;
 $fields=$wash?'id,items,wash_name,washer_name,plate,amount,payment_method,status,created_at':'id,customer_name,items,cashier_name,delivery_fee,amount,payment_method,status,created_at';
 $t=c1904_table($wash?'washes':'cafe_orders');
 $rows=$wpdb->get_results($wpdb->prepare("SELECT $fields FROM $t WHERE created_at>=%s AND created_at<%s ORDER BY created_at DESC,id DESC LIMIT 51 OFFSET %d",$a.' 00:00:00',gmdate('Y-m-d',strtotime($b.' +1 day')).' 00:00:00',$offset));
 $unit=$wash?'carwash':'cafe';$tot=fv_totals($a,$b,[$unit=>fh_units()[$unit]]);
 echo '<section><h2>'.$tabs[$page].'</h2><p>'.esc_html($tot['count'].' paid · '.fv_money($tot['sales']).' · '.$tot['void'].' void · '.$tot['refunds'].' refunds').'</p>';
if(!$wash)echo '<div class="photoGrid">'; foreach(array_slice($rows,0,50) as $o){
 if(!$wash){
 echo '<article class="history19"><div class="pair"><small>'.esc_html(c1904_cafe_receipt_no($o).' · '.mysql2date('j M · g:i a',$o->created_at)).'</small><span class="pill19">'.esc_html($o->status==='OK'?'Paid':$o->status).'</span></div><h3>'.esc_html($o->customer_name?:'Walk-in').'</h3>';
 foreach(c1904_cafe_lines($o) as $l)ds19_line($l);
 if($t=t14_read($o))echo '<small>VAT '.t14_cash($t['vat']).' · Consumption '.t14_cash($t['cons']).'</small>';
 echo '<footer>'.esc_html(implode(' · ',array_filter([$o->cashier_name,c1904_payment_labels()[$o->payment_method]??$o->payment_method,fv_money($o->amount)]))).'</footer></article>';continue;
 }
 $desc=$wash?implode(' · ',[$o->wash_name,$o->plate,$o->washer_name?:'Unassigned']):implode(' · ',[$o->customer_name?:'Walk-in',$o->cashier_name,implode(', ',array_map(fn($l)=>$l['qty'].' × '.$l['name'],c1904_cafe_lines($o)))]);
 if($t=t14_read($o))$desc.=' · VAT '.t14_cash($t['vat']).' · Consumption '.t14_cash($t['cons']);
 if($wash&&($audit=get_option('m14_record_'.$o->id)))$desc.=' · Missed wash logged '.$audit['logged'].' by '.(get_userdata($audit['by'])->display_name??'Staff').' · '.$audit['why'];
 echo '<div class="pair"><span><small>'.esc_html('#'.$o->id.' · '.$o->created_at).'</small><br>'.esc_html($desc).'</span><b>'.esc_html(($o->status==='OK'?'':$o->status.' · ').(c1904_payment_labels()[$o->payment_method]??$o->payment_method).' · '.fv_money($o->amount)).'</b></div>';
 }
if(!$wash)echo '</div>'; foreach(['Newer'=>$pg-1,'Older'=>$pg+1] as $label=>$n)if($n>0&&($n<$pg||count($rows)>50))echo '<a class="chip" href="'.esc_url(fh_url($page,['pg'=>$n]+($period==='date'?['date'=>$a]:['period'=>$period]))).'">'.$label.'</a>';
 echo '</section>';return;
 }
 echo '<form method="get" class="row"><h2>'.$tabs[$page].'</h2>';
 dm19_hidden('tab','expenses');dm19_hidden('finance',$page);
 echo '<label>Stock date<input type="date" name="date" max="'.$today.'" value="'.$day.'"></label><button>View day</button></form>';
 if($page==='kitchen'){
 $d=k1904_data($day);
 echo '<section><div class="pair"><h2>'.count($d['queue']).' waiting · '.count($d['done']).' fulfilled</h2><a class="chip" href="'.esc_url(fh_url('kitchen',['date'=>$day])).'">Refresh</a></div>';
echo '<div class="photoGrid">';foreach($d['queue'] as $o){echo '<article class="history19"><small>'.esc_html($o['ref'].' · '.$o['at']).'</small><h3>'.esc_html($o['name']).'</h3>';foreach($o['lines'] as $l)ds19_line($l);echo '</article>';}echo '</div>';
 echo '</section>';
 $made=$sold=[];foreach($d['batches'] as $b)$made[$b['id']]=($made[$b['id']]??0)+$b['qty'];
 foreach($d['orders'] as $o)foreach($o['lines'] as $l)$sold[$l['id']]=($sold[$l['id']]??0)+$l['qty'];
 echo '<section><h2>Pastry stocktake</h2>';
 if(!$d['opening'])echo '<p>No previous closing count. Expected quantities start at zero.</p>';
 if($d['counts'])echo '<p>'.esc_html('Counted by '.$d['counts']['by'].' · '.$d['counts']['at']).'</p>';
 $edit=$today===$day&&$d['stock'];
 if($edit){fh_begin('dm_count');dm19_hidden('revision',$d['stockRev']);dm19_hidden('day',$day);}
 foreach($d['stock'] as $id=>$expected){
 $actual=$d['counts']['qty'][$id]??null;
 echo '<div class="pair"><span><b>'.esc_html($d['pastries'][$id]).'</b><br>'.esc_html('Opening '.($d['opening'][$id]??0).' · Made '.($made[$id]??0).' · Sold '.($sold[$id]??0).' · Expected '.$expected).'<br>'.esc_html($actual===null?'Not counted':'Left '.$actual.' · Variance '.($actual-$expected)).'</span>';
 if($edit)echo '<label>Left<input required name="qty['.(int)$id.']" min="0" max="99999" type="number" value="'.esc_attr($actual??'').'"></label>';
 echo '</div>';
 }
 if($edit)echo '<button>Save closing count</button></form>';
 echo '<h2>Production batches</h2>';
 foreach($d['batches'] as $b)echo '<p>'.esc_html($b['time'].' · '.$b['name'].' × '.$b['qty'].' · '.$b['by']).'</p>';
 echo '</section>';return;
 }
 $side=$page==='washstock'?'carwash':'cafe';
 if($day===$today){
 fh_begin('dm_'.$side);
 echo '<h2>Record physical stock</h2><div class="row"><label>Item<input required name="item" maxlength="120" list="dmitems"></label><label>Unit<input required name="unit" maxlength="20" placeholder="Bottles, kg, packs"></label><label>On hand<input required type="number" name="quantity" min="0" step="0.01"></label></div><button>Save count</button></form>';
 }
 $events=dm19_events('stock_'.$side);$latest=[];$log=[];
 foreach($events as $v){
 $when=substr($v['at'],0,10);if($when>$day)continue;
 $latest[mb_strtolower($v['item'].'|'.$v['unit'])]??=$v;
 if($when===$day)$log[]=$v;
 }
 echo '<section><h2>Last physical counts</h2><p>Deliveries are listed separately. Count them once they arrive.</p><datalist id="dmitems">';
 foreach($latest as $v)echo '<option value="'.esc_attr($v['item']).'"></option>';
 echo '</datalist>';
 foreach($latest as $v)echo '<div class="pair"><span>'.esc_html($v['item']).'<br><small>'.esc_html($v['at'].' · '.$v['by']).'</small></span><b>'.esc_html($v['qty'].' '.$v['unit']).'</b></div>';
 echo '<h2>Counts on '.$day.'</h2>';
 foreach($log as $v)echo '<p>'.esc_html($v['at'].' · '.$v['by'].' · '.$v['item'].' · '.$v['qty'].' '.$v['unit']).'</p>';
 echo '<h2>Stock purchases closed on '.$day.'</h2>';
 $rq=c1904_table('rq');$it=c1904_table('rq_items');
 foreach($wpdb->get_results($wpdb->prepare("SELECT i.*,r.id AS request_id FROM $it i JOIN $rq r ON r.id=i.rq_id WHERE r.status='CLOSED' AND r.side=%s AND i.to_stock=1 AND DATE(r.closed_at)=%s",$side,$day)) as $v)echo '<a class="pair" href="'.esc_url(fh_url('detail',['id'=>$v->request_id])).'">'.esc_html($v->item.' · '.$v->act_qty.' '.$v->unit).' →</a>';
 echo '</section>';
}
