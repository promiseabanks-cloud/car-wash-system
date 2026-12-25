<?php
defined('ABSPATH')||exit;
function fh_roles(){return ['c1904_procurement'=>'Procurement Officer','c1904_control'=>'Internal Control'];}
function fh_who(){
 if(get_current_blog_id()!==3||!is_user_logged_in())return '';
 if(is_super_admin())return 'executive';
 $grant=fv_job(wp_get_current_user());
 if($grant)return in_array($grant,['cafe','carwash'],true)?'manager':$grant;
 if(in_array('c1904_kitchen',wp_get_current_user()->roles,true))return 'manager';
 $map=['c1904_ceo'=>'executive','c1904_control'=>'control','c1904_procurement'=>'buyer','c1904_accountant'=>'accounts','c1904_cfo'=>'cfo','c1904_manager'=>'manager','c1904_admin'=>'admin','c1904_hr'=>'hr'];
 foreach($map as $key=>$v)if(in_array($key,wp_get_current_user()->roles,true))return $v;
 return '';
}
function fh_units(){
 $u=['cafe'=>'Café','carwash'=>'Car Wash'];
 $grant=fv_job(wp_get_current_user());
 if(isset($u[$grant]))return [$grant=>$u[$grant]];
 if(!$grant&&in_array('c1904_kitchen',wp_get_current_user()->roles,true))return ['cafe'=>'Café'];
 return in_array(fh_who(),['admin','manager'],true)?array_filter($u,fn($v,$k)=>c1904_in_unit($k),ARRAY_FILTER_USE_BOTH):$u;
}
function fx19_steps(){
 return ['REQUEST'=>['Assess need','Procurement'],'QUOTE'=>['Prepare requisition','Procurement'],'VERIFY'=>['Check funds','Accountant'],'LIMIT'=>['Authorise','CFO or executive'],'SIGN'=>['Authorise exception','Executive'],'RELEASE'=>['Record payment','Accountant'],'BUY'=>['Record purchase','Procurement'],'REWORK'=>['Resolve query','Procurement'],'RECEIVE'=>['Accept delivery','Department manager'],'CHECK'=>['Review evidence','Internal Control'],'POST'=>['Reconcile','Accountant']];
}
function fx19_board($open,$mine,$tabs,$full){
 $steps=fx19_steps();$filter=sanitize_key($_GET['stage']??'');$today=c1904_today();
 echo '<section><small>PROCUREMENT / FINANCE</small><h2>Purchase workflow</h2>';
 if(isset($tabs['new']))echo '<a class="chip" href="'.esc_url(fh_url('new')).'">+ Request a purchase</a> ';
 if(!fh_ready()){
 echo '<p class="flag">Release paused · Missing '.esc_html(implode(', ',array_keys(fh_team(),0,true))).' ';
 if(isset($tabs['access']))echo '<a href="'.esc_url(fh_url('access')).'">Assign staff →</a>';
 echo '</p>';}
 if(!$full){echo '<a class="chip" href="'.esc_url(fh_url('workflow')).'">View all stages →</a></section>';return;}
 echo '<p>Managers request purchases. Finance records payments made outside the app. Only reconciled costs enter Expenses.</p><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,164px),1fr));gap:10px">';
 foreach(['all'=>['Open requests','All stages']]+$steps as $key=>[$title,$owner]){
 $count=count(array_filter($open,fn($a)=>$key==='all'||$a->status===$key));
 echo '<a class="tile" style="'.(($filter?:'all')===strtolower($key)?'outline:2px solid #247458':'').'" href="'.esc_url(fh_url('workflow',['stage'=>$key])).'"><small>'.$owner.'</small><br>'.$title.'<b>'.$count.'</b></a>';
 }
 echo '</div><h2>Work queue</h2><a class="chip" href="'.esc_url(fh_url('mine')).'">My tasks · '.count($mine).'</a> <a class="chip" href="'.esc_url(fh_url('list')).'">Full register including closed →</a>';
 $shown=0;
 foreach(array_reverse($open,true) as $k=>$a){
 if(isset($steps[strtoupper($filter)])&&strtolower($a->status)!==$filter)continue;
 $shown++;[$action,$owner]=$steps[$a->status]??['Review','Finance'];
 echo '<a class="pair" href="'.esc_url(fh_url('detail',['id'=>$a->id])).'"><span><small>'.esc_html(c1904_rq_ref($a->id).' · '.$a->dept.' · '.($a->needed_by<$today?'Overdue ':'Due ').$a->needed_by).'</small><br><b>'.esc_html($a->title).'</b></span><span>'.esc_html((isset($mine[$k])?'Your turn':$owner).' · '.$action).' →<br>'.esc_html(c1904_naira($a->est_total)).'</span></a>';
 }
 if(!$shown)echo '<p>No pending requests at this stage.</p>';
 echo '</section>';
}
function fx19_checks($s,$items){
 $checks=['REQUEST'=>['need'=>'I checked stock, quantities and the need for this purchase.'],'VERIFY'=>['funds'=>'I checked available funds, budget and related requests.'],'CHECK'=>['docs'=>'I matched the approved items, payment and receipts.','variance'=>'I checked delivery, discrepancies and any returned funds.'],'POST'=>['balance'=>'I verified the payment and any refund against cash or bank records.']][$s]??[];
 if($s==='RECEIVE')foreach($items as $i)$checks['item'.$i->id]=$i->item.' · '.(float)$i->act_qty.' '.$i->unit.' accepted against '.(float)$i->qty.' requested';
 return $checks;
}
function fx19_summary($r,$m){
 $s=$r->status;$step=fx19_steps()[$s]??null;
 if($step)echo '<p class="flag">'.esc_html($step[1].' → '.$step[0]).'</p>';
 if($s==='REWORK')echo '<p>Correction required · '.esc_html($m['query']??'See activity').'</p>';
 if($r->released>0){
 $balance=$r->released-$r->actual_total-($m['returned']??0);
 echo '<div class="pair"><strong>'.($s==='CLOSED'?'Posted to Expenses':'Pending reconciliation').'</strong><span>'.esc_html(c1904_naira($r->actual_total).' · Unaccounted '.c1904_naira($balance)).'</span></div>';
 }
}
function fh_states(){return ['REQUEST'=>'Procurement review','QUOTE'=>'Prepare requisition','VERIFY'=>'Accounts verification','SIGN'=>'Executive approval','LIMIT'=>'CFO approval','RELEASE'=>'Awaiting release','BUY'=>'Advance outstanding','RECEIVE'=>'Confirm delivery','CHECK'=>'Internal control','REWORK'=>'Correct evidence','POST'=>'Reconcile and post','CLOSED'=>'Closed','REJECTED'=>'Rejected'];}
function fh_can($r,$m,$role,$uid){
 if(!isset(fh_units()[$r->side]))return false;
 $owner=(int)$r->created_by===$uid;
 $buyer=($m['buyer']??0)===$uid;
 if($r->status==='RECEIVE')return $role==='manager'&&!$buyer&&!in_array($uid,[$m['verify']??0,$m['sign']??0,$m['release']??0],true);
 if($owner)return false;
 if($r->status==='REQUEST')return $role==='buyer';
 if(in_array($r->status,['QUOTE','BUY','REWORK'],true))return $role==='buyer'&&$buyer;
 if($buyer)return false;
 if($r->status==='CHECK')return $role==='control'&&!in_array($uid,[$m['verify']??0,$m['release']??0,$m['receive']??0,$m['sign']??0],true);
 if($r->status==='SIGN')return $role==='executive'&&$uid!==($m['verify']??0);
 if($r->status==='LIMIT')return in_array($role,['executive','cfo'],true)&&$uid!==($m['verify']??0);
 return $role==='accounts'&&in_array($r->status,['VERIFY','RELEASE','POST'],true)&&!in_array($uid,[$m['sign']??0,$m['check']??0,$m['receive']??0],true);
}
function fh_need($ok,$why='Could not save. Refresh and try again.'){if(!$ok)throw new RuntimeException($why);}
function fh_num($v,$zero=false){
 fh_need(is_scalar($v)&&preg_match('/^[0-9]{1,10}$/D',(string)$v)&&($zero||(int)$v>0),'Enter a valid whole amount in naira.');return (int)$v;
}
function fh_opt($v,$max=400){return mb_substr(is_string($v)?trim(sanitize_text_field($v)):'',0,$max);}
function fh_txt($v,$max=150){$s=is_string($v)?trim(sanitize_text_field($v)):'';fh_need($s!==''&&mb_strlen($s)<=$max,'Check the required fields and lengths.');return $s;}
function fh_plan($side,$month){
 global $wpdb;$t=c1904_table('rq');$e=c1904_table('expenses');
 $limit=(int)get_option('fh_budget_'.$side.$month,0);
 $used=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $e WHERE unit=%s AND status='OK' AND spent_on LIKE %s",$side,$month.'-%'));
 $held=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(est_total),0) FROM $t WHERE side=%s AND status IN ('SIGN','LIMIT','RELEASE','BUY','RECEIVE','CHECK','POST','REWORK')",$side));
 return [$limit,$used,$held,$limit-$used-$held];
}
function fh_meta($r){return json_decode($r->note,true)?:[];}
function fh_more_uploads($key){
 $f=$_FILES[$key]??null;$out=[];
 if(!$f||!is_array($f['name']??null))return $out;
 foreach(array_slice(array_keys($f['name']),0,8) as $i){if(UPLOAD_ERR_NO_FILE===(int)$f['error'][$i])continue;$out[]=['name'=>$f['name'][$i],'type'=>$f['type'][$i],'tmp_name'=>$f['tmp_name'][$i],'error'=>$f['error'][$i],'size'=>$f['size'][$i]];}
 return $out;
}
function fh_has($key){return !empty($_FILES[$key]['name'])&&(int)($_FILES[$key]['error']??4)!==4;} function fh_upload($key){
 $f=c1904_store_expense_proof($_FILES[$key]??null,'Requisition');
 if(is_wp_error($f))throw new RuntimeException($f->get_error_message());
 return ['file'=>$f['file'],'kind'=>$f['kind']];
}
function fh_save($p,$role,$uid){
 global $wpdb;
 $t=c1904_table('rq');$it=c1904_table('rq_items');$now=current_time('mysql');$id=absint($p['id']??0);
 $log=fh_opt($p['reason']??'',400);$verb=$p['go']??'';
 $who=wp_get_current_user()->display_name;
 if(!$id){
 fh_need($verb==='new'&&in_array($role,['manager','admin'],true)&&isset(fh_units()[$p['side']??'']),'Department access required.');
 $side=$p['side'];$date=$p['due']??'';fh_need(is_string($date)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)&&gmdate('Y-m-d',strtotime($date))===$date,'Check the required date.');
 fh_need($date&&$date>=c1904_today(),'Choose today or a later date.');
 $title=fh_txt($p['title']);$m=['purpose'=>$log,'risk'=>!empty($p['risk'])];
 fh_need($wpdb->insert($t,['title'=>$title,'requested_by'=>$who,'dept'=>fh_units()[$side],'side'=>$side,'needed_by'=>$date,'note'=>wp_json_encode($m),'status'=>'REQUEST','created_by'=>$uid,'created_at'=>$now,'updated_at'=>$now]));
 $id=(int)$wpdb->insert_id;$n=0;
 foreach((array)($p['item']??[]) as $k=>$name){
 if(trim((string)$name)==='')continue;
 $cat=$p['category'][$k]??'';$qty=filter_var($p['qty'][$k]??0,FILTER_VALIDATE_FLOAT);
 fh_need(++$n<=25&&in_array($cat,c1904_expense_categories(),true)&&$qty>=.01&&$qty<=999999&&round($qty,2)==$qty,'Check item quantities and categories.');
 fh_need($wpdb->insert($it,['rq_id'=>$id,'category'=>$cat,'item'=>fh_txt($name),'qty'=>$qty,'unit'=>fh_txt($p['unit'][$k]??'',20),'est_price'=>0]));
 }
 fh_need($n,'Add at least one item.');$next='REQUEST';
 }else{
 $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d FOR UPDATE",$id));
 fh_need($r&&$r->status===($p['state']??'')&&fh_can($r,fh_meta($r),$role,$uid),'Access denied or already processed.');
 $m=fh_meta($r);$u=[];$items=c1904_rq_get($id)->items;fh_need(($p['revision']??'')===($m['revision']??'initial'),'This request has changed. Refresh before continuing.');$m['revision']=wp_generate_uuid4();
 if($verb==='reject'){
 fh_need(in_array($r->status,['REQUEST','QUOTE','VERIFY','SIGN','LIMIT','RELEASE'],true));$next='REJECTED';$u['closed_at']=$now;
 }elseif($verb==='query'){
 fh_need(in_array($r->status,['RECEIVE','CHECK','POST'],true));$next='REWORK';$m['query']=$log?:'See activity';unset($m['receive'],$m['check']);
 }else{
 fh_need($verb==='advance');foreach(fx19_checks($r->status,$items) as $key=>$label)fh_need(($p['confirm'][$key]??'')==='1','Complete each verification before continuing.');
 switch($r->status){
 case 'REQUEST':$m['buyer']=$uid;$next='QUOTE';break;
 case 'QUOTE':if(fh_has('proof'))$m['quote']=fh_upload('proof');
 $m['supplier']=fh_txt($p['supplier']??'');$m['buyer']=$uid;$total=0;
 foreach($items as $i){
 $v=fh_num($p['cost'][$i->id]??'');$total+=round((float)$i->qty*$v,2);
 fh_need(false!==$wpdb->update($it,['est_price'=>$v],['id'=>$i->id]));
 }
 fh_need($total>0&&$total<=9999999999&&floor($total)==$total,'Quote a whole-naira total.');
 $u['est_total']=$total;$log.=' · '.$m['supplier'].' · '.c1904_naira($total);$next='VERIFY';break;
 case 'VERIFY':
 $m['verify']=$uid;$m['risk']=!empty($m['risk'])||!empty($p['risk']);
 $month=substr($now,0,7);$limit=(int)get_option('fh_limit',0);$room=fh_plan($r->side,$month)[3];
 $recent=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE id<>%d AND side=%s AND created_at>=DATE_SUB(%s, INTERVAL 24 HOUR) AND status<>'REJECTED' AND (created_by=%d OR title=%s)",$id,$r->side,$now,$r->created_by,$r->title));
 $m['repeat']=(bool)$recent;$m['outside']=$room<$r->est_total;$m['reviewMonth']=$month;$m['reviewRoom']=$room;
 $next=($m['repeat']||$m['outside']||$m['risk']||$limit<$r->est_total)?'SIGN':'LIMIT';break;
 case 'LIMIT':case 'SIGN':$m['authority']=$r->status;$m['sign']=$uid;$next='RELEASE';break;
 case 'RELEASE':
 fh_need(fh_ready(),'Assign all required staff before release.');
 foreach($wpdb->get_col("SELECT note FROM $t WHERE status IN ('BUY','RECEIVE','CHECK','POST','REWORK')") as $note)fh_need((json_decode($note,true)['buyer']??0)!==$m['buyer'],'Clear this buyer’s outstanding advance first.');
 $ref=fh_txt($p['reference']??'',80);fh_need(!$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE disb_ref=%s",$ref)),'This release reference has already been used.');
 $m['payment']=fh_upload('proof');$m['release']=$uid;$u+=['released'=>$r->est_total,'disb_ref'=>$ref,'disb_method'=>in_array($p['method']??'',['Cash','Transfer'],true)?$p['method']:'Transfer'];$next='BUY';break;
 case 'BUY':case 'REWORK':
 $sum=0;$actual=[];
 foreach($items as $i){
 $v=fh_num($p['cost'][$i->id]??'',true);$q=filter_var($p['actual'][$i->id]??'',FILTER_VALIDATE_FLOAT);
 fh_need($q!==false&&$q>=0&&$q<=(float)$i->qty&&round($q,2)==$q&&(($q>0)===($v>0)),'Check quantities and costs against the approved items.');
 $sum+=$v;$actual[]=$i->item.' × '.$q.' · '.c1904_naira($v);
 fh_need(false!==$wpdb->update($it,['act_qty'=>$q,'act_amount'=>$v],['id'=>$i->id]));
 }
 $back=fh_num($p['returned']??'',true);
 fh_need($sum+$back==(float)$r->released,'Purchases plus funds returned must match the advance exactly.');
 $m['returned']=$back;$m['returnRef']=$back?fh_txt($p['return_ref']??'',80):'';
 if(isset($m['returnProof']))$m['priorReturns'][]=$m['returnProof']; if($back)$m['returnProof']=fh_upload('return_proof');else unset($m['returnProof']);
 if(fh_has('proof')){$f=fh_upload('proof'); fh_need($wpdb->insert(c1904_table('rq_files'),['rq_id'=>$id,'proof_file'=>$f['file'],'proof_kind'=>$f['kind'],'created_by'=>$uid,'created_at'=>$now]));}
 foreach(fh_more_uploads('proof_more') as $up){$_FILES['_fh_more']=$up;$g=fh_upload('_fh_more');fh_need($wpdb->insert(c1904_table('rq_files'),['rq_id'=>$id,'proof_file'=>$g['file'],'proof_kind'=>$g['kind'],'created_by'=>$uid,'created_at'=>$now]));}
 if(fh_has('meter_proof'))$m['meter']=fh_upload('meter_proof');
 $u['actual_total']=$sum;$log.=' · '.implode(' / ',$actual).' · Returned '.c1904_naira($back).' '.$m['returnRef'];$next='RECEIVE';break;
 case 'RECEIVE':
 foreach($items as $i){
 $stock=$i->act_qty>0&&!empty($p['stock'][$i->id]);
 if($stock){
 $unit=$wpdb->get_var($wpdb->prepare("SELECT unit FROM ".c1904_table('inv_items')." WHERE name=%s LIMIT 1",$i->item));
 fh_need($unit===null||!strcasecmp($unit,$i->unit),'Stock units differ. Leave this item unchecked and reconcile its units separately.');
 $log.=' · Stock '.$i->item.' × '.$i->act_qty;}
 fh_need(false!==$wpdb->update($it,['to_stock'=>(int)$stock],['id'=>$i->id]));
 }
 $m['receive']=$uid;$next='CHECK';break;
 case 'CHECK':$m['check']=$uid;$next='POST';break;
 case 'POST':
 fh_need(isset($m['check'],$m['receive'],$m['payment'],$m['returned'])&&$r->actual_total+$m['returned']==$r->released,'Unreconciled advance.');
 $rq=c1904_rq_get($id);fh_need($rq->files);$rq->files=array_reverse($rq->files);
 foreach($rq->items as $line)if($line->to_stock&&$line->act_qty>0){
 $sid=c1904_inv_find_or_add($line->item,$line->unit);
 fh_need($sid&&!$wpdb->last_error&& !strcasecmp((string)$wpdb->get_var($wpdb->prepare("SELECT unit FROM ".c1904_table('inv_items')." WHERE id=%d",$sid)),$line->unit),'Check stock units before posting.');
 $latest=c1904_inv_latest('proc');
 c1904_inv_record($sid,'proc',($latest[$sid]->qty??0)+$line->act_qty,'Received on '.c1904_rq_ref($id));fh_need(!$wpdb->last_error);
 }
 [$count,$cost]=c1904_rq_post_expenses($rq);
 fh_need($count===count(array_filter($rq->items,fn($i)=>$i->act_amount>0))&&$cost==$r->actual_total,'Posting failed. No expenses saved.');
 $next='CLOSED';$u['closed_at']=$now;$log.=' · Posted '.c1904_naira($cost);break;
 default:fh_need(false);
 }}
 $log=fh_states()[$r->status].' → '.$log;
 $u+=['status'=>$next,'updated_at'=>$now,'note'=>wp_json_encode($m)];
 fh_need(1===$wpdb->update($t,$u,['id'=>$id,'status'=>$r->status]));
 }
 fh_need($wpdb->insert(c1904_table('rq_log'),['rq_id'=>$id,'user_id'=>$uid,'user_name'=>$who,'role_label'=>$role,'action'=>fh_states()[$next],'kind'=>'rq','note'=>$log,'created_at'=>$now]));
 c1904_fin_audit('Requisition',c1904_rq_ref($id).' · '.fh_states()[$next]);fh_need($wpdb->insert_id);
 return $id;
}
function fh_url($page='home',$args=[]){return add_query_arg(['tab'=>'expenses','finance'=>$page]+$args,home_url('/'));}
function fh_begin($act,$r=null){
 echo '<form method="post" enctype="multipart/form-data" class="fields">';
 wp_nonce_field('fh19_'.$act.'_'.($r->id??0).'_'.($r->status??''),'fh_nonce',false);
 echo '<input type="hidden" name="fh_action" value="'.esc_attr($act).'"><input type="hidden" name="id" value="'.(int)($r->id??0).'"><input type="hidden" name="state" value="'.esc_attr($r->status??'').'"><input type="hidden" name="once" value="'.esc_attr(wp_generate_uuid4()).'">';if($r)echo '<input type="hidden" name="revision" value="'.esc_attr(fh_meta($r)['revision']??'initial').'">';
}
function fh_team(){return fv_team();}
function fh_process($p){
 global $wpdb;
 $role=fh_who();$uid=get_current_user_id();$act=$p['fh_action'];$id=absint($p['id']??0);
 fh_need($role&&wp_verify_nonce($p['fh_nonce']??'','fh19_'.$act.'_'.$id.'_'.($p['state']??'')),'Reload Finance before continuing.');
 if(str_starts_with($act,'dm_'))return dm19_save($p);
 if($act==='access')return fv_assign($p);
 if($act==='invite'){
 $slug=$p['job']??'';fh_need($role==='executive'&&isset(fh_roles()[$slug]),'Executive access required.');
 $name=fh_txt($p['name']??'',100);$email=sanitize_email($p['email']??'');
 fh_need(is_email($email)&&!email_exists($email),'Use a valid new email. Existing accounts are unchanged.');
 $new=wp_insert_user(['user_login'=>'finance_'.wp_generate_password(14,false),'user_email'=>$email,'display_name'=>$name,'role'=>$slug,'user_pass'=>wp_generate_password(32)]);
 fh_need(!is_wp_error($new),'Account creation failed.');update_user_meta($new,'c1904_unit','both');
 c1904_fin_audit('Finance invitation',fh_roles()[$slug].' · '.$name);
 wp_new_user_notification($new,null,'user');return fh_url('settings');
 }
 if($act==='settings'){
 fh_need($role==='executive','Executive access required.');
 $month=current_time('Y-m');$a=fh_num($p['cafe'],true);$b=fh_num($p['carwash'],true);$l=fh_num($p['limit'],true);
 update_option('fh_budget_cafe'.$month,$a,false);update_option('fh_budget_carwash'.$month,$b,false);update_option('fh_limit',$l,false);
 c1904_fin_audit('Finance plan',$month.' Café '.$a.' Car Wash '.$b.' CFO limit '.$l);return fh_url('settings');
 }
 fh_need($act==='step'&&wp_is_uuid($p['once']??''));
 fh_need((int)$wpdb->get_var("SELECT GET_LOCK('c1904_finance_3',5)")===1,'Another request is saving. Retry shortly.');
 try{
 fh_need(false!==$wpdb->query('START TRANSACTION'));
 if(!$id)fh_need($wpdb->insert($wpdb->options,['option_name'=>'fh_once_'.$p['once'],'option_value'=>$uid,'autoload'=>'no']),'Request already submitted.');
 $saved=fh_save($p,$role,$uid);
 fh_need(false!==$wpdb->query('COMMIT'));$ok=true;
 }finally{if(empty($ok))$wpdb->query('ROLLBACK');$wpdb->get_var("SELECT RELEASE_LOCK('c1904_finance_3')");}
 return fh_url('detail',['id'=>$saved]);
}
function fh_read($r){
 $role=fh_who();
 return $r&&isset(fh_units()[$r->side])&&($role==='admin'?(int)$r->created_by===get_current_user_id():in_array($role,['manager','buyer','accounts','executive','cfo','control'],true));
}
function fh_proof($r,$key){
 $m=fh_meta($r);$file='';
 if(in_array($key,['quote','payment','returnProof','meter'],true))$file=$m[$key]['file']??'';
 elseif(is_string($key)&&preg_match('/^past([0-9]+)$/D',$key,$match))$file=$m['priorReturns'][(int)$match[1]]['file']??'';
 else foreach($r->files as $f)if((int)$f->id===absint($key))$file=$f->proof_file;
 $up=wp_upload_dir(null,false);$root=realpath($up['basedir'].'/1904-expenses');$path=realpath($up['basedir'].'/'.ltrim($file,'/'));
 if(!$root||!$path||!is_file($path)||!str_starts_with($path,$root.DIRECTORY_SEPARATOR))wp_die('Evidence unavailable.');
 c1904_stream_file($path);exit;
}
function fh_new(){
 fh_begin('step'); ?>
 <h2>Request a purchase</h2><div class="row"><label>Department<select name="side"><?php foreach(fh_units() as $k=>$v)echo '<option value="'.esc_attr($k).'">'.esc_html($v).'</option>';?></select></label><label>Needed by<input type="date" min="<?=c1904_today()?>" name="due" required></label></div>
 <label>Request title<input name="title" maxlength="150" required></label>
 <div id="lines"><div class="row line"><label>Item<input name="item[]" required maxlength="150"></label><label>Category<select name="category[]"><?php foreach(c1904_expense_categories() as $v)echo '<option>'.esc_html($v).'</option>';?></select></label><label>Quantity<input type="number" min=".01" step=".01" name="qty[]" required></label><label>Unit<input name="unit[]" maxlength="20" placeholder="kg, litres, boxes" required></label><button type="button" class="minor" onclick="if(this.parentNode.parentNode.children.length>1)this.parentNode.remove()">Remove</button></div></div>
 <button type="button" class="minor" onclick="const box=document.getElementById('lines'),copy=box.firstElementChild.cloneNode(true);copy.querySelectorAll('input').forEach(i=>i.value='');if(box.children.length<25)box.append(copy)">+ Add item</button>
 <label>Why it’s needed and stock on hand <small>optional</small><textarea name="reason" maxlength="400"></textarea></label>
 <label><input type="checkbox" name="risk"> Emergency, capital purchase or related supplier</label>
 <button name="go" value="new">Send to Procurement</button></form>
 <?php
}
function fh_detail($r){
 $m=fh_meta($r);$s=$r->status;
 echo '<section><small>'.esc_html(c1904_rq_ref($r->id).' · '.$r->dept.' · '.fh_states()[$s]).'</small><h2>'.esc_html($r->title).'</h2><p>'.esc_html($r->requested_by.' · Needed '.$r->needed_by.' · '.$m['purpose']).'</p>';fx19_summary($r,$m);
 if(!empty($m['supplier']))echo '<p>Supplier · '.esc_html($m['supplier']).'</p>';
 foreach(['repeat'=>'Similar request in 24 hours','outside'=>'Outside budget','risk'=>'Special approval required'] as $k=>$v)if(!empty($m[$k]))echo '<strong class="flag">'.$v.'</strong> ';
 foreach($r->items as $i)echo '<div class="pair"><span>'.esc_html($i->item.($i->to_stock?' · Stock':'').' · '.$i->category.' · '.(float)$i->qty.' '.$i->unit).'</span><b>'.esc_html('Quote '.c1904_naira($i->est_price*$i->qty).' · Bought '.(float)$i->act_qty.' for '.c1904_naira($i->act_amount)).'</b></div>';
 foreach(['Requested'=>$r->est_total,'Released'=>$r->released,'Purchased'=>$r->actual_total,'Returned'=>$m['returned']??0,'Unaccounted'=>$r->released-$r->actual_total-($m['returned']??0)] as $key=>$amount)echo '<div class="pair">'.$key.'<b>'.esc_html(c1904_naira($amount)).'</b></div>';
 echo '<p>'.esc_html(trim($r->disb_method.' '.$r->disb_ref.' '.($m['returnRef']??''))).'</p>';
 $files=[];if(isset($m['payment']))$files['payment']='Release proof';if(isset($m['returnProof']))$files['returnProof']='Return proof';if(isset($m['quote']))$files['quote']='Supplier quote';if(isset($m['meter']))$files['meter']='Pump meter photo';foreach($m['priorReturns']??[] as $k=>$unused)$files['past'.$k]='Previous return proof '.($k+1);
 foreach($r->files as $i=>$f)$files[$f->id]='Receipt '.($i+1);
 foreach($files as $key=>$label)echo '<a class="chip" target="_blank" rel="noopener" href="'.esc_url(fh_url('detail',['id'=>$r->id,'proof'=>$key])).'">'.$label.'</a>';
 echo '</section>';
 if(fh_can($r,$m,fh_who(),get_current_user_id())){
 if($s==='RELEASE'){
 global $wpdb;$blocked=!fh_ready()?'Staff coverage incomplete. Do not pay yet.':'';
 foreach($wpdb->get_col("SELECT note FROM ".c1904_table('rq')." WHERE status IN ('BUY','RECEIVE','CHECK','POST','REWORK')") as $note)if((json_decode($note,true)['buyer']??0)===$m['buyer'])$blocked='Do not pay yet. This buyer has an outstanding advance.';
 if($blocked)echo '<p class="flag">'.esc_html($blocked).'</p>';
 }
 fh_begin('step',$r);echo '<h2>'.esc_html(fh_states()[$s]).'</h2>';
 if($s==='QUOTE')echo '<label>Supplier<input name="supplier" required></label>';
 if(in_array($s,['QUOTE','BUY','REWORK'],true))foreach($r->items as $i){
 echo '<div class="row"><label>'.esc_html($i->item).' · '.($s==='QUOTE'?'unit price':'actual line total').' (₦)<input name="cost['.(int)$i->id.']" required type="number" min="'.($s==='QUOTE'?1:0).'"></label>';
 if($s!=='QUOTE')echo '<label>Quantity received<input name="actual['.(int)$i->id.']" type="number" required step=".01" min="0" max="'.(float)$i->qty.'"></label>';echo '</div>';
 }
 if($s==='VERIFY'){[$limit,$used,$held,$room]=fh_plan($r->side,current_time('Y-m'));echo '<p>Available after commitments · '.esc_html(c1904_naira($room)).'</p><label><input type="checkbox" name="risk"> Require executive review</label>';}
 if($s==='RELEASE')echo '<p>Record only after payment. This app does not send funds.</p><label>Method<select name="method"><option>Transfer</option><option>Cash</option></select></label><label>Payment or voucher reference<input required name="reference" maxlength="80"></label>';
 if(in_array($s,['BUY','REWORK'],true))echo '<label>More receipts <small>optional, up to 8</small><input type="file" name="proof_more[]" accept="image/*,video/*" multiple></label><label>Pump meter photo, for fuel <small>optional</small><input type="file" name="meter_proof" accept="image/*"></label>';
 if(in_array($s,['BUY','REWORK'],true))echo '<label>Unused funds returned (₦)<input name="returned" type="number" min="0" required value="0"></label><label>Return reference if applicable<input name="return_ref"></label><label>Return evidence if applicable<input type="file" name="return_proof" accept="image/*,video/*"></label>';
 if(in_array($s,['QUOTE','RELEASE','BUY','REWORK'],true))echo '<label>'.($s==='RELEASE'?'Payment proof':($s==='QUOTE'?'Supplier quote or price evidence':'Purchase receipt or combined evidence')).' · photo or video'.($s==='RELEASE'?'':' (optional)').'<input name="proof" type="file" accept="image/*,video/*"'.($s==='RELEASE'?' required':'').'></label>';
 foreach(fx19_checks($s,$r->items) as $key=>$label)echo '<label><input type="checkbox" required name="confirm['.esc_attr($key).']" value="1"> '.esc_html($label).'</label>';
 if($s==='RECEIVE')foreach($r->items as $line)if($line->act_qty>0)echo '<label><input type="checkbox" name="stock['.(int)$line->id.']" value="1"> Add '.esc_html($line->item.' × '.$line->act_qty.' '.$line->unit).' to procurement stock at closing</label>';
 $buttons=['REQUEST'=>'Take ownership and prepare quote','QUOTE'=>'Submit quote','VERIFY'=>'Verify and route','SIGN'=>'Approve','LIMIT'=>'Approve','RELEASE'=>'Record release','BUY'=>'Submit purchases','REWORK'=>'Resubmit evidence','RECEIVE'=>'Confirm quantity and quality','CHECK'=>'Verify evidence','POST'=>'Reconcile and post to Expenses'];
 echo '<label>Remark <small>optional</small><textarea name="reason" maxlength="400"></textarea></label><div class="row"><button name="go" value="advance" '.(!empty($blocked)?'disabled':'').'>'.(!empty($blocked)?'Payment blocked':$buttons[$s]).'</button>';
 if(in_array($s,['REQUEST','QUOTE','VERIFY','SIGN','LIMIT','RELEASE'],true))echo '<button class="minor" name="go" value="reject" formnovalidate>Reject</button>';
 if(in_array($s,['RECEIVE','CHECK','POST'],true))echo '<button class="minor" name="go" value="query" formnovalidate>Return for correction</button>';
 echo '</div></form>';
 }
 echo '<section><h2>Activity</h2>';foreach($r->log as $event)echo '<p><b>'.esc_html($event->action.' · '.$event->user_name).'</b><br>'.esc_html($event->created_at.' · '.$event->note).'</p>';echo '</section>';
}
function fh_ready(){static $ready;if($ready===null){$ready=!in_array(0,fh_team(),true);if($ready&&!get_option('fh_routed'))add_option('fh_routed',1,'',false);}return $ready;}
function fh_routed(){return get_option('fh_routed')||fh_ready();}
function fh_settings(){
 echo '<section><h2>Staff coverage</h2>';
 foreach(fh_team() as $label=>$n)echo '<div class="pair">'.$label.'<b>'.($n?:'Needed').'</b></div>';
 echo '<p>Assign department managers in Staff. Invite separate officers here. New accounts receive a password setup email.</p><a class="chip" href="/?tab=team">Staff</a></section>';
 fh_begin('invite');echo '<h2>Invite finance staff</h2><div class="row"><label>Full name<input name="name" required></label><label>Email<input name="email" type="email" required></label></div><select name="job">';
 foreach(fh_roles() as $k=>$v)echo '<option value="'.$k.'">'.$v.'</option>';echo '</select><button>Invite officer</button></form>';
 $mo=current_time('Y-m');fh_begin('settings');
 echo '<h2>Monthly budgets · '.$mo.'</h2><div class="row">';
 foreach(['cafe'=>'Café','carwash'=>'Car Wash','limit'=>'CFO approval ceiling'] as $k=>$v)echo '<label>'.$v.' (₦)<input name="'.$k.'" type="number" min="0" required value="'.(int)get_option($k==='limit'?'fh_limit':'fh_budget_'.$k.$mo,0).'"></label>';
 echo '</div><p>Zero sends all requests to executive review. The ceiling carries forward. Budgets apply to this month only. Exceptions and repeat requests go to the CEO.</p><button>Save plan</button></form>';
}
function fx19_demo(){
 if(!fh_who())return;
 ?>
 <section id="practice19">
 <div class="pair"><b class="flag">DEMO ONLY · Café / DEMO-001</b><button class="minor" type="button" id="again19">Start over</button></div>
 <p>Play every role in a sample flour purchase. Payments, documents and stock are simulated. Refreshing clears the demo.</p>
 <div style="height:6px;background:#eee9de;border-radius:8px;overflow:hidden"><div id="bar19" style="height:100%;background:#bd8530"></div></div>
 <div class="row" style="align-items:flex-start;margin-top:22px">
 <div style="flex:2 1 320px" id="card19"></div>
 <aside style="flex:1 1 230px;background:#f6f6f1;border-radius:16px;padding:18px"><small>SAMPLE TRANSACTION</small><div id="money19"></div></aside></div>
 <p id="err19" role="alert" style="color:#a33319"></p>
 <div id="actions19" class="row"></div>
 <details style="margin-top:24px"><summary>Demo activity</summary><ol id="log19"></ol></details>
 </section>
 <script>
 (()=>{
 const el=id=>document.getElementById(id+'19'),naira=n=>'₦'+n.toLocaleString('en-NG');
 const stages=[
 ['Café manager','Request baking supplies','The café has one bag of flour left. Request five more bags for this week’s pastries.','Submit request'],
 ['Procurement Officer','Assess the request','Review the stock count and confirm that the café needs five bags.','Take ownership'],
 ['Procurement Officer','Prepare the requisition','Sample supplier · Lagos Mills. Quote Q-101 covers five bags at ₦30,000 each.','Submit ₦150,000 quote'],
 ['Accountant','Verify available funds','The café has ₦200,000 available. This purchase leaves ₦50,000 uncommitted. The sample CFO limit is ₦100,000, so executive approval is required.','Route to executive'],
 ['CEO','Review the requisition','The quote exceeds the CFO limit. Approving authorises the purchase. The accountant still needs to record payment.','Approve ₦150,000'],
 ['Accountant','Record an advance','Sample transfer TR-001 shows ₦150,000 paid to Procurement. No bank transfer will be made.','Record sample payment'],
 ['Procurement Officer','Account for the advance','Receipt R-101 shows five bags at ₦27,500 each. Return the difference and attach sample voucher V-101.','Submit receipt and return'],
 ['Café manager','Confirm delivery','Check the five bags against the receipt. Accepting marks them for stock when Finance closes the transaction.','Accept five bags'],
 ['Internal Control','Check the evidence','Compare Q-101, TR-001, receipt R-101 and return voucher V-101. Try sending a query to see how corrections work.','Clear for posting'],
 ['Accountant','Reconcile and post','Match the advance to the purchase and returned funds. Only the actual purchase becomes an expense.','Post sample expense'],
 ['Complete','Transaction closed','The advance is cleared. The café now has six bags and ₦62,500 of its sample budget left. Review the activity below.','Run again']
 ];
 let i,history,query;
 function reset(){i=0;history=[];query=false;draw()}
 function draw(){
 const [role,title,body,cta]=stages[i],closed=i===10,rejected=i===11;
 el('bar').style.width=(closed||rejected?100:(i+1)*9)+'%';
 el('card').innerHTML='<small>'+(rejected?'STOPPED':'STEP '+(i+1)+' / 11')+' · '+role+'</small><h2 tabindex="-1" style="margin-top:8px">'+title+'</h2><p>'+body+'</p>'+
 (i===6? (query?'<p class="flag">Query received · Recheck the return voucher and resubmit.</p>':'')+'<label>Returned funds (₦)<input id="back19" type="number" min="0" step="1" value="12500"></label>':'');
 el('money').innerHTML=[['Requested','5 bags'],['Quoted',i>=3?naira(150000):'—'],['Open advance',naira(i>=6&&i<10?150000:0)],['Receipt',i>=7&&!rejected?naira(137500):'—'],['Returned',i>=7&&!rejected?naira(12500):'—'],['Posted expense',naira(closed?137500:0)],['Stock',closed?'6 bags':'1 bag']].map(([a,b])=>'<div class="pair">'+a+'<b>'+b+'</b></div>').join('');
 el('err').textContent='';
 el('actions').innerHTML='<button type="button" id="next19">'+cta+'</button>'+([4,7,8,9].includes(i)?'<button type="button" id="other19" class="minor">'+(i===4?'Reject request':'Send back for correction')+'</button>':'');
 el('log').innerHTML=history.map(x=>'<li>'+x+'</li>').join('');
 el('next').onclick=()=>{
 if(i>=10)return reset();
 if(i===6&&el('back').valueAsNumber!==12500){el('err').textContent='The receipt and return must total ₦150,000. Check the difference.';return}
 history.push(role+' · '+cta);i++;draw();el('card').querySelector('h2').focus()};
 if(el('other'))el('other').onclick=()=>{
 history.push(role+' · '+(i===4?'Rejected':'Requested correction'));query=true;i=i===4?11:6;draw();el('card').querySelector('h2').focus()};
 }
 stages.push(['Rejected','Request declined','The request stops here. No advance was released and no expense was posted.','Try again']);
 el('again').onclick=reset;reset();
 })();
 </script>
 <?php
}
function fh_page($page,$err=''){
 global $wpdb;
 $role=fh_who();$uid=get_current_user_id();$focus=(bool)array_intersect(wp_get_current_user()->roles,array_keys(fh_roles()));
 $rows=array_values(array_filter($wpdb->get_results("SELECT * FROM ".c1904_table('rq')." WHERE status NOT IN ('CLOSED','REJECTED') ORDER BY id DESC"),'fh_read'));
 if($page==='list'){
 $pg=max(1,min(100000,absint($_GET['pg']??1)));
 $restrict=$role==='admin'?' AND created_by='.(int)$uid:'';
 $units=implode("','",array_keys(fh_units()));
 $rows=array_values(array_filter($wpdb->get_results("SELECT * FROM ".c1904_table('rq')." WHERE side IN ('$units') $restrict ORDER BY id DESC LIMIT 50 OFFSET ".(($pg-1)*50)),'fh_read'));
 }
 $mine=array_filter($rows,fn($r)=>fh_can($r,fh_meta($r),$role,$uid));
 $open=array_filter($rows,fn($r)=>!in_array($r->status,['CLOSED','REJECTED'],true));
 $funded=array_filter($open,fn($r)=>$r->released>0);
 $r=$page==='detail'?c1904_rq_get(absint($_GET['id']??0)):null;
 if($page==='detail'&&!fh_read($r))wp_die('Request unavailable.','',['response'=>403]);
 if($r&&isset($_GET['proof']))fh_proof($r,$_GET['proof']);
 $ready=fh_ready();
 $tabs=fv_tabs($role,$mine);if(isset($tabs['list']))$tabs=['home'=>'Overview','workflow'=>'Workflow']+$tabs;$dept=dm19_tabs();if($role==='manager')unset($tabs['stock'],$tabs['payroll']);$tabs=['home'=>'Overview']+$dept+['demo'=>'Try demo']+$tabs;
 if(isset($tabs['revenue'])&&function_exists('t14_dashboard'))$tabs=['home'=>'Overview','tax'=>'Tax']+$tabs;
 if($page!=='detail'&&!isset($tabs[$page]))$page='home';
 if(in_array($page,['revenue','spend','pnl','audit','tax'],true))c1904_fin_audit_view('Finance / '.$page);
 ?>
 <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Finance · 1904</title>
 <style>*{box-sizing:border-box}body{margin:0;background:#f7f6f1;color:#162f28;font:16px/1.5 system-ui}header{background:#12362e;color:white;padding:18px max(5%,calc(50% - 550px))}main{width:min(1100px,92%);margin:28px auto 80px}a{color:inherit;text-decoration:none}.pair,.row,nav,header{display:flex;gap:12px;align-items:center;flex-wrap:wrap}.pair,header{justify-content:space-between}.row>*{flex:1 1 155px}.pair{border-bottom:1px solid #e5e7df;padding:12px 0}.pair:last-child{border:0}h1,h2,p{margin:0 0 14px}h1{font-size:34px;letter-spacing:-1.2px}h2{font-size:21px}small,label{font-weight:600;font-size:14px;color:#526a61}section,.fields,.tile{background:white;padding:clamp(16px,3vw,26px);border-radius:20px;margin:16px 0;border:1px solid #e2e5dd;overflow-wrap:anywhere}.tile{margin:0}.tile b{display:block;font-size:clamp(22px,3vw,34px)}.tile:first-child,button,.active{background:#143e32;color:white}nav{margin:16px 0;gap:7px}nav a,.chip,button,.minor,.flag{display:inline-block;border:0;border-radius:28px;padding:11px 16px;font:600 14px system-ui;cursor:pointer}nav a,.chip{background:white;border:1px solid #d7dfd8}.chip{margin:3px}.minor{background:#edf2ec;color:#15382f}.flag{background:#ffe0a0;color:#583708;cursor:default}.fields{display:grid;gap:15px}.line{padding:10px 0;border-bottom:1px solid #ddd}label{display:block}input:not([type=checkbox]),select,textarea{display:block;border:1px solid #ccd6cd;border-radius:12px;width:100%;padding:12px;font:16px system-ui;background:#fff;color:#143e32;min-width:0;margin-top:5px}textarea{min-height:88px}a.pair:hover{background:#f6f8ed}meter{width:100%;height:16px}button:hover,.chip:hover{box-shadow:0 0 0 2px #ebb54b}button:disabled{opacity:.5}@media(max-width:600px){.row>*{min-width:0}.pair{gap:5px}nav a{padding:10px 12px}.tile:first-child{flex-basis:100%}header{font-size:14px}}.fvNumbers,.fvGrid{display:grid;gap:14px;grid-template-columns:repeat(2,minmax(0,1fr));margin:16px 0}.fvNumbers{grid-template-columns:repeat(4,minmax(0,1fr))}.fvMetric,.fvPanel{border-radius:18px;padding:20px;background:white;border:1px solid #e4e6df;overflow-wrap:anywhere}.fvMetric:first-child{background:#143e32;color:white}.fvMetric:first-child small{color:#e1eee7}.fvMetric:last-child{background:#ffe2a1}.fvMetric b,.fvValue{display:block;font-size:clamp(21px,2.15vw,32px);letter-spacing:-.04em;margin:8px 0;font-variant-numeric:tabular-nums}.fvGrid section{margin:0}.fvMetric:hover{border-color:#b98122}.fvTrack{height:8px;background:#efefe9;border-radius:8px}.fvTrack i{display:block;background:#197456;height:100%;border-radius:8px}.fvBar:nth-child(odd) i{background:#dc972c}.fvBar .pair,.fvPeriod{border:none}.fvPeriod{padding:0}.fvPeriod nav{margin:0}summary{cursor:pointer;font-weight:650;padding:10px 0}.fvPanel{margin-top:15px}.fvPeriod input{margin:0}.pair{overflow-wrap:anywhere}.pair>*{max-width:100%}.fields select{min-width:0;max-width:100%}.fields,.fields .row>*{min-width:0}body{font-variant-numeric:tabular-nums}main>nav{padding-bottom:12px;border-bottom:1px solid #ddd}main>nav a{padding:10px 13px}nav .active{background:#143e32;color:white}@media(max-width:900px){.fvNumbers{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:620px){.fvGrid{grid-template-columns:1fr}.fvMetric{padding:14px}.fvNumbers{gap:8px}.fvMetric b{font-size:clamp(16px,4.3vw,23px)}main>nav{flex-wrap:nowrap;overflow:auto}main>nav a{white-space:nowrap}.fvPeriod nav a{padding:8px 9px;font-size:13px}.fvPeriod form{width:100%}}</style><?php ds19_style();?><style media="screen">
:root{--nav19:#0e1b3d;--paper19:#f5f3ee;--on19:#ffe19c}
body.cafe19{--nav19:#16302a;--paper19:#f6f3ec;color:#16302a}
body:not(.cafe19){color:#141f39}body>header{padding:16px 3vw;justify-content:flex-start;gap:14px}body>header b{margin-right:auto}body>header span{font-size:14px}body>header a{padding:8px 14px;border-radius:22px;background:#ffffff18;font-size:14px;font-weight:600}
main>nav a{display:flex;align-items:center;gap:12px;font-weight:600;min-height:44px;white-space:nowrap}main>nav a svg{flex:none}main>nav a.active,body .tile:first-child,body .fvMetric:first-child,body button:not(.minor),body nav a.active{background:var(--nav19);color:white}
main>nav a:hover{box-shadow:inset 0 0 0 1px #d29c3c}
main h1{font-size:clamp(28px,3.1vw,43px);margin:12px 0 18px}main h2{font-size:22px}main>section,.fvGrid section,.fvMetric,.tile,.fields{box-shadow:0 3px 9px #101e3606;border-color:#e2dfd7}
.fvNumbers{grid-template-columns:repeat(auto-fit,minmax(min(100%,192px),1fr))}.fvMetric,.tile{min-width:0;overflow-wrap:anywhere}.fvMetric b,.tile b{font-size:clamp(21px,2.1vw,32px)}.fvMetric:last-child{background:var(--on19)}
.fvMetric small{font-size:13px;font-weight:500}.fvMetric:first-child,.tile:first-child{background-image:radial-gradient(circle at 100% 130%,transparent 29%,#ffffff0a 29% 46%,transparent 46% 58%,#ffffff08 58% 71%,transparent 71%)!important}
.fvMetric:hover,a.tile:hover{border-color:#ac7722}.fvBar i{background:var(--nav19)}
main>form .row{align-items:end}main>nav{overflow:auto;scrollbar-width:thin}
.pulse19{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:15px 0 24px}.pulse19 a{background:white;border:1px solid #deddd5;border-radius:16px;padding:16px;font-weight:600;display:flex;align-items:center;gap:14px}.pulse19 a:hover{border-color:#b87b24}.pulse19 i{display:grid;place-items:center;flex:none;background:#ebeee9;border-radius:14px;width:42px;height:42px}.pulse19 b{display:block;font:800 26px var(--title19)}.pulse19 span{font-size:14px}.pulse19 a:first-child i{background:#ffda87}
@media(min-width:1020px){body>header{margin-left:238px;background:transparent;color:var(--nav19);padding-bottom:6px}body>header a{background:white;border:1px solid #e2dfd7}body>header b{font-size:16px}main{width:auto;max-width:1600px;margin:10px 3vw 70px calc(238px + 3vw)}main>nav{position:fixed;z-index:2;left:0;top:0;bottom:0;width:238px;margin:0;background:var(--nav19);flex-flow:column nowrap;padding:22px 13px 32px;align-items:stretch;gap:4px;border:0;scrollbar-color:#ffffff33 transparent}main>nav:before{content:"1904   /   Finance";color:white;font:800 21px var(--title19);letter-spacing:-.04em;margin:4px 14px 25px}main>nav a{color:#e1e8ed;border:none;border-radius:13px;background:transparent;padding:12px 14px}body main>nav a.active{background:#ffffff19;color:#ffda87}main>nav a:hover{background:#ffffff0c}}
@media(max-width:1019px){main>nav{flex-wrap:nowrap;margin:10px 0 12px}main{margin-top:15px}body>header span{display:none}.fvNumbers{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.pulse19{gap:7px}.pulse19 a{display:block;padding:11px}.pulse19 i{display:none}.pulse19 span{font-size:12px}.fvMetric b,.tile b{font-size:clamp(16px,4.5vw,24px)}.fvMetric{padding:14px}.fvPeriod nav{display:flex;flex-wrap:nowrap;max-width:100%;overflow:auto}.fvPeriod nav a{white-space:nowrap}.fvMetric small{font-size:12px}body>header b{font-size:17px}body>header{gap:5px}section:has(>.photoGrid){padding:10px}.photoGrid{gap:10px}}
</style></head><body class="<?=array_keys(fh_units())===['cafe']?'cafe19':''?>">
 <header><b>1904 Solutions / Finance</b><span><?=esc_html(wp_get_current_user()->display_name)?></span><a href="<?=esc_url($focus?wp_logout_url(home_url('/')):home_url('/'))?>"><?=$focus?'Sign out':'Staff home'?></a></header>
 <main><?php
 $title=['manager'=>count(fh_units())===1?array_values(fh_units())[0].' Manager':'Operations','buyer'=>'Procurement','accounts'=>'Finance overview','hr'=>'Human resources','control'=>'Internal Control','cfo'=>'CFO','executive'=>'Finance overview','admin'=>'Administration','viewer'=>'Reports'][$role]??'Finance';
 ?><h1><?=esc_html($page==='home'?$title:($tabs[$page]??'Purchase request'))?></h1><nav aria-label="Finance"><?php foreach($tabs as $k=>$v)echo '<a class="'.($page===$k?'active':'').'" href="'.esc_url(fh_url($k)).'">'.ds19_icon($k).esc_html($v).'</a>';
 if(st26_pay()&&!isset($tabs['washerpay']))echo '<a href="/?tab=washer_earnings">'.ds19_icon('spend').'Washer pay</a>';echo '<a href="/?tab=preferences">'.ds19_icon('settings').'My settings</a>';?></nav>
 <?php st26_css();$dock=['home'=>['Home',fh_url('home'),'home']];foreach(['mine'=>'Tasks','revenue'=>'Sales','list'=>'Requests','spend'=>'Expenses','payroll'=>'Payroll'] as $k=>$v)if(count($dock)<3&&isset($tabs[$k]))$dock[$k]=[$v,fh_url($k),$k];if(st26_pay()&&!isset($tabs['washerpay']))$dock['pay']=['Pay','/?tab=washer_earnings','spend'];$dock['preferences']=['Settings','/?tab=preferences','settings'];st26_dock($dock,$page);?>
 <style>@media(min-width:1020px){.dock26{display:none}body:has(.dock26) main{padding-bottom:0}}@media print{.dock26{display:none}}body:not(.cafe19) .dock26{background:#0e1b3d}</style>
 <script>const current19=document.querySelector('main>nav a.active');if(current19){const n=current19.parentNode;if(innerWidth<1020)n.scrollLeft=current19.offsetLeft-48;else if(current19.offsetTop>innerHeight-60)n.scrollTop=current19.offsetTop-180}</script>
 <?php if($err)echo '<p class="flag" role="alert">'.esc_html($err).'</p>';
 if(isset($_GET['saved']))echo '<p role="status">Saved successfully.</p>';
 if(!$ready&&in_array($page,['settings','access','new','mine'],true))echo '<p class="flag">'.(fh_routed()?'A required staff role is vacant.':'Setup in progress · Direct expenses remain available until all required roles are assigned.').' Advance releases are paused.</p>';
 if($page==='tax'&&isset($tabs['tax']))t14_dashboard();elseif(isset($dept[$page]))dm19_page($page);elseif($page==='demo'&&$role)fx19_demo();elseif($r)fh_detail($r);elseif($page==='workflow')fx19_board($open,$mine,$tabs,true);
 elseif($page==='access')fv_access();
 elseif(in_array($page,['revenue','spend','pnl'],true))fv_report($page,$role);
 elseif(in_array($page,['audit','stock','payroll'],true))fv_more($page);
 elseif($page==='new'&&isset($tabs['new']))fh_new();
 elseif($page==='settings'&&$role==='executive')fh_settings();
 else{
 if($page==='home'){
 $metrics=[];
 if($role==='manager'&&isset($tabs['kitchen'])){
 $kd=k1904_data(c1904_today(),true);
 $metrics=[['kitchen','In queue',count($kd['queue'])],['kitchen','Fulfilled',count($kd['done'])],['kitchen','Pastries made',array_sum(array_column($kd['batches'],'qty'))]];
 }elseif($role==='manager'&&isset($tabs['washerpay'])){
 [$start,$end]=dm19_week(c1904_today());$wr=dm19_pay($start,$end);
 $metrics=[['washerpay','Washers this week',count($wr)],['washlog','Assigned washes this week',array_sum(array_column($wr,'cars'))],['washerpay','Settled this week',count(array_filter($wr,fn($a)=>$a['paid']>0&&$a['paid']==$a['pay']))]];
 }elseif(isset($tabs['workflow'])){
 $metrics=[['mine','My tasks',count($mine)],['workflow','Open requests',count($open)],['list','Funded requests',count($funded)]];
 }
 if($metrics){echo '<div class="pulse19">';foreach($metrics as [$key,$label,$total])echo '<a href="'.esc_url(fh_url($key)).'"><i>'.ds19_icon($key).'</i><span><b>'.(int)$total.'</b>'.$label.'</span></a>';echo '</div>';}
 
 if($role==='executive')echo '<div class="pair"><small>Business overview</small><a class="chip" href="'.esc_url(fh_url('access')).'">Staff access ↗</a></div>';
 if(isset($tabs['revenue']))fv_report($page,$role);
 elseif(isset($tabs['spend']))fv_report('spend',$role);
 if($role==='manager')echo '<h2>Purchasing</h2><a class="chip" href="'.esc_url(fh_url('mine')).'">'.count($mine).' waiting for you →</a>';
 if(isset($tabs['workflow']))fx19_board($open,$mine,$tabs,false);
 if(in_array($role,['manager','accounts','control','cfo','executive'],true)){
 $mo=current_time('Y-m');echo '<section><h2>Budget · '.$mo.'</h2>';
 foreach(fh_units() as $side=>$label){
 [$limit,$used,$held,$room]=fh_plan($side,$mo);
 echo '<div class="pair"><b>'.$label.'</b><span>'.esc_html($limit?c1904_naira($room).' available':'Budget not set').'</span></div><meter min="0" max="'.max(1,$limit).'" value="'.min($used+$held,max(1,$limit)).'"></meter><p>'.esc_html('Budget '.c1904_naira($limit).' · Posted '.c1904_naira($used).' · Open commitments '.c1904_naira($held)).'</p>';
 }
 echo '<small>Shared expenses remain in the expense register and are excluded from these departmental balances.</small></section>';
 }
 if(in_array($role,['control','accounts','executive','cfo'],true)){
 echo '<section><h2>Control review</h2>';
 foreach($funded as $a)echo '<a class="pair" href="'.esc_url(fh_url('detail',['id'=>$a->id])).'">'.esc_html(c1904_rq_ref($a->id).' · '.fh_states()[$a->status]).'<b>'.esc_html(c1904_naira($a->released).' · '.human_time_diff(strtotime($a->updated_at),current_time('timestamp')).' since update').'</b></a>';
 $direct=$wpdb->get_results("SELECT id,item,amount,spent_on FROM ".c1904_table('expenses')." WHERE status='OK' AND (note IS NULL OR note NOT LIKE 'From RQ-%') ORDER BY id DESC LIMIT 12");
 echo '<h3>Recent direct expenses</h3>';foreach($direct as $d)echo '<div class="pair">'.esc_html($d->spent_on.' · '.$d->item).'<b>'.esc_html(c1904_naira($d->amount)).'</b></div>';echo '</section>';
 }
 }
 $list=$page==='mine'?$mine:($page==='home'?$open:$rows);
 if(!in_array($role,['viewer','hr'],true)){
 echo '<section><h2>'.($page==='mine'?'Waiting for you':($page==='home'?'Open requests':'Request history')).'</h2>';
 if(!$list)echo '<p>No requests here yet.</p>';
 foreach($list as $a)echo '<a class="pair" href="'.esc_url(fh_url('detail',['id'=>$a->id])).'"><span><small>'.esc_html(c1904_rq_ref($a->id).' · '.$a->dept.' · '.$a->needed_by).'</small><br><b>'.esc_html($a->title).'</b></span><span>'.esc_html(fh_states()[$a->status].' · '.c1904_naira($a->est_total)).' →</span></a>';
 if($page==='list'){if($pg>1)echo '<a class="chip" href="'.esc_url(fh_url('list',['pg'=>$pg-1])).'">Newer</a>';if(count($rows)===50)echo '<a class="chip" href="'.esc_url(fh_url('list',['pg'=>$pg+1])).'">Older</a>';}
 echo '</section>';
 }}
 ?></main></body></html><?php
}
add_action('init',function(){
 if(get_current_blog_id()===3&&($_GET['c1904_file']??'')==='rq')wp_die('Open the requisition in Finance to view its evidence.','',['response'=>403]);
},0);
add_action('init',function(){
 if(get_current_blog_id()!==3||!function_exists('c1904_is_staff_site')||!c1904_is_staff_site())return;
 foreach(fh_roles() as $k=>$name)if(!get_role($k))add_role($k,$name,['read'=>true]);
 if(!is_user_logged_in())return;
 if(in_array(sanitize_key($_POST['c1904_rq_action']??''),['create','acct_vet','ceo_decide','purchase','disburse','close'],true))wp_die('Use Finance to process this purchase.');
 if(in_array(sanitize_key($_POST['c1904_staff_action']??''),['log_expense','log_day'],true)&&fh_routed())wp_die('Submit a purchase request in Finance.');
 if(isset($_POST['fh_action'])){
 try{$url=fh_process(wp_unslash($_POST));wp_safe_redirect(add_query_arg('saved',1,$url));exit;}
 catch(Throwable $e){$GLOBALS['fh_error']=$e instanceof RuntimeException?$e->getMessage():'Save failed. Review the request before retrying.';}
 }
},6);
add_action('template_redirect',function(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||!($role=fh_who())||is_admin()||isset($_GET['c1904_sw'])||isset($_GET['c1904_manifest']))return;
 $tab=$_GET['tab']??'';$rq=$_GET['rq']??'';
 if($tab==='reset'||isset($_GET['c1904_file'])||isset($_GET['cafe_display']))return;
 $only=(bool)array_intersect(wp_get_current_user()->roles,array_keys(fh_roles()));
 $base=$tab==='expenses'&&!array_diff(array_keys($_GET),['tab','app','finance','saved']);
 if(!$only&&!isset($_GET['finance'])&&empty($_GET['k_live'])&&empty($_POST)&&function_exists('cafe1904_service_role')&&cafe1904_service_role()&&($role==='manager'||fv_job(wp_get_current_user()))){
 ob_start(fn($h)=>preg_replace('~<nav><b>1904 Café([^<]*)</b>~u','<nav><b>1904 Café$1</b><a href="/?tab=expenses&amp;finance=home">Finance</a>',$h,1));
 }
 if($only||isset($_GET['finance'])||$base||($tab==='expenses'&&$rq&&!in_array($rq,['stock','count','advice','advice_new','advice_view'],true))||isset($GLOBALS['fh_error'])){
 if(!$only&&$role==='hr'&&isset($_GET['finance'])&&$_GET['finance']==='detail')wp_die('Restricted.');
 nocache_headers();status_header(200);
 fh_page(sanitize_key($_GET['finance']??'home'),$GLOBALS['fh_error']??'');exit;
 }
 if(in_array($tab,['expense','exp_day'],true)&&fh_routed()){wp_safe_redirect(fh_url('new'));exit;}
},-245);
add_action('wp_head',function(){
 if(get_current_blog_id()!==3||!fh_who()||!c1904_is_staff_site()||isset($_GET['cafe_display']))return;
 echo <<<'NAV'
<script>document.addEventListener('DOMContentLoaded',()=>{
const fin='/?tab=expenses&finance=home';
const mainNav=document.querySelector('nav.ui-tabbar');
if(mainNav){
 const brand=mainNav.querySelector('.ui-tabbar__brand span');
 if(brand)brand.innerHTML='1904 Solutions<small style="display:block;font:500 12px/1.5 system-ui;opacity:.78">Premium Services</small>';
 const items=[...mainNav.querySelectorAll('a.ui-tabbar__item')];
 const more=items.find(a=>a.textContent.trim()==='More');
 const matches=items.filter(a=>['Expenses','Finance','Finance desk','Finance dashboard'].includes(a.textContent.trim())&&!new URL(a.href).searchParams.has('rq'));
 const link=matches.shift()||document.createElement('a');
 matches.forEach(a=>a.remove());
 link.className='ui-tabbar__item';link.removeAttribute('aria-current');link.href=fin;
 link.setAttribute('title','Finance dashboard');
 link.innerHTML='<svg class="ui-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="3"/><path d="M21 10h-6a2.5 2.5 0 0 0 0 5h6M5 5l11-3v3"/></svg><span>Finance</span>';
 mainNav.insertBefore(link,more?.parentElement===mainNav?more:null);
 const count=mainNav.querySelectorAll('.ui-tabbar__item').length;
 mainNav.className=mainNav.className.replace(/ui-tabbar--n\d+/,'ui-tabbar--n'+count);
}

for(const a of document.querySelectorAll('a[href]')){
 const url=new URL(a.href,location.href);
 if(url.origin!==location.origin||url.searchParams.get('tab')!=='expenses'||url.searchParams.has('rq')||url.searchParams.has('range'))continue;
 if(a.textContent.trim()==='Expenses'){
 if(mainNav&&new URL(location.href).searchParams.get('tab')==='more'){a.remove();continue}
 a.href=fin;
 const tree=document.createTreeWalker(a,NodeFilter.SHOW_TEXT);
 while(tree.nextNode())if(tree.currentNode.data.trim()==='Expenses')tree.currentNode.data='Finance';
 }
}
for(const [nav,cls] of [['.cx-nav','cx-nav__item'],['.cx-tabs','cx-tabs__item']]){
 const bar=document.querySelector(nav);
 if(!bar||bar.querySelector('a[href*="tab=expenses"]'))continue;
 const a=document.createElement('a');a.href=fin;a.className=cls;
 a.innerHTML='<svg class="ui-i" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="3"/><path d="M21 10h-6a2.5 2.5 0 0 0 0 5h6M5 5l11-3v3"/></svg><span>Finance</span>';
 bar.insertBefore(a,[...bar.children].find(i=>i.textContent.trim()==='More')||null);
 if(nav==='.cx-tabs'){bar.style.overflowX='auto';bar.style.gridTemplateColumns='repeat('+bar.children.length+',minmax(66px,1fr))';for(const item of bar.children)item.style.minWidth='66px'}
}
const area=document.querySelector('main:not(:has(#cafe-form))');
if(area&&new URL(location.href).searchParams.get('tab')==='team'&&document.querySelector('input[value="c1904_ceo"]')){
 const link=document.createElement('a');link.href='/?tab=expenses&finance=settings';link.className='ui-btn ui-btn--sm';link.textContent='Finance staff & budgets';area.prepend(link)
}
if(area&&!document.querySelector('a[href*="finance=home"]')&&!document.querySelector('.cafe-receipt')&&!document.querySelector('#cafe-form')){
 const a=document.createElement('a');a.href=fin;a.textContent='Finance';a.className='ui-btn ui-btn--sm';a.style.marginBottom='12px';area.prepend(a)
}
});</script>
NAV;
},80);
