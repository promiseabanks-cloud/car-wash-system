<?php
defined('ABSPATH') || exit;
function k1904_people(){
    return array_filter(c1904_hr_people(),fn($p)=>in_array($p->unit,['cafe','both'],true));
}
function k1904_hr_form(){
    $ids=get_option('k1904_people',[]);
    ob_start(); ?>
    <details class="ui-card" style="padding:18px;margin:16px 0"><summary style="cursor:pointer;font-weight:bold">Kitchen staff assignments</summary>
    <p>Choose active Café or shared workers. Café Managers will see their name, job and daily clock records.</p>
    <form method="post"><?php wp_nonce_field('k1904_team','k1904_nonce'); ?>
    <?php foreach(k1904_people() as $p): ?><label style="display:block;padding:9px"><input type="checkbox" name="workers[]" value="<?=(int)$p->id?>" <?=checked(in_array((int)$p->id,$ids,true),true,false)?>> <?=esc_html($p->name.' · '.$p->job)?></label><?php endforeach; ?>
    <button class="ui-btn" name="k1904_save" value="1">Save kitchen team</button></form></details>
    <?php return ob_get_clean();
}
add_action('init',function(){
    if(!isset($_POST['k1904_save']) || !c1904_is_staff_site())return;
    if(!current_user_can('c1904_hr_review'))wp_die('HR access required.');
    check_admin_referer('k1904_team','k1904_nonce');
    $allowed=array_map('intval',wp_list_pluck(k1904_people(),'id'));
    $ids=array_values(array_intersect($allowed,array_map('absint',(array)($_POST['workers']??[]))));
    update_option('k1904_people',$ids,false);
    c1904_hr_audit('Kitchen team updated','Worker IDs '.implode(',',$ids));
    c1904_redirect_with(c1904_staff_link('hr_people'),'Kitchen team saved.');exit;
},9);
function k1904_roster($day){
    global $wpdb;
    $ids=get_option('k1904_people',[]);
    $people=array_values(array_filter(k1904_people(),fn($p)=>in_array((int)$p->id,$ids,true)));
    if(!$people)return [];
    $wanted=implode(',',array_map('intval',wp_list_pluck($people,'id')));
    $rows=$wpdb->get_results($wpdb->prepare("SELECT person_id,kind,server_time FROM ".c1904_table('hr_attendance')." WHERE person_id IN ($wanted) AND status <> 'rejected' AND server_time >= %s AND server_time < %s ORDER BY server_time,id",$day.' 00:00:00',gmdate('Y-m-d',strtotime($day.' +1 day')).' 00:00:00'));
    $log=[];
    foreach($rows as $r)$log[$r->person_id][]=($r->kind==='in'?'In ':'Out ').mysql2date('g:i a',$r->server_time);
    return array_map(fn($p)=>['name'=>$p->name,'job'=>$p->job,'times'=>implode(' · ',$log[$p->id]??[])],$people);
}
function k1904_pastries(){
    $out=[];
    foreach(c1904_cafe_items() as $it)if((int)$it->category_id===9 && c1904_co_ready_now($it))$out[(int)$it->id]=$it->name;
    return $out;
}
function k1904_batches($day){
    global $wpdb;
    $prefix='k1904_batch_'.$day.'_';
    $rows=[];
    foreach((array)$wpdb->get_results($wpdb->prepare("SELECT option_name,option_value FROM $wpdb->options WHERE option_name LIKE %s",$wpdb->esc_like($prefix).'%')) as $r){
        $v=maybe_unserialize($r->option_value);
        if(is_array($v)){$v['key']=substr($r->option_name,strlen($prefix));$rows[]=$v;}
    }
    usort($rows,fn($a,$b)=>strcmp($b['time'],$a['time']));
    return $rows;
}
function k1904_can_edit_batch(){
    return is_super_admin()||cafe1904_service_role()==='c1904_chef';
}
function k1904_edit_batch($day,$p){
    $key=$p['key']??'';
    if(!wp_is_uuid($key))return 'Batch not found.';
    $name='k1904_batch_'.$day.'_'.$key;
    $row=get_option($name);
    if(!is_array($row))return 'Batch not found. It may already be deleted.';
    $id=(int)$row['id'];$oldNo=(int)($row['no']??0);
    $oldLock='k1904_batchno_'.$day.'_'.$id.'_'.$oldNo;
    $me=wp_get_current_user()->display_name;
    if(($p['act']??'')==='delete'){
        add_option('k1904_batchdel_'.wp_generate_uuid4(),$row+['day'=>$day,'deleted_by'=>$me,'deleted'=>current_time('mysql')],'',false);
        delete_option($name);
        if($oldNo)delete_option($oldLock);
        return true;
    }
    $qty=filter_var($p['made']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>9999]]);
    $time=$p['batch_time']??'';
    $no=absint($p['batch_no']??0);
    if(!$qty)return 'Enter how many were made.';
    if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)||$day.' '.$time>current_time('Y-m-d H:i'))return 'Check the time. It cannot be in the future.';
    if(($no<1||$no>8)&&!($no===0&&!$oldNo))return 'Choose which batch this is.';
    $lock=$oldLock;
    if($no!==$oldNo&&$no){
        $new='k1904_batchno_'.$day.'_'.$id.'_'.$no;
        if(!add_option($new,['by'=>$row['by']??'','time'=>$time,'qty'=>$qty],'',false)){
            $o=get_option($new);
            return 'Batch '.$no.' of '.($row['name']??'this pastry').' is already recorded'.(is_array($o)?' by '.$o['by'].' at '.$o['time'].' ('.(int)$o['qty'].' made)':'').'.';
        }
        if($oldNo)delete_option($oldLock);
        $lock=$new;
    }
    if($no)update_option($lock,['by'=>$row['by']??'','time'=>$time,'qty'=>$qty],false);
    $row['qty']=$qty;$row['time']=$time;$row['no']=$no;$row['edited_by']=$me;$row['edited']=current_time('mysql');
    update_option($name,$row,false);
    return true;
}
function k1904_record_batch($post){
    $day=tx1904_day($post['batch_day']??'');
    $time=$post['batch_time']??'';
    $id=absint($post['pastry']??0);
    $qty=filter_var($post['made']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>9999]]);
    $key=$post['batch_key']??'';
    $items=k1904_pastries();
    if(!$day || !wp_is_uuid($key) || !isset($items[$id]) || !$qty || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time) || $day.' '.$time>current_time('Y-m-d H:i'))return false;
    $no=absint($post['batch_no']??0);
    if($no<1||$no>8){$GLOBALS['k1904_batch_err']='Choose which batch this is: first, second, third and so on.';return false;}
    $lock='k1904_batchno_'.$day.'_'.$id.'_'.$no;
    if(!add_option($lock,['by'=>wp_get_current_user()->display_name,'time'=>$time,'qty'=>$qty],'',false)){
        $old=get_option($lock);
        $GLOBALS['k1904_batch_err']='Batch '.$no.' of '.$items[$id].' is already recorded'.(is_array($old)?' by '.$old['by'].' at '.$old['time'].' ('.(int)$old['qty'].' made)':'').'. Nothing was added.';
        return false;
    }
    $ok=add_option('k1904_batch_'.$day.'_'.$key,['id'=>$id,'name'=>$items[$id],'no'=>$no,'time'=>$time,'qty'=>$qty,'actor'=>get_current_user_id(),'by'=>wp_get_current_user()->display_name,'recorded'=>current_time('mysql')],'',false);
    if(!$ok)delete_option($lock);
    return $ok;
}
function k1904_batch_form($day){
    $key=wp_generate_uuid4(); ?>
    <details id="batch"><summary class="btn">+ Record pastry batch</summary>
    <form method="post" class="row" style="padding:14px 0" id="record">
    <?php wp_nonce_field('k1904_batch_'.$key,'k_batch_token',false); ?>
    <input type="hidden" name="batch_key" value="<?=esc_attr($key)?>">
    <input type="hidden" name="batch_day" value="<?=esc_attr($day)?>">
    <label>Pastry<select name="pastry" required><option value="">Choose pastry</option><?php foreach(k1904_pastries() as $id=>$name)echo '<option value="'.$id.'">'.esc_html($name).'</option>'; ?></select></label>
    <label>Which batch<select name="batch_no" required><option value="">Choose batch</option><?php foreach(['First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth'] as $i=>$n)echo '<option value="'.($i+1).'">'.$n.' batch</option>'; ?></select></label>
    <label>Quantity made<input name="made" type="number" step="1" min="1" max="9999" required></label>
    <label>Made at · Lagos<input name="batch_time" type="time" required></label>
    <button class="gold">Save batch</button></form><div role="status" id="saved"></div>
    <p>Record one batch for <?=esc_html($day)?>. Sales come directly from paid orders.</p></details>
    <?php if(k1904_can_edit_batch()): ?><details id="batchedit"><summary class="btn">Edit or delete a batch</summary><div id="editlist" style="padding:10px 0"></div></details><?php endif; ?>
    <?php
}
function kq19_ticket($o,$items){
 $lines=[];
 foreach(c1904_cafe_lines($o) as $l){
  $id=(int)$l['id'];
  if(($items[$id]??'')!=='fresh')continue;
  $lines[]=[$id,(int)$l['qty'],$l['name']];
 }
 return $lines?hash('sha256',wp_json_encode([$o->id,$lines])):'';
}
function kq19_decorate(&$out,$items,$day){
 global $wpdb;
 $bar=kb19_bar();$prefix=$bar?'kb19_done_':'kq19_done_';
 $start=(int)get_option($bar?'kb19_start':'kq19_start',PHP_INT_MAX);
 $out['counts']=get_option('kq19_close_'.$day,[]);
 $prev=gmdate('Y-m-d',strtotime($day.' -1 day'));
 $out['opening']=get_option('kq19_close_'.$prev,[])['qty']??[];
 $out['stock']=[];
 foreach($out['pastries'] as $id=>$name)$out['stock'][$id]=(int)($out['opening'][$id]??0);
 foreach($out['batches'] as $b)if(isset($out['stock'][$b['id']]))$out['stock'][$b['id']]+=(int)$b['qty'];
 foreach($out['orders'] as $o)foreach($o['lines'] as $l)if(isset($out['stock'][$l['id']]))$out['stock'][$l['id']]-=$l['qty'];
 $out['stockRev']=hash('sha256',wp_json_encode([$out['stock'],$out['counts']]));
 $out['queue']=[];$out['done']=[];
 $today=c1904_today();
 $begin=$day===$today?gmdate('Y-m-d',strtotime($day.' -1 day')):$day;
 $end=gmdate('Y-m-d',strtotime($day.' +1 day'));
 $t=c1904_table('cafe_orders');
 $rows=$wpdb->get_results($wpdb->prepare("SELECT o.id,o.order_key,o.items,o.created_at,o.customer_name,o.note,o.status,o.source,o.stage,o.fulfil,d.option_value AS completed FROM $t o LEFT JOIN $wpdb->options d ON d.option_name=CONCAT('$prefix',o.id) WHERE o.status='OK' AND o.source IN ('COUNTER','CHOWDECK','ONLINE') AND o.id>%d AND o.created_at>=%s AND o.created_at<%s ORDER BY o.created_at,o.id",$start,$begin.' 00:00:00',$end.' 00:00:00'));
 foreach($rows as $o){
 $done=maybe_unserialize($o->completed);
 if($done){if(substr($done['at'],0,10)===$day)$out['done'][]=$done;continue;}
 if(!kb19_order_in_prep($o))continue;
 $delivery=$o->source==='CHOWDECK'||($o->source==='ONLINE'&&$o->fulfil==='DELIVERY');
 $sig=kq19_ticket($o,$items);
 if(!$sig)continue;
 $take=get_option('dining1904_'.$o->id,[]);
 $lines=[];
 foreach(c1904_cafe_lines($o) as $l){
 $id=(int)$l['id'];$qty=(int)$l['qty'];
 if(($items[$id]??'')==='fresh')$lines[]=['id'=>$id,'name'=>$l['name'],'qty'=>$qty,'service'=>$delivery?'Delivery':dining1904_label($qty,(int)($take[$id]??0))];
 }
 $lines=kq19_pre_subtract($lines,$o->order_key??'');if(!$lines)continue;
 $out['queue'][]=['id'=>(int)$o->id,'sig'=>$sig,'ref'=>c1904_cafe_receipt_no($o),'name'=>trim($o->customer_name??'')?:($delivery?'Chowdeck customer':'Walk-in'),'via'=>$o->source==='CHOWDECK'?'Chowdeck':($o->source==='ONLINE'?'Website':''),'epoch'=>(new DateTimeImmutable($o->created_at,wp_timezone()))->getTimestamp(),'server'=>get_option('cafe1904_waiter_order_'.$o->id,[])['name']??'','at'=>mysql2date('j M · g:i a',$o->created_at),'note'=>$o->note,'lines'=>$lines];
 }
 kq19_pre_merge($out,$items,$day,$bar);
}
function kq19_finish($ticket,$table,$opts){
 global $wpdb;
 if(false===$wpdb->query('START TRANSACTION'))return false;
 try{
 $id=(int)$ticket['id'];
 $o=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d FOR UPDATE",$id));
 if(!kb19_order_in_prep($o))return false;
 $items=kb19_items(kb19_bar());
 if(!$ticket['sig']||kq19_ticket($o,$items)!==$ticket['sig'])return false;
 $record=['at'=>current_time('mysql'),'actor'=>get_current_user_id(),'by'=>wp_get_current_user()->display_name,'ref'=>c1904_cafe_receipt_no($o),'sig'=>$ticket['sig'],'items'=>$ticket['lines']];
 $key=(kb19_bar()?'kb19_done_':'kq19_done_').$id;
 if($wpdb->get_var($wpdb->prepare("SELECT option_id FROM $opts WHERE option_name=%s",$key)))return false;
 if(1!==$wpdb->insert($opts,['option_name'=>$key,'option_value'=>maybe_serialize($record),'autoload'=>'no']))return false;
 $ok=false!==$wpdb->query('COMMIT');return $ok;
 }finally{if(empty($ok))$wpdb->query('ROLLBACK');}
}
function kq19_action($chef){
 if(!wp_verify_nonce($_SERVER['HTTP_X_KITCHEN']??'','k1904_live'))wp_send_json_error(null,403);
 global $wpdb;
 $day=c1904_today();$data=k1904_data($day,$chef);$ok=false;
 if($_POST['kq19']==='finish'){
 $first=$data['queue'][0]??null;
 if($first&&$first['sig']===($_POST['sig']??''))$ok=!empty($first['pre'])?kq19_pre_finish($first):kq19_finish($first,c1904_table('cafe_orders'),$wpdb->options);
 }elseif($_POST['kq19']==='count'&&!$chef&&$data['stockRev']===($_POST['sig']??'')){
 $qty=[];
 foreach($data['stock'] as $id=>$expected){
 $v=filter_var($_POST['qty'][$id]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>99999]]);
 if($v===false)wp_send_json(['ok'=>false]);
 $qty[$id]=$v;
 }
 $ok=update_option('kq19_close_'.$day,['qty'=>$qty,'expected'=>$data['stock'],'at'=>current_time('mysql'),'by'=>wp_get_current_user()->display_name,'actor'=>get_current_user_id()],false);
 }
 if($ok)update_option('kq19_revision',wp_generate_uuid4(),false);
 wp_send_json(['ok'=>$ok]);
}
function k1904_data($day,$chef=false){
    $bar=kb19_bar();$items=kb19_items($bar);
    $all=c1904_cafe_orders_between($day,$day);
    if($all && function_exists('wp_prime_option_caches'))wp_prime_option_caches(array_merge(array_map(fn($o)=>'cafe1904_waiter_order_'.$o->id,$all),array_map(fn($o)=>'dining1904_'.$o->id,$all)));
    $out=['day'=>$day,'fresh'=>0,'ready'=>0,'unknown'=>0,'counter'=>0,'online'=>0,'chowdeck'=>0,'void'=>0,'orders'=>[],'staff'=>$chef?[]:k1904_roster($day),'pastries'=>k1904_pastries(),'batches'=>k1904_batches($day)];
    foreach($all as $o){
        if($o->status!=='OK'){if($o->status==='VOID')$out['void']++;continue;}
        $src=['ONLINE'=>'online','CHOWDECK'=>'chowdeck'][$o->source]??'counter';
        
        $profile=get_option('cafe1904_waiter_order_'.$o->id);
        $take=get_option('dining1904_'.$o->id,[]);
        $lines=[];
        foreach(c1904_cafe_lines($o) as $line){
            if(!isset($items[$line['id']??0]))continue;$type=$items[$line['id']];
            $qty=(int)$line['qty'];
            $out[$type]+=$qty;
            $lines[]=['id'=>(int)$line['id'],'service'=>$src==='chowdeck'?'Delivery':(isset($take[$line['id']])?dining1904_label($qty,$take[$line['id']]):''),'name'=>$line['name'],'qty'=>$qty,'type'=>$type];
        }
        if(!$lines)continue;$out[$src]++;
        $out['orders'][]=['id'=>(int)$o->id,'ref'=>c1904_cafe_receipt_no($o),'at'=>substr($o->created_at,11,5),'time'=>mysql2date('g:i a',$o->created_at),'name'=>trim($o->customer_name??'')?:($src==='chowdeck'?'Chowdeck customer':'Walk-in'),'via'=>$src,'server'=>$profile['name']??'','stage'=>$o->stage?:'Paid','lines'=>$lines];
    }
    $out['editNonce']=(!$bar&&k1904_can_edit_batch())?wp_create_nonce('k1904_batch_edit'):'';
    kq19_decorate($out,$items,$day);if($bar)foreach(['staff','pastries','batches','counts','stock','opening'] as $k)$out[$k]=[];
    return $out;
}
function k1904_live(){
    global $wpdb;
    $today=c1904_today();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT o.id,o.stage,r.option_value AS revision FROM ".c1904_table('cafe_orders')." o LEFT JOIN $wpdb->options r ON r.option_name=CONCAT('oc1904_rev_',o.id) WHERE o.status='OK' AND o.created_at >= %s AND o.created_at < %s ORDER BY o.id DESC",$today.' 00:00:00',gmdate('Y-m-d',strtotime($today.' +1 day')).' 00:00:00'));
    return ['today'=>$today,'edits'=>array_filter(wp_list_pluck($rows,'revision','id')),'ids'=>array_merge(array_map('intval',wp_list_pluck($rows,'id')),kq19_pre_ids()),'version'=>md5(wp_json_encode($rows).get_option('kq19_revision',''))];
}
add_action('template_redirect',function(){
    if(!function_exists('c1904_is_staff_site')||!c1904_is_staff_site())return;
    $tab=$_GET['tab']??'';
    if($tab==='hr_people' && current_user_can('c1904_hr_review')){
        $form=k1904_hr_form();
        ob_start(fn($h)=>str_replace('<h3>Clock-in list</h3></div>','<h3>Clock-in list</h3></div>'.$form,$h));
    }
    $role=cafe1904_service_role();
    if(!$role&&is_super_admin()&&isset($_GET['kitchen']))$role='c1904_chef';
    if($tab==='reset'||!in_array($role,['c1904_chef','c1904_linechef','c1904_assistant','c1904_kitchen','c1904_barista'],true))return;
    $bar=kb19_bar();$chef=$role!=='c1904_kitchen';
    if($bar&&isset($_POST['batch_key']))wp_die('Kitchen access required.','',['response'=>403]);
    if(isset($_POST['kq19']))kq19_action($chef);
    if(isset($_POST['batch_edit'])){
        if($bar||!k1904_can_edit_batch())wp_send_json(['ok'=>false,'error'=>'Only the head chef or a super admin can edit batches.'],403);
        if(!wp_verify_nonce(sanitize_text_field($_POST['nonce']??''),'k1904_batch_edit'))wp_send_json(['ok'=>false,'error'=>'This page has expired. Reload it and try again.'],403);
        $d=tx1904_day(wp_unslash($_POST['batch_day']??''))?:c1904_today();
        $res=k1904_edit_batch($d,wp_unslash($_POST));
        if($res===true){update_option('kq19_revision',wp_generate_uuid4(),false);if(function_exists('c1904_ps_sync')){try{c1904_ps_sync();}catch(\Throwable $e){}}}
        wp_send_json(['ok'=>$res===true,'error'=>$res===true?'':$res,'batches'=>k1904_batches($d)]);
    }
    if(isset($_POST['batch_key'])){
        check_admin_referer('k1904_batch_'.sanitize_text_field($_POST['batch_key']),'k_batch_token');
        $posted=wp_unslash($_POST);
        $ok=k1904_record_batch($posted);if($ok)update_option('kq19_revision',wp_generate_uuid4(),false);
        if(($_SERVER['HTTP_X_KITCHEN_BATCH']??'')==='1'){
            $d=tx1904_day($posted['batch_day']??'')?:c1904_today();
            $newKey=wp_generate_uuid4();
            wp_send_json(['ok'=>$ok,'error'=>$ok?'':($GLOBALS['k1904_batch_err']??''),'batches'=>k1904_batches($d),'key'=>$newKey,'nonce'=>wp_create_nonce('k1904_batch_'.$newKey)]);
        }
        wp_safe_redirect(add_query_arg(['day'=>tx1904_day($posted['batch_day']??'')?:c1904_today(),'batch'=>$ok?'saved':'check'],home_url('/')));exit;
    }
    nocache_headers();
    header('Cache-Control: private, no-store');
    $today=c1904_today();
    $day=tx1904_day($_GET['day']??'')?:$today;
    $live=k1904_live();
    if(isset($_GET['k_live'])){
        if(!wp_verify_nonce(sanitize_text_field($_SERVER['HTTP_X_KITCHEN']??''),'k1904_live'))wp_send_json_error(null,403);
        if(($_GET['v']??'')!==$live['version'] || isset($_GET['sync']))$live['data']=k1904_data($today,$chef);
        wp_send_json($live);
    }
    status_header(200);
    $data=k1904_data($day,$chef);
    ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$bar?'Barista':($chef?'Kitchen':'Café Manager')?> · 1904 Café</title><style>
*{box-sizing:border-box}body{margin:0;background:#f6f4ee;color:#15382f;font:16px/1.45 system-ui}nav,.row,.pair{display:flex;align-items:center;gap:12px;flex-wrap:wrap}nav{background:#15382f;color:white;padding:15px 5%}nav b{margin-right:auto}a{color:inherit}main{width:min(92%,1180px);margin:24px auto 80px}h1,h2,h3,p{margin:0 0 12px}h1{letter-spacing:-1px}button,input,select,.btn{border:0;font:inherit;color:inherit;background:white;border-radius:12px;padding:11px 14px;cursor:pointer;text-decoration:none}button,.btn{font-weight:650}button[aria-pressed=true],.gold{background:#ffc544;color:#15382f}.pair{justify-content:space-between}.grid{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));align-items:start}.tiles{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:20px 0}.tiles b{display:block;font-size:clamp(26px,4vw,42px)}article,.tile{background:white;border-radius:18px;padding:18px;overflow-wrap:anywhere}.tile:first-child{background:#245645;color:white}small,.fine{color:#526961;font-size:14px}article p{margin:10px 0}article footer,.line{border-top:1px solid #e2e7e1;margin-top:12px;padding-top:10px}#body{margin-top:20px}#notice{position:sticky;top:0;padding:14px 5%;background:#ffc544;z-index:2}#notice button{padding:7px 12px;margin-left:8px}#status{font-size:14px}#history{max-height:180px;overflow:auto}summary{cursor:pointer;padding:10px 0}aside{margin:14px 0}button:focus-visible,a:focus-visible{outline:3px solid #bc6218}@media(max-width:680px){.tiles{grid-template-columns:1fr 1fr}.tile{padding:12px}.row{gap:7px}button,input,.btn{padding:10px;font-size:14px}}@media print{nav,#notice,.controls,details,.tabs,button{display:none!important}article,.tile{break-inside:avoid}body{background:white}.tile:first-child{color:#15382f}}
select,label input{display:block;margin-top:4px}#batch{margin-top:15px}table{border-collapse:collapse;width:100%;background:white}th,td{text-align:right;padding:10px 7px;border-bottom:1px solid #eee}th:first-child,td:first-child{text-align:left}#performance{overflow:auto;margin:14px 0}.chef #sound[aria-pressed=false]{background:#ffc544}.chef .tabs{margin:18px 0}.chef article{border-top:5px solid #dfab37}
#body .primaryTicket{background:#15382f;color:white;padding:clamp(18px,3vw,38px);margin-bottom:16px}.primaryTicket small{color:#ffcf70}.primaryTicket h2{margin-top:10px;font-size:30px}.primaryTicket .line{font-size:clamp(19px,2vw,26px);border-color:#ffffff36}.primaryTicket button{margin-top:24px;min-height:54px;width:100%;font-size:20px}.kList{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:14px}.kList h2{margin-top:10px}body[data-view=queue] #tiles{display:none}#body details{margin-top:18px}#body summary{font-weight:bold}body{--accent:#ffcb60;--deep:#113e34;--ink:#12372f;--paper:#f4f5ef;--signal:#ff744e;background:var(--paper);color:var(--ink);font-family:"Segoe UI",system-ui,sans-serif;font-variant-numeric:tabular-nums}body.barista{--accent:#8aecd5;--deep:#173448;--ink:#142f40;--paper:#eff4f6;--signal:#5ae3cf}nav{background:var(--deep);padding:13px 3%;font-size:15px}nav b{font-size:19px;letter-spacing:-.5px}#status{display:flex;align-items:center;gap:7px}#status:before{content:'';width:9px;height:9px;border-radius:50%;background:#83efad}#status.stale:before{background:#ff704b}main{width:95%;max-width:1860px;margin:14px auto 40px}.toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}.toolbar h1{font-size:clamp(20px,2vw,32px);margin:0}.controls,.tabs{gap:6px}button,.btn,select,input{border-radius:24px;padding:10px 15px;min-height:44px}.tabs button{background:transparent;color:var(--ink)}.tabs button[aria-pressed=true],#sound[aria-pressed=true]{background:var(--deep);color:white}.chef .tabs,.tabs{margin:0;overflow-x:auto;flex-wrap:nowrap;white-space:nowrap}.chef #sound[aria-pressed=false],#sound[aria-pressed=false]{background:var(--accent);color:var(--ink)}.secondary{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:6px 0}.secondary details{margin:0!important;font-size:14px}.secondary details[open]{flex-basis:100%;padding:12px 20px;background:white;border-radius:16px}.secondary summary{font-weight:650;padding:5px 0}.secondary summary.btn{background:transparent}#body{margin-top:10px}body[data-view=queue] #date{display:none}.deck{display:grid;grid-template-columns:minmax(0,3fr) minmax(252px,1fr);gap:18px;align-items:start}.waiting{margin:0;padding:8px}.waiting>.pair{font-size:21px;padding:0 0 12px}.count{background:var(--deep);border-radius:100px;padding:4px 12px;color:white;font-size:16px}.quiet{padding:18px 0;color:#597068;border-block:1px solid #ccd5ce}.nextTicket,.chef .nextTicket{border:1px solid #dce4dd;border-radius:16px;margin-bottom:12px;padding:16px}.nextTicket h3{margin:12px 0;font-size:22px}.ticketTop{font-weight:700}.waitTime{font-variant-numeric:tabular-nums}.late .waitTime{color:#a42b0c}.nextTicket .dish{padding:9px 0;font-size:16px}.nextTicket .mult{font-size:16px}.nextTicket .dish small{font-size:13px;grid-column:2}.nextTicket .dish{grid-template-columns:auto 1fr;gap:3px 9px}
#body .primaryTicket,.emptyStation{min-height:max(580px,calc(100svh - 210px));display:flex;flex-direction:column;gap:0;padding:clamp(20px,2.7vw,46px);border:0;border-radius:26px;background:var(--deep);color:white;position:relative;overflow:hidden;isolation:isolate}
.primaryTicket:before,.emptyStation:before{content:'';position:absolute;width:60%;height:460px;right:0;top:0;background:repeating-radial-gradient(circle at 100% 0,transparent 0 18px,#ffffff13 19px 20px,transparent 21px 34px);mask-image:linear-gradient(230deg,#000,transparent 72%);z-index:-1}
.primaryTicket .ticketTop{font-size:clamp(19px,2vw,32px);margin-bottom:18px}.primaryTicket .stationLabel{display:flex;align-items:center;gap:12px;font-size:clamp(16px,1.5vw,22px);color:var(--accent)}.primaryTicket .stationLabel:before{content:'';background:var(--signal);border-radius:50%;height:15px;width:15px;box-shadow:0 0 0 6px #ffffff12;animation:call19 1.6s ease-out 3}@keyframes call19{50%{box-shadow:0 0 0 13px #ffffff30}}@media(prefers-reduced-motion:reduce){.primaryTicket .stationLabel:before{animation:none}}
.primaryTicket.late{box-shadow:inset 0 0 0 5px #ff8159}.primaryTicket.late .waitTime{color:#ffbb92}.identity{display:flex;align-items:baseline;flex-wrap:wrap;gap:6px 20px;border-bottom:2px dashed #ffffff4d;padding-bottom:20px}.identity strong{color:var(--accent);font-size:clamp(32px,4vw,70px);letter-spacing:-.045em;line-height:1}.primaryTicket .identity h2{margin:0;font-size:clamp(25px,3vw,52px);line-height:1.1;letter-spacing:-.035em}.when{flex-basis:100%;color:#d8e5de;font-size:17px}.ticketLines{flex:1}.dish{display:grid;align-items:center;grid-template-columns:auto minmax(0,1fr) auto;gap:14px;padding:clamp(17px,2.7vh,35px) 0;border-bottom:1px solid #9bb5a84f;font-weight:650;font-size:clamp(28px,3vw,54px);line-height:1.15;letter-spacing:-.025em}.dish:last-child{border:0}.primaryTicket .mult{color:var(--accent);font-weight:800;min-width:1.35em}#body .primaryTicket small{color:white;font-size:clamp(14px,1.4vw,22px);letter-spacing:0;font-weight:500}.instructions{background:#ffffff15;border-left:4px solid var(--accent);padding:12px;font-size:18px}#body .primaryTicket button{background:var(--accent);font-size:clamp(20px,2vw,30px);color:var(--ink);min-height:72px;border-radius:18px;font-weight:750}.emptyStation,.chef .emptyStation{justify-content:center;align-items:center;text-align:center;border:none}.emptyStation svg{color:var(--accent)}.emptyStation h2{font-size:clamp(32px,4vw,70px);letter-spacing:-.05em;margin:20px 0 6px}.emptyStation p{font-size:19px;color:#deeee6}#notice{background:var(--accent);color:var(--ink)}
@media(max-width:820px){.deck{grid-template-columns:1fr;gap:12px}main{width:calc(100% - 24px);margin-top:10px}nav{padding:12px;gap:10px}nav b{font-size:16px}nav a,#status{font-size:13px}.toolbar h1{font-size:20px}.controls{width:100%;flex-wrap:wrap}.controls .btn,.controls button,.controls input,.tabs button{font-size:13px;padding:8px 11px;min-height:39px}.controls input{max-width:140px}.secondary{gap:5px 13px}.secondary summary{font-size:13px}.primaryTicket .dish{grid-template-columns:auto minmax(0,1fr);font-size:clamp(25px,5.8vw,40px);gap:6px 12px}.primaryTicket .dish small{grid-column:2;color:#d8e5de!important}#body .primaryTicket,.emptyStation{border-radius:20px;min-height:68svh}.when{font-size:14px}.waiting{padding:4px}.tabs{padding-bottom:4px}.primaryTicket .identity strong{font-size:34px}.primaryTicket .ticketTop{margin-bottom:14px}.controls .btn:nth-child(2){display:none}.controls input{flex:1}#body .primaryTicket button{min-height:60px}.toolbar{gap:6px}body[data-view=queue] .toolbar h1{display:none}.tabs button{flex-shrink:0}.secondary input{max-width:100%}}</style><?php ds19_style();?><style media="screen">
body,body.barista{--accent:#ffcb57;--ink:#152f28;--deep:#15372e}body.barista{--deep:#163448;--nav19:#122d41;--ink:#142f40;--accent:#88e3cd}
body>nav{padding:14px 3vw}nav a{font-size:14px;text-decoration:none}
main{width:min(94%,1620px);margin-top:21px}.toolbar h1,body[data-view=queue] .toolbar h1{display:block;font-size:clamp(24px,3vw,37px)}
.controls .btn,.controls input,.secondary details[open],.waiting,.tile,article:not(.primaryTicket){border:1px solid var(--edge19)}
.secondary{margin:9px 0 16px;gap:6px 22px;color:#415a51}.secondary summary{padding:7px 0}.tabs,.chef .tabs{margin:14px 0 18px;border-bottom:1px solid #d7d6cd;padding-bottom:10px;gap:3px}.tabs button{flex-shrink:0}
@media(max-width:640px){body .row.tabs{flex-wrap:wrap;gap:4px}body .row.tabs button{min-height:38px;padding:7px 9px;font-size:13px}body .controls .btn:nth-child(2){display:inline-flex;align-items:center}body .controls{flex-wrap:wrap}body .controls input{min-width:121px}}
#date{font:600 15px "DM Sans",system-ui;color:#637069;letter-spacing:0}
body #tiles.tiles{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:10px 0 16px}
#tiles .tile{display:flex;align-items:center;justify-content:space-between;gap:6px;padding:14px 18px;font-size:15px;border-radius:16px;font-weight:600;text-align:left;min-width:0;line-height:1.2}
#tiles .tile:first-child{background:var(--deep);color:white;border-color:transparent}#tiles b{font-size:clamp(24px,2vw,36px)}
#tiles button:hover{border-color:#ba7d14}
.waiting{background:white;padding:20px;border-radius:21px;min-width:0}.waiting .quiet{font-size:14px;margin:4px 0}
#body .primaryTicket{min-height:clamp(470px,65svh,860px)}
#body .emptyStation{min-height:clamp(325px,48svh,620px);align-items:flex-start;text-align:left;padding:clamp(26px,4vw,68px);background:var(--deep)}
#body .emptyStation:before{display:none}.still19{position:absolute;z-index:-2;inset:0 0 0 auto;object-fit:cover;width:60%;height:100%;mask-image:linear-gradient(to right,transparent,#000 62%)}
#body .emptyStation:after{content:'';position:absolute;inset:0;z-index:-1;background:linear-gradient(90deg,var(--deep) 20%,transparent 95%)}
#body .emptyStation h2{max-width:63%;font-size:clamp(34px,4.2vw,70px);margin:20px 0 10px}
#body .emptyStation p{max-width:55%;font-size:17px;color:#f1f5ed}
#body .emptyStation svg{width:58px;height:58px}
#body .primaryTicket .dish{grid-template-columns:auto auto minmax(0,1fr) auto}.primaryTicket .image19{width:clamp(66px,6vw,112px);height:clamp(66px,6vw,112px)}
.nextTicket .dish{grid-template-columns:auto auto 1fr}.nextTicket .image19{width:40px;height:40px;border-radius:10px}.nextTicket .dish small{grid-column:3}
.waiting .menu19{font-size:14px}.waiting .image19{width:44px;height:44px;border-radius:11px}
#filters19{align-items:center;gap:12px;margin:16px 0;flex-wrap:wrap}#filters19:not([hidden]){display:flex}#filters19 input{flex:1 1 220px;min-width:0}#filters19>*{border:1px solid var(--edge19);margin:0}
#filters19 output{font-size:14px;border:none}#body .history19[hidden]{display:none}
@media(max-width:820px){body #tiles.tiles{gap:7px;grid-template-columns:repeat(2,minmax(0,1fr))}#tiles .tile{font-size:13px;padding:9px 12px;border-radius:13px}main{margin-top:12px}.secondary{gap:2px 12px;margin:4px 0}.secondary summary{font-size:13px}.tabs,.chef .tabs{margin:9px 0;padding-bottom:7px}.toolbar h1,body[data-view=queue] .toolbar h1{font-size:25px}.controls input{min-width:0}#body .primaryTicket .dish{grid-template-columns:auto auto minmax(0,1fr);font-size:24px}#body .primaryTicket .dish small{grid-column:3}.primaryTicket .image19{width:57px;height:57px}.deck{grid-template-columns:minmax(0,1fr)}#body .emptyStation p{font-size:15px;max-width:78%}.still19{width:76%}#body .emptyStation{min-height:290px}#body .emptyStation h2{max-width:90%}#body .emptyStation:after{background:linear-gradient(90deg,var(--deep),#102a2570)}#filters19 input{flex-basis:100%}.waiting{padding:16px}}
</style><?php st26_css();?><style>
#section26{margin-right:auto;font-size:20px;letter-spacing:-.5px}.tabs button{background:white;border:1px solid var(--edge19)}#date,.secondary,body[data-view=settings] #tiles.tiles,body[data-view=settings] .toolbar,body[data-view=settings] #bestDay26,body[data-view=settings] .tabs{display:none}
body[data-view=settings] .secondary{display:grid;gap:14px;max-width:760px;margin:20px auto}
.secondary h2{font-size:28px;color:var(--ink);margin:0}.secondary>details,.secondary>a,.secondary>details[open],#batch,#report26,.stats26,#alerts26{padding:18px;background:white;border-radius:18px;border:1px solid var(--edge19);font-size:16px}
.secondary>a{display:flex;justify-content:space-between;text-decoration:none;font-weight:700}
.secondary summary,.secondary summary.btn{font-size:16px;display:list-item;padding:0;width:100%!important}.secondary details[open] summary{margin-bottom:15px}
.secondary .row{align-items:end}.secondary .row button,#sound,#batch summary{font-size:15px}
.secondary button,#report26 button{background:#e5eee9;border-radius:13px}#pushBtn{background:var(--deep);color:white}
.secondary small{display:block;margin-top:12px;line-height:1.6}.secondary input,.secondary select,#record input,#record select,#report26 input{border-radius:12px;width:100%;display:block;margin:6px 0 0;border:1px solid #d6ded7;min-width:0;max-width:100%;font-size:16px;height:47px;padding:9px}
#record,#report26{display:grid;grid-template-columns:minmax(0,2fr) minmax(100px,1fr) minmax(150px,1fr) auto;align-items:end;gap:14px}
#record label,#report26 label{display:block;font-weight:650;font-size:14px;min-width:0}
#record button,#report26 button{height:47px;border-radius:12px}
#batch{margin:16px 0}#batch summary{padding:0;font-weight:700;list-style:revert}#batch[open] summary{margin-bottom:5px}#batch p{font-size:14px;color:#54665f;margin:0}
#report26{grid-template-columns:minmax(0,1fr) minmax(0,1fr) auto auto}#report26 h3{grid-column:1/-1;margin:0}
#bell26{display:flex;align-items:center;gap:6px;padding:6px 10px;background:#ffffff18;color:white;min-height:39px}#bell26 b{font-size:13px;color:var(--accent)}#bell26 b:empty{display:none}
#alerts26{margin:12px auto;max-width:760px}#alerts26 p{border-bottom:1px solid #ebeae1;padding:12px 0;margin:0}#history:empty:before{content:"No new notifications since opening this screen."}
#bestDay26{display:flex;gap:12px;align-items:center;text-decoration:none;background:white;border:1px solid var(--edge19);border-radius:17px;padding:10px 15px;margin-bottom:14px}
#bestDay26 b{display:block}#bestDay26>strong{margin-left:auto;white-space:nowrap;font-size:14px}#bestDay26 .image19{height:50px;width:50px;border-radius:12px}
.toolbar .controls{display:grid;grid-template-columns:auto auto minmax(0,1fr);align-items:center;width:auto}
.toolbar .controls input{max-width:180px;margin:0}.controls .btn[aria-current=page]{color:white;background:var(--deep)}
body .dock26{background:var(--deep)}body .dock26 button{min-height:48px;font-size:12px}
body .tabs{margin-bottom:14px}.tabs button{padding:7px 12px;min-height:36px}
body .stats26{margin:16px 0}.stats26 h2{font-size:21px}.stats26 table{font-size:15px}
.stats26 td{font-variant-numeric:tabular-nums}.stats26 tr:last-child td{border-bottom:none}
@media(max-width:720px){
 #record,#report26{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
 #record label:first-of-type,#record button{grid-column:1/-1}
 #report26 button,#record button{font-size:15px}#batch,#report26,.stats26{padding:15px}
 .stats26 table,.stats26 tbody{display:block}.stats26 tr:first-child{display:none}
 .stats26 tr:not(:first-child){display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:3px;border-top:1px solid #e3e8e5;padding:13px 0;align-items:start}
 .stats26 td{display:block;border:0;text-align:left;padding:2px;font-size:16px;font-weight:700}
 .stats26 td:first-child{grid-column:1/-1;margin-bottom:7px}.stats26 td:not(:first-child):before{content:attr(data-col);display:block;color:#54665f;font-size:12px;font-weight:500;line-height:1.3;margin-bottom:6px}
 .stats26 td input{max-width:100%;border-radius:8px;min-height:36px;padding:5px}
 .toolbar .controls{width:100%;gap:5px}.toolbar .controls .btn,.toolbar .controls input{height:42px;min-width:0;padding:9px 12px;font-size:14px}.toolbar .controls input{max-width:100%;width:100%}
 body>nav{gap:8px;padding:11px 4%}body>nav b{font-size:15px}body>nav a{display:none}body>nav #status{font-size:12px}
 .secondary .row{display:grid;grid-template-columns:1fr 1fr;gap:10px}.secondary label,.secondary .row select,.secondary #pushBtn,.secondary #testPhone{grid-column:1/-1}.secondary button{font-size:14px}
 #bestDay26{font-size:14px;padding:10px;gap:9px}#bestDay26>strong{font-size:12px}
}
@media print{.dock26,#bestDay26,#bell26{display:none!important}}
</style></head><body class="<?=$chef?'chef':''?> <?=$bar?'barista':''?>">
<nav><b>1904 Café · <?=$bar?'Barista':'Kitchen'?></b><span id="status" role="status">Live orders</span><button id="bell26" aria-label="Order notifications" aria-expanded="false"><svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2"><path d="M5 10a7 7 0 1 1 14 0v4l2 4H3l2-4zM10 20q2 4 4 0"/></svg><b></b></button><a href="<?=esc_url(wp_logout_url(home_url('/')))?>">Sign out</a></nav>
<div id="notice" hidden role="status"><span id="msg"></span><button id="open">View orders</button><button id="dismiss">Dismiss</button></div>
<main><div class="toolbar"><h1><?=esc_html(cafe1904_service_roles()[$role])?></h1><div class="row controls"><a class="btn" href="/" <?=$day===$today?'aria-current="page"':''?>>Today</a><a class="btn" <?=$day===tx1904_presets()['yesterday'][1]?'aria-current="page"':''?> href="/?day=<?=esc_attr(tx1904_presets()['yesterday'][1])?>">Yesterday</a><input aria-label="Kitchen date" type="date" id="day" max="<?=$today?>" value="<?=$day?>"></div></div>
<section id="alerts26" hidden><div class="pair"><h3 id="alerts">Order notifications</h3><button id="close26">Close</button></div><div id="history"></div></section>
<div class="secondary"><h2>Settings</h2><a href="/?tab=preferences">My profile &amp; password <span>→</span></a>
<details open><summary>Ringtone &amp; phone alerts</summary><div class="row"><button id="sound" aria-pressed="false">Enable sound</button><select id="tone" aria-label="Ringtone"><option value="alarm">Kitchen alarm</option><option value="pulse">Double pulse</option><option value="bell">Service bell</option></select><button id="previewTone">Play tone</button><button id="pushBtn">Enable phone alerts</button><button id="testPhone" hidden>Test phone delivery</button></div><small id="pushStatus" role="status">Ringtones play while this screen is open. Allow phone alerts for the notification tray. On iPhone, open from the Home Screen.</small></details>
<?php if($role==='c1904_chef'): ?>
<?php if(isset($_GET['c1904_msg'])&&is_string($_GET['c1904_msg'])): ?><p role="status" style="padding:12px;background:#fff;border-radius:12px"><?=esc_html(rawurldecode(wp_unslash($_GET['c1904_msg'])))?></p><?php endif; ?>
<details style="margin:14px 0" <?=isset($_GET['c1904_err'])?'open':''?>>
<summary class="btn" style="width:fit-content">+ Add Chef</summary>
<form method="post" action="<?=esc_url(home_url('/'))?>" style="padding:16px 0">
<?=c1904_s_nonce('invite_cafe_chef')?>
<p>Invite a new Café Chef. They’ll receive a link to set their own password.</p>
<div class="row"><label>Full name<input name="name" required maxlength="100" autocomplete="off"></label>
<label>Email address<input type="email" name="email" required maxlength="100" autocomplete="off"></label>
<button class="gold" type="submit">Invite Chef</button></div></form></details>
<?php endif; ?>
<a href="<?=esc_url(wp_logout_url(home_url('/')))?>">Sign out →</a></div>
<h2 id="date"></h2><div class="tiles" id="tiles"></div><a id="bestDay26" href="/?tab=demand&amp;date=<?=$day?>"></a>
<div class="row tabs"><strong id="section26">Live queue</strong><?php if(!$bar): ?><button data-view="pastries">Pastries</button><?php endif;?><?php if(!$chef): ?><button data-view="staff">Kitchen staff</button><?php endif; ?></div><div id="filters19" hidden><input type="search" id="find19" aria-label="Find an order" placeholder="Search customer, item, waiter or receipt"><select id="state19" aria-label="Order status"><option value="">All orders</option><option value="open">In queue</option><option value="done">Fulfilled</option><option value="online">Online</option><option value="chowdeck">Chowdeck</option></select><output id="results19"></output></div><div id="production" hidden>
<?php if(isset($_GET['batch']))echo '<p role="status">'.($_GET['batch']==='saved'?'Batch recorded.':'Batch not added. Check the time, quantity and existing entries.').'</p>'; if(!$bar)k1904_batch_form($day);else echo '<div id="batch" hidden><form id="record"></form></div>'; ?>
<section id="report26"><h3>Report hours · Lagos</h3><label>From<input type="time" id="from" value="00:00"></label><label>Through<input type="time" id="through" value="23:59"></label><button id="fullDay">Full day</button><button onclick="window.print()">Print</button></section></div><div id="body"></div>
<div class="dock26" role="navigation" aria-label="Station">
<button data-view="queue"><?=ds19_icon('kitchen')?>Queue</button>
<button data-view="orders"><?=ds19_icon('list')?>Orders</button>
<a href="/?tab=demand&amp;date=<?=$day?>"><?=ds19_icon('pnl')?>Demand</a>
<button data-view="summary"><?=ds19_icon('revenue')?>Summary</button>
<button data-view="settings"><?=ds19_icon('settings')?>Settings</button></div>
</main><script>
let data=<?=wp_json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP)?>,live=<?=wp_json_encode($live)?>,view=<?=($tab==='station_settings'||isset($_GET['c1904_msg']))?"'settings'":'null'?>||<?=isset($_GET['batch'])?"'pastries'":($day===$today?"'queue'":"'orders'")?>;
const token=<?=wp_json_encode(wp_create_nonce('k1904_live'))?>,el=id=>document.getElementById(id),labels={fresh:document.body.classList.contains('barista')?'Drinks':'Made to order',ready:'Ready-made',unknown:'Unclassified'};
const node=(tag,text='',cls='')=>{const n=document.createElement(tag);n.textContent=text;n.className=cls;return n}; 
const photos19=<?=wp_json_encode(ds19_photos(),JSON_HEX_TAG|JSON_HEX_AMP)?>;
function photo19(id){
 const box=node('span','','image19');box.setAttribute('aria-hidden','true');
 if(photos19[id]){const img=node('img');img.alt='';img.loading='lazy';img.decoding='async';img.onerror=()=>img.remove();img.src=photos19[id];box.append(img)}
 return box
}
function meal19(l){
 const r=node('div','','menu19'),n=node('span',l.name);
 const note=[l.service,l.type==='ready'?'Ready-made':''].filter(Boolean).join(' · ');
 if(note)n.append(node('small',note));
 r.append(photo19(l.id),n,node('b','× '+l.qty));return r
}
function filter19(){
 const term=el('find19').value.trim().toLowerCase(),state=el('state19').value;
 let count=0;
 for(const c of document.querySelectorAll('#body .history19')){
 c.hidden=!(c.textContent.toLowerCase().includes(term)&&(!state||c.dataset.state===state||c.dataset.source===state));
 if(!c.hidden)count++
 }
 el('results19').textContent=count+' of '+data.orders.length+' orders'
}
el('find19').oninput=filter19;el('state19').onchange=filter19;

function pair(parent,a,b){let r=node('div','','pair line');r.append(node('span',a),node('b',b));parent.append(r)}
function performanceTable(body){
    const start=el('from').value||'00:00',end=el('through').value||'23:59';
    if(start>end){body.append(node('p','Choose a start time before the end time.'));return}
    const rows=new Map(),events=[];
    function entry(id,name){
        if(!rows.has(id))rows.set(id,{name,made:0,sold:0});
        return rows.get(id);
    }
    for(const [id,name] of Object.entries(data.pastries))entry(+id,name);
    for(const b of data.batches){
        const item=entry(b.id,b.name);
        if(b.time<start||b.time>end)continue;
        item.made+=b.qty;
        events.push([b.time,b.name,'Made '+b.qty+(b.no?' · batch '+b.no:'')+' · '+b.by]);
    }
    for(const o of data.orders){
        if(o.at<start||o.at>end)continue;
        for(const l of o.lines)if(rows.has(l.id)){
            rows.get(l.id).sold+=l.qty;
            events.push([o.at,l.name,'Sold '+l.qty+' · '+o.ref]);
        }
    }
    const wrap=node('div');wrap.id='performance';
wrap.className='stats26';wrap.append(node('h2','Pastry production'));    const table=node('table'),header=node('tr');
    for(const t of ['Pastry','Made','Sold','Made − sold','Sold / made'])header.append(node('th',t));
    table.append(header);
    let made=0,sold=0;
    function row(name,m,s){
        const tr=node('tr');
        for(const n of [name,m,s,m-s,m?Math.round(s/m*100)+'%':'—'])tr.append(node('td',String(n)));
        table.append(tr);
    }
    for(const r of rows.values()){row(r.name,r.made,r.sold);made+=r.made;sold+=r.sold}
    row('Total',made,sold);wrap.append(table); table.querySelectorAll('tr').forEach(tr=>[...tr.cells].forEach((td,i)=>td.dataset.col=['','Made','Sold','Net','Sold %'][i]));
    body.append(wrap,node('p','Lagos time · Sales include all paid orders in this period. Carryover stock can push sales above production. The difference is not stock on hand.','fine'),node('h3','Production and sales log'));
    if(!events.length)body.append(node('p','No batches or sales in this period.'));
    for(const [t,n,v] of events.sort((a,b)=>b[0].localeCompare(a[0])))pair(body,t+' · '+n,v);
}
for(const id of ['from','through'])el(id).onchange=()=>render();
el('fullDay').onclick=()=>{el('from').value='00:00';el('through').value='23:59';render()};
let saving=false;
const countDraft={};
async function sendKitchen(kind,sig,btn,fields={}){
 if(saving)return;
 saving=true;btn.disabled=true;
 try{
 const r=await fetch('/',{method:'POST',headers:{'X-Kitchen':token},body:new URLSearchParams({kq19:kind,sig,...fields})});
 if(!r.ok)throw Error();
 const result=await r.json();
 if(!result.ok)alert('This ticket or stock count changed. Check the refreshed screen.');
 else if(kind==='count'){for(const k in countDraft)delete countDraft[k];el('saved').textContent='Closing count saved.'}
 syncAt=0;
 }catch{alert('Not confirmed. Check the queue or stock count before retrying.')}
 finally{saving=false;btn.disabled=false;poll()}
}
function elapsed(){
 for(const badge of document.querySelectorAll('[data-tick]')){
 const s=Math.max(0,Math.floor(Date.now()/1000)-Number(badge.dataset.tick));
 badge.textContent=(s>3599?Math.floor(s/3600)+'h ':'')+String(Math.floor(s/60)%60).padStart(2,'0')+':'+String(s%60).padStart(2,'0');
 badge.closest('article').classList.toggle('late',s>=600);
 }
}
setInterval(elapsed,1000);
function board(body){
 const q=data.queue,done=data.done,bar=document.body.classList.contains('barista');
 const deck=node('div','','deck'),rail=node('aside','','waiting'),now=node('div','','now');
 const stats=node('div','','pair');stats.append(node('strong','Up next'),node('b',Math.max(0,q.length-1),'count'));rail.append(stats);
 if(q.length<2)rail.append(node('p','No other tickets waiting.','quiet'));
 if(!q.length){
 const empty=node('article','','emptyStation');
 empty.innerHTML='<svg width="100" height="100" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"><circle cx="50" cy="50" r="40"/><path d="M31 50l13 13 26-28"/></svg>';
 const img=node('img','','still19');img.alt='';img.onerror=()=>img.remove();img.src=photos19[bar?3:32];empty.prepend(img); empty.append(node('h2',data.day===live.today?'All caught up':'No open tickets'),node('p',data.day===live.today?'New '+(bar?'drink':'food')+' tickets will appear here.':'Select Today to return to live service.'));
 now.append(empty);
 }
 q.forEach((o,i)=>{
 const card=node('article','',i?'nextTicket':'primaryTicket');
 const line=node('div','','pair ticketTop');
 line.append(node('span',i?'#'+(i+1)+'   ·   '+o.ref+(o.via?' · '+o.via:''):bar?'Prepare drinks':'Prepare now','stationLabel'));
 const clock=node('b',o.at,'waitTime');if(o.epoch)clock.dataset.tick=o.epoch;line.append(clock);card.append(line);
 if(!i){
 const identity=node('div','','identity');
 identity.append(node('strong',o.ref),node('h2',o.name),node('div',[o.at,o.via,o.server?'Waiter · '+o.server:''].filter(Boolean).join('   /   '),'when'));
 card.append(identity);
 }else card.append(node('h3',o.name));
 const lines=node('div','','ticketLines');
 for(const l of o.lines){
 const row=node('div','','dish');
 row.append(photo19(l.id),node('b',l.qty+'×','mult'),node('span',l.name),node('small',l.service));lines.append(row)
 }
 card.append(lines);
 if(o.note&&!o.note.startsWith('Quick cash '))card.append(node('p',o.note,'instructions'));
 if(!i&&data.day===live.today){
 const b=node('button','✓  Fulfilled','gold');b.onclick=()=>sendKitchen('finish',o.sig,b);card.append(b)
 }
 (i?rail:now).append(card)
 });
 const log=node('details');log.append(node('summary','Fulfilled · '+done.length));
for(const d of [...done].sort((a,b)=>b.at.localeCompare(a.at))){
 const block=node('section');block.append(node('strong',d.ref),node('small',' · '+d.by+' · '+d.at.slice(11,16)));
 for(const item of d.items)block.append(meal19({...item,id:item.id||data.orders.find(o=>o.ref===d.ref)?.lines.find(l=>l.name===item.name)?.id}));
 log.append(block)
}
 rail.append(log);deck.append(now,rail);body.append(deck);elapsed();
}
function stockBoard(body){
 const panel=node('article'),table=node('table'),h=node('tr'),wrap=node('div');
 const manager=!document.body.classList.contains('chef')&&data.day===live.today;
 panel.append(node('h2','Counter stock · full day'),node('p','Yesterday’s count + batches made − paid units sold. A dash means no opening count was recorded. Check negative balances.','fine'));
 for(const label of ['Pastry','Opening','Expected','Counted','Difference'])h.append(node('th',label));
 table.append(h);
 const fields={};
 for(const [id,expected] of Object.entries(data.stock)){
 const tr=node('tr'),v=data.counts?.qty?.[id],cell=node('td'),diff=node('td',v==null?'—':String(v-expected));
 for(const value of [data.pastries[id],data.opening[id]??'—',expected])tr.append(node('td',String(value)));
 if(manager){
 const input=node('input');input.type='number';input.min=0;input.max=99999;input.required=true;input.value=countDraft[id]??v??'';input.setAttribute('aria-label','Counted '+data.pastries[id]);input.style.cssText='width:86px;background:#f6f4ee;border:1px solid #ccd8cb';
 input.oninput=()=>{countDraft[id]=input.value;diff.textContent=input.value===''?'—':String(+input.value-expected)};if(id in countDraft)input.oninput();
 fields['qty['+id+']']=input;cell.append(input);
 }else cell.textContent=v??'—';
 tr.append(cell,diff);table.append(tr)
 }
 panel.classList.add('stats26');table.querySelectorAll('tr').forEach(tr=>[...tr.cells].forEach((td,i)=>td.dataset.col=['','Opening','Expected','Counted','Variance'][i]));wrap.style.overflowX='auto';wrap.append(table);panel.append(wrap);
 if(data.counts?.at)panel.append(node('p','Last count · '+data.counts.by+' · '+data.counts.at));
 if(manager){
 const b=node('button','Save closing count','gold');
 b.onclick=()=>{const vals={};for(const [k,input] of Object.entries(fields)){if(!input.reportValidity())return;vals[k]=input.value}sendKitchen('count',data.stockRev,b,vals)};
 panel.append(b)
 }
 body.append(panel)
}

function render(){
    document.body.dataset.view=view;el('section26').textContent=({queue:'Live queue',orders:'Order history',summary:'Day summary',pastries:'Production',staff:'Team'})[view]||'';
el('filters19').hidden=view!=='orders';    el('production').hidden=!['pastries','summary'].includes(view);el('batch').hidden=view!=='pastries';
    el('date').textContent=new Date(data.day+'T12:00:00').toLocaleDateString('en-GB',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
    el('tiles').replaceChildren();
const bar19=document.body.classList.contains('barista'); 
const sums=new Map();
for(const order of data.orders)for(const line of order.lines)if(line.type==='fresh')sums.set(line.id,{...line,qty:(sums.get(line.id)?.qty||0)+line.qty});
const ranked=[...sums.values()].sort((a,b)=>b.qty-a.qty||a.name.localeCompare(b.name)),best=ranked[0],hero=el('bestDay26'),info=node('span');
hero.replaceChildren();if(best)hero.append(photo19(best.id));
info.append(node('small',best?(bar19?'Top drink':'Top meal')+(data.day===live.today?' today':''):'Product demand'),node('b',best?best.name+' · '+best.qty+' sold'+(ranked[1]?.qty===best.qty?' · Tied':''):'See most ordered '+(bar19?'drinks':'meals')));
hero.append(info,node('strong','Rankings →'));
 for(const [label,value,target] of [['In queue',data.queue.length,'queue'],['Fulfilled',data.done.length,'orders'],['Paid orders',data.orders.length,'orders'],[bar19?'Drinks sold':'Items sold',data.fresh+data.ready+data.unknown,'summary']]){
const tile=node('button',label,'tile');tile.append(node('b',value));tile.onclick=()=>{view=target;el('find19').value='';el('state19').value=label==='Fulfilled'?'done':'';render()};el('tiles').append(tile);
    }
    document.querySelectorAll('button[data-view]').forEach(b=>b.setAttribute('aria-pressed',String(view===b.dataset.view)));
    const body=el('body');body.replaceChildren();
    const grid=node('div','','grid');
    if(view==='settings')return;if(view==='queue'){board(body);return}if(view==='pastries'){performanceTable(body);stockBoard(body);return}
    if(view==='staff'){
        if(!data.staff.length)body.append(node('p','No workers assigned. HR can select workers in Clock-in list → Kitchen staff assignments.'));
        for(const p of data.staff){
            const card=node('article');card.append(node('h3',p.name),node('p',p.job||'Kitchen'),node('footer',p.times||'No clock records for this date'));grid.append(card);
        }
    }else if(view==='summary'){
        const start=el('from').value||'00:00',end=el('through').value||'23:59';
        if(start>end){body.append(node('p','Choose a start time before the end time.'));return}
        const sales=data.orders.filter(o=>o.at>=start&&o.at<=end),online=sales.filter(o=>o.via==='online').length,chowdeck=sales.filter(o=>o.via==='chowdeck').length;
        body.append(node('h2',start==='00:00'&&end==='23:59'?(data.day===live.today?'Day summary so far':'End-of-day summary'):'Sales · '+start+' – '+end),node('p',(sales.length-online-chowdeck)+' counter orders · '+online+' online orders · '+chowdeck+' Chowdeck orders'));
        for(const [type,label] of Object.entries(labels)){
            if(type==='unknown'&&!data.unknown)continue;
            const card=node('article'),counts=new Map();
            for(const o of sales)for(const l of o.lines)if(l.type===type)counts.set(l.name,(counts.get(l.name)||0)+l.qty);
            card.append(node('h3',label+' · '+[...counts.values()].reduce((a,b)=>a+b,0)));
            for(const [name,n] of [...counts].sort((a,b)=>b[1]-a[1]))pair(card,name,n);
            if(!counts.size)card.append(node('p','No items'));grid.append(card);
        }
        body.append(node('aside','Quantities sold, grouped by the current menu settings. These totals do not measure kitchen production or stock.','fine'));
    }else{
grid.classList.add('photoGrid');const done19=new Map(data.done.map(d=>[d.ref,d])),queue19=new Set(data.queue.map(o=>o.id));
        if(!data.orders.length)body.append(node('p','No paid orders for this day.'));
for(const o of [...data.orders].sort((a,b)=>b.id-a.id)){
 const card=node('article','','history19'), completed=done19.get(o.ref),waiting=queue19.has(o.id),top=node('div','','pair');
 card.dataset.state=completed?'done':waiting?'open':'paid';card.dataset.source=o.via;
 top.append(node('small',o.ref+' · '+o.time),node('span',completed?'Fulfilled':waiting?'In queue':o.stage||'Paid',waiting?'pill19 open19':'pill19'));
 card.append(top,node('h3',o.name));
for(const l of o.lines)card.append(meal19(l));

card.append(node('footer',[({online:'Online',chowdeck:'Chowdeck'})[o.via]||'Counter',o.server,completed?completed.by+' · '+completed.at.slice(11,16):''].filter(Boolean).join(' · ')));grid.append(card);
        }
    }
    body.append(grid);if(view==='orders')filter19();
}
let audio=null,unread=0,timer,busy=false,syncAt=Date.now();
el('day').onchange=e=>{if(e.target.value&&e.target.validity.valid){const path='/?day='+e.target.value;if(location.protocol==='about:')parent.postMessage({path},'*');else location.href=path}};
document.querySelectorAll('button[data-view]').forEach(b=>b.onclick=()=>{if(b.dataset.view==='orders')el('state19').value='';view=b.dataset.view;render();window.scrollTo(0,0)});
el('record').onsubmit=async e=>{
    e.preventDefault();
    const f=e.currentTarget,b=f.querySelector('button');
    if(b.disabled)return;
    b.disabled=true;el('saved').textContent='Saving…';
    try{
        const r=await fetch(location.href,{method:'POST',body:new FormData(f),headers:{'X-Kitchen-Batch':'1'}});
        const result=await r.json();
        data.batches=result.batches;syncAt=0;
        f.elements.batch_key.value=result.key;f.elements.k_batch_token.value=result.nonce;
        if(result.ok){f.elements.made.value='';f.elements.batch_time.value='';f.elements.batch_no.value=''}
        el('saved').textContent=result.ok?'Batch recorded.':(result.error||'Batch not added. Check the time, quantity and existing entries.');
        render();
    }catch{el('saved').textContent='Save not confirmed. Check the log before retrying.'}
    finally{b.disabled=false;poll()}
};
const choice=el('tone'),pushBtn=el('pushBtn'),pushStatus=el('pushStatus');
try{choice.value=localStorage.getItem('1904-station-tone')||'alarm'}catch{}
function chime(){
 if(!audio)return;
 audio.resume().catch(()=>{});
 const tune=choice.value==='bell'?[784,988,1175,1568]:choice.value==='pulse'?[700,700,1100,1100,700,1100]:[960,1280,960,1280,960,1280];
 tune.forEach((f,i)=>{
 const tone=audio.createOscillator(),gain=audio.createGain(),t=audio.currentTime+i*.32;
 tone.type=choice.value==='alarm'?'square':choice.value==='bell'?'sine':'triangle';tone.frequency.value=f;
 gain.gain.setValueAtTime(.001,t);gain.gain.linearRampToValueAtTime(choice.value==='alarm'?.24:.48,t+.015);
 gain.gain.setValueAtTime(choice.value==='alarm'?.24:.48,t+.18);gain.gain.exponentialRampToValueAtTime(.001,t+(choice.value==='bell'?.65:.28));
 tone.connect(gain).connect(audio.destination);tone.start(t);tone.stop(t+.68)
 });
}
el('sound').onclick=async()=>{
 if(audio&&audio.state==='running'){await audio.close();audio=null}
 else{try{audio=audio||new AudioContext();await audio.resume();chime()}catch{audio=null;pushStatus.textContent='Sound unavailable on this device.'}}
 try{localStorage.setItem('station26-sound',audio?'on':'off')}catch{}
 el('sound').textContent=audio?'Sound on':'Enable sound';el('sound').setAttribute('aria-pressed',String(!!audio));
};
try{if(localStorage.getItem('station26-sound')==='on'){
 const wake=async e=>{if(e.target.closest('#sound,#previewTone,#tone')||audio)return;try{audio=new AudioContext();await audio.resume();el('sound').textContent='Sound on';el('sound').setAttribute('aria-pressed','true')}catch{audio=null}};
 document.addEventListener('pointerdown',wake,{once:true})
 }}catch{}
choice.onchange=()=>{try{localStorage.setItem('1904-station-tone',choice.value)}catch{};if(audio)chime();else el('sound').click()};
el('previewTone').onclick=()=>audio?chime():el('sound').click();
const applicationKey=<?=wp_json_encode(kb19_keys()['public']??'')?>;
async function enroll(sub,off){
 const r=await fetch('/?kb19push='+(off?'off':'on'),{method:'POST',headers:{'X-Kitchen':token},body:new URLSearchParams({endpoint:sub.endpoint})});
 if(!r.ok||await r.json()!==true)throw Error();
 el('testPhone').hidden=off;
 pushBtn.textContent=off?'Enable phone alerts':'Disable phone alerts';
 try{localStorage.setItem('station26-push',off?'off':'on')}catch{};pushStatus.textContent=off?'Phone alerts off.':'Phone alerts on. Your phone controls background sound.';
}
if(location.protocol!=='about:'&&applicationKey&&'PushManager' in window&&'serviceWorker' in navigator&&'Notification' in window){
 navigator.serviceWorker.addEventListener('message',e=>{if(e.data==='station19'){view='queue';render();poll()}});
 navigator.serviceWorker.ready.then(async reg=>{const sub=await reg.pushManager.getSubscription();if(sub&&Notification.permission==='granted')await enroll(sub,false)}).catch(()=>{pushStatus.textContent='Tap to reconnect phone alerts.'});
 el('testPhone').onclick=async()=>{
 const test=el('testPhone');test.disabled=true;
 try{
 const reg=await navigator.serviceWorker.ready,sub=await reg.pushManager.getSubscription();
 if(!sub)throw Error();
 const r=await fetch('/?kb19push=test',{method:'POST',headers:{'X-Kitchen':token},body:new URLSearchParams({endpoint:sub.endpoint})});
 if(r.status===429){pushStatus.textContent='Wait 20 seconds before retesting.';return}
 const result=await r.json();
 pushStatus.textContent=result.accepted?'Push service accepted the test. Check your notification tray.':'Delivery not confirmed. Reconnect alerts and check device permissions.';
 }catch{pushStatus.textContent='Reconnect phone alerts and test again.'}finally{test.disabled=false}
 };
 pushBtn.onclick=async()=>{
 pushBtn.disabled=true;
 try{
 if(!pushBtn.textContent.startsWith('Disable')&&await Notification.requestPermission()!=='granted'){pushStatus.textContent='Allow notifications in your device settings.';return}
 const reg=await Promise.race([navigator.serviceWorker.ready,new Promise((_,reject)=>setTimeout(reject,10000))]);let sub=await reg.pushManager.getSubscription();
 if(sub&&pushBtn.textContent.startsWith('Disable')){await enroll(sub,true);await sub.unsubscribe();return}
 const key=Uint8Array.from(atob(applicationKey.replace(/-/g,'+').replace(/_/g,'/')+'='),c=>c.charCodeAt(0));
 sub=sub||await reg.pushManager.subscribe({applicationServerKey:key,userVisibleOnly:true});
 await enroll(sub,false)
 }catch{pushStatus.textContent='Could not register. Install the app and check notification permissions.'}
 finally{pushBtn.disabled=false}
 }
}else{pushBtn.disabled=true;pushStatus.textContent='Phone alerts require a supported browser. On iPhone, open from the Home Screen.'}
el('bell26').onclick=()=>{
 const panel=el('alerts26');panel.hidden=!panel.hidden;el('bell26').setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)dismiss()
};el('close26').onclick=()=>el('bell26').click();
function dismiss(){el('bell26').querySelector('b').textContent='';unread=0;el('notice').hidden=true;document.title=document.body.classList.contains('barista')?'Barista · 1904 Café':'Kitchen · 1904 Café'}
el('dismiss').onclick=dismiss;
el('open').onclick=()=>{if(data.day!==live.today){location.href='/';return}dismiss();view='queue';render();window.scrollTo(0,0)};
async function poll(){if(location.protocol==='about:'){el('status').textContent='Preview';return}
    if(busy)return;
    clearTimeout(timer);if(document.hidden&&pushBtn.textContent.startsWith('Disable'))return;busy=true;
    const ctrl=new AbortController(),limit=setTimeout(()=>ctrl.abort(),12000);
    try{
        const res=await fetch('/?k_live=1&v='+live.version+(Date.now()-syncAt>60000?'&sync=1':''),{headers:{'X-Kitchen':token},cache:'no-store',signal:ctrl.signal});
        if(!res.ok)throw Error();
        const next=await res.json();
        if(next.today!==live.today){location.href='/';return}
        const ids=new Set(live.ids),added=next.data?next.data.queue.filter(o=>!ids.has(o.id)):[];
        const edits=next.data?next.data.queue.filter(o=>ids.has(o.id)&&next.edits?.[o.id]&&next.edits[o.id]!==live.edits?.[o.id]):[];
        if(next.data){
            if(data.day===live.today&&(next.version!==live.version||JSON.stringify(next.data)!==JSON.stringify(data))){data=next.data;render()}
            syncAt=Date.now();
        }
        if(added.length){
            unread+=added.length;
            for(const o of added.reverse())el('history').prepend(node('p',[o.at,o.via,o.ref,o.lines.map(l=>l.qty+' × '+l.name).join(', ')].filter(Boolean).join(' · ')));
            el('alerts').textContent='Order notifications ('+el('history').childElementCount+')';
            el('msg').textContent=unread+' new paid '+(unread===1?'order':'orders')+' · '+added.at(-1).ref;
            el('bell26').querySelector('b').textContent=String(unread||'•');el('notice').hidden=false;document.title='('+unread+') New orders · Kitchen';
            if(audio)chime();
            if(data.day===live.today&&view==='queue'&&!saving){window.scrollTo(0,0);}
        }
        if(edits.length){
            const refs=edits.map(o=>o.ref).join(', ');
            for(const o of edits)el('history').prepend(node('p','Corrected · '+o.ref+' · '+o.lines.map(l=>l.qty+' × '+l.name+(l.service?' · '+l.service:'')).join(', ')));
            el('alerts').textContent='Order notifications ('+el('history').childElementCount+')';
            el('msg').textContent=(unread?unread+' new · ':'')+'Order corrected · '+refs+' · Check the updated ticket';
            el('bell26').querySelector('b').textContent=String(unread||'•');el('notice').hidden=false;document.title='Order corrected · Kitchen';
            if(audio&&!added.length)chime();
        }
        live={today:next.today,ids:next.ids,version:next.version,edits:next.edits};el('status').classList.remove('stale');el('status').textContent='Live orders';
    }catch{el('status').classList.add('stale');el('status').textContent='Offline or signed out · retrying'}
    finally{clearTimeout(limit);busy=false;timer=setTimeout(poll,document.hidden?30000:4000)}
}
document.addEventListener('visibilitychange',()=>{if(!document.hidden)poll()});
render();if(location.protocol==='about:')el('status').textContent='Preview';else timer=setTimeout(poll,5000);
(function(){
 const box=document.getElementById('editlist');if(!box)return;
 function draw(){
  box.textContent='';
  const msg=node('p','','fine');msg.id='editmsg';
  if(!data.batches.length){box.append(node('p','No batches recorded for this day.'));return}
  for(const b of data.batches){
   const f=document.createElement('div');f.className='row';f.style.cssText='padding:8px 0;border-bottom:1px solid #eee';
   const t=node('strong',b.name+' · '+b.by);t.style.minWidth='170px';
   const no=document.createElement('select');
   no.append(new Option(b.no?'Batch':'No batch no.', b.no?String(b.no):'0'));no.innerHTML='';
   if(!b.no)no.append(new Option('No batch no.','0'));
   for(let i=1;i<=8;i++)no.append(new Option('Batch '+i,String(i)));
   no.value=String(b.no||0);
   const q=document.createElement('input');q.type='number';q.min=1;q.max=9999;q.step=1;q.value=b.qty;q.style.width='80px';
   const tm=document.createElement('input');tm.type='time';tm.value=b.time;
   const sv=node('button','Save change');sv.type='button';sv.className='gold';
   const del=node('button','Delete');del.type='button';
   async function send(act){
    msg.textContent='Saving…';
    try{
     const r=await fetch(location.href,{method:'POST',headers:{'X-Kitchen-Batch':'1'},body:new URLSearchParams({batch_edit:'1',nonce:data.editNonce,batch_day:data.day,key:b.key,act,made:q.value,batch_time:tm.value,batch_no:no.value})});
     const res=await r.json();
     if(res.batches){data.batches=res.batches;syncAt=0;render()}
     document.getElementById('editmsg').textContent=res.ok?(act==='delete'?'Batch deleted.':'Batch updated.'):(res.error||'Not saved.');
    }catch{msg.textContent='Not confirmed. Reload and check the list.'}
   }
   sv.onclick=()=>send('save');
   del.onclick=()=>{if(confirm('Delete this batch of '+b.name+'? Its quantity is removed from stock.'))send('delete')};
   f.append(t,no,q,tm,sv,del);box.append(f);
  }
  box.append(msg);
 }
 const r0=render;render=function(){r0.apply(this,arguments);draw()};
 draw();
})();
</script></body></html>
<?php exit;
},-210);
