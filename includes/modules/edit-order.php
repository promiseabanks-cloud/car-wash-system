<?php
defined('ABSPATH')||exit;
function oc1904_allowed(){
    return function_exists('c1904_is_staff_site') && c1904_is_staff_site() && is_user_logged_in()
        && (audit1904_senior() || audit1904_operator());
}
function oc1904_ok($o){
    return $o && !str_starts_with((string)($o->void_reason??''),'Partial refund · Original ') && $o->source==='COUNTER' && $o->status==='OK' && !$o->wallet_tx_id && !$o->pay_ref &&
        in_array($o->payment_method,['CASH','TRANSFER','POS'],true);
}
function oc1904_names($id){
    return ['cafe1904_waiter_order_'.$id,'dining1904_'.$id,'oc1904_log_'.$id,'oc1904_rev_'.$id];
}
function oc1904_state($o,$wait,$take){
    $all=c1904_cafe_lines($o);$fee=0;
    foreach($all as $l)if(function_exists('c1904_takeout_is_fee')&&c1904_takeout_is_fee($l))$fee+=(int)$l['line'];
    $all=array_values(array_filter($all,fn($l)=>!(function_exists('c1904_takeout_is_fee')&&c1904_takeout_is_fee($l))));
    return ['items'=>$all,'fee'=>$fee,'amount'=>(int)$o->amount,'customer_name'=>$o->customer_name,'note'=>$o->note,'payment'=>$o->payment_method,'waiter'=>$wait,'take'=>$take];
}
function oc1904_token($id,$state,$rev){
    return 'oc1904_'.$id.'_'.hash('sha256',wp_json_encode([$state,$rev]));
}
function oc1904_save($id,$p){
    global $wpdb;
    if(!oc1904_allowed()||!$id)return false;
    $reason=trim(sanitize_text_field($p['reason']??''));
    $note=sanitize_text_field($p['remark']??'');
    $name=sanitize_text_field($p['guest']??'');
    if(!$reason||mb_strlen($reason)>200||mb_strlen($name)>120||mb_strlen($note)>200||empty($p['qty'])||!is_array($p['qty'])||count($p['qty'])>200||!isset($p['server'],$p['total'],$p['token']))return false;
    $table=c1904_table('cafe_orders');
    $keys=oc1904_names($id);
    if(!audit1904_senior()){
        $target=c1904_cafe_get_order($id);
        if(!oc1904_ok($target)||!audit1904_owner($target))return false;
        $snap=oc1904_state($target,get_option($keys[0],null),get_option($keys[1],null));
        if(!wp_verify_nonce($p['token'],oc1904_token($id,$snap,get_option($keys[3],null)))||!audit1904_check($id,$p['oc_password']??''))return false;
    }
    unset($p['oc_password']);
    $staff=cafe1904_picker();
    if(false===$wpdb->query('START TRANSACTION'))return false;
    $done=false;
    try{
        $o=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d FOR UPDATE",$id));
        if(!oc1904_ok($o)||!audit1904_owner($o))return false;
        $old=[];
        foreach($keys as $key){
            $v=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s FOR UPDATE",$key));
            if($wpdb->last_error)return false;
            $old[]=$v===null?null:maybe_unserialize($v);
        }
        [$wait,$take,$log,$rev]=$old;
        $before=oc1904_state($o,$wait,$take);
        if(!wp_verify_nonce($p['token'],oc1904_token($id,$before,$rev)))return false;
        $original=array_column($before['items'],null,'id');
        if(array_diff_key($original,$p['qty']))return false;
        $items=[];$amount=0;$count=0;$dine=[];
        foreach($p['qty'] as $key=>$q){
            if(!ctype_digit((string)$key)||$key<1||!is_scalar($q)||!ctype_digit((string)$q)||(int)$q>99)return false;
            $q=(int)$q;if(!$q)continue;
            if(isset($original[$key])){
                $it=$original[$key];
            }else{
                $row=c1904_cafe_item($key);
                if(!$row||!$row->active||$row->sold_out)return false;
                $it=['id'=>(int)$row->id,'name'=>$row->name,'price'=>(int)$row->price];
            }
            $it['qty']=$q;$it['line']=$q*(int)$it['price'];
            $amount+=$it['line'];$count+=$q;$items[]=$it;
            $n=$p['out'][$key]??'';
            if($n!==''){
                if(!is_scalar($n)||!ctype_digit((string)$n)||(int)$n>$q)return false;
                $dine[$key]=(int)$n;
            }elseif(isset($take[$key])||!isset($original[$key]))return false;
        }
        if(isset($before['items'][0]['tax14']))$amount=t14_calc($items,false,$before['items'][0]['tax14']['rates']);
        $fee=(function_exists('c1904_takeout_fee_for')&&c1904_takeout_applies($o)&&c1904_takeout_any($dine,array_column($items,'qty','id')))?((int)$before['fee']?:c1904_takeout_fee()):0;
        if($fee){$items[]=c1904_takeout_line($fee);$amount+=$fee;}
        if(!$count||$amount<1||(string)$amount!==(string)$p['total']||($amount!==(int)$o->amount && empty($p['settled'])))return false;
        $who=sanitize_key($p['server']);
        if($who!==($wait['id']??'')){
            if($who!==''&&!isset($staff[$who]))return false;
            $wait=$who===''?null:['id'=>$who,'name'=>$staff[$who]];
        }
        $json=wp_json_encode($items);
        if(!$json||strlen($json)>65535)return false;
        $changes=['items'=>$json,'item_count'=>$count,'amount'=>$amount,'customer_name'=>$o->customer_id?$o->customer_name:$name,'note'=>$note];
        $after=oc1904_state((object)array_merge((array)$o,$changes),$wait,$dine?:null);
        if($before==$after)return false;
        $log=$log??[];
        $log[]=['actor'=>get_current_user_id(),'by'=>wp_get_current_user()->display_name,'at'=>current_time('mysql'),'reason'=>$reason,'before'=>$before,'after'=>$after];
        $values=[$wait,$dine?:null,$log,wp_generate_uuid4()];
        foreach($keys as $i=>$key){
            if($old[$i]===$values[$i])continue;
            $where=['option_name'=>$key];$value=['option_value'=>maybe_serialize($values[$i])];
            if($values[$i]===null)$result=$wpdb->delete($wpdb->options,$where);
            elseif($old[$i]===null)$result=$wpdb->insert($wpdb->options,$where+$value+['autoload'=>'no']);
            else $result=$wpdb->update($wpdb->options,$value,$where);
            if($result!==1)return false;
        }
        if(false===$wpdb->update($table,$changes,['id'=>$id,'status'=>'OK']))return false;
        $summary='Order · '.c1904_naira($before['amount']).' → '.c1904_naira($amount).' · '.$count.' items';
        $event=audit1904_log($o,$summary,$reason);
        if(!$event)return false;
        $done=false!==$wpdb->query('COMMIT');
        if($done)$GLOBALS['oc_committed_event']=$event;
    }finally{if(!$done)$wpdb->query('ROLLBACK');}
    foreach($keys as $key)wp_cache_delete($key,'options');
    wp_cache_delete('notoptions','options');
    return $done;
}
add_action('init',function(){
    if(!isset($_POST['oc1904_id']))return;
    if(!oc1904_allowed())wp_die('You cannot edit this order.','Access denied',['response'=>403]);
    $id=absint($_POST['oc1904_id']);
    $ok=oc1904_save($id,wp_unslash($_POST));
    if($ok)audit1904_notify($GLOBALS['oc_committed_event']);
    c1904_redirect_with(c1904_staff_link('cafe_receipt',['id'=>$id]),$ok?'Order corrected. Reprint the receipt and check with the kitchen.':($GLOBALS['oc_reauth_error']??'Nothing saved. Refresh and check the order, quantities and payment difference.'),!$ok);
    exit;
},8);
function oc1904_text($state){
    $lines=[];
    foreach($state['items'] as $l){
        $n=$state['take'][$l['id']]??null;
        $lines[]=$l['qty'].' × '.$l['name'].($n===null?'':' ('.$n.' out)');
    }
    return implode(' · ',array_filter([implode(', ',$lines),c1904_naira($state['amount']),$state['customer_name'],$state['waiter']['name']??'Counter',$state['note']]));
}
function oc1904_editor($o){
    if(!oc1904_allowed()||!oc1904_ok($o)||!audit1904_owner($o))return '';
    $id=(int)$o->id;
    [$wait,$take,$log,$rev]=array_map(fn($k)=>get_option($k,null),oc1904_names($id));
    $before=oc1904_state($o,$wait,$take);
    $staff=cafe1904_picker();
    if($wait)$staff[$wait['id']]=$wait['name'];
    $menu=[];
    foreach(c1904_cafe_items() as $item)if(!$item->sold_out)$menu[$item->id]=['name'=>$item->name,'price'=>(int)$item->price];
    foreach($before['items'] as $item)$menu[$item['id']]=['name'=>$item['name'],'price'=>(int)$item['price']];
    ob_start();?>
    <details class="ui-card no-print" id="oc-editor" style="padding:15px;margin:12px 0;grid-column:1/-1">
    <summary style="cursor:pointer;font-weight:750">Edit order · <?=esc_html(c1904_cafe_receipt_no($o))?></summary>
    <style>#oc-editor form{display:grid;gap:12px;margin-top:14px}#oc-editor label{display:grid;gap:5px;font-size:14px}#oc-editor input:not([type=checkbox]),#oc-editor select{padding:11px 8px;width:100%;min-width:0;font:inherit;color:inherit;border:1px solid #9999;border-radius:10px;background:transparent}#oc-editor option{color:#182d24;background:white}#oc-editor .oc-line{display:grid;grid-template-columns:minmax(0,1fr) 64px 74px;gap:8px;align-items:center;padding:10px 0;border-bottom:1px solid #9995;font-size:14px}#oc-editor output{font-weight:bold}#oc-editor .oc-note{background:#fff3cf;color:#183a30;padding:12px;border-radius:10px}</style>
    <form method="post" id="oc-form">
    <input type="hidden" name="oc1904_id" value="<?=$id?>">
    <?php wp_nonce_field(oc1904_token($id,$before,$rev),'token',false); ?>
    <div class="ui-fine">Set quantity to zero to remove an item. Take out is the number of portions packed to go. Existing prices stay unchanged.</div>
    <div id="oc-lines"><div class="oc-line"><b>Item</b><b>Qty</b><b>Take out</b></div></div>
    <label>Add a menu item<select id="oc-add"><option value="">Choose an item…</option><?php foreach($menu as $key=>$it)echo '<option value="'.(int)$key.'" data-price="'.(int)$it['price'].'" data-item="'.esc_attr($it['name']).'">'.esc_html($it['name'].' · '.c1904_naira($it['price'])).'</option>';?></select></label>
    <label>Customer<input name="guest" maxlength="120" value="<?=esc_attr($o->customer_name)?>" <?=$o->customer_id?'readonly':''?>></label>
    <label>Waiter<select name="server"><option value="">Counter service</option><?php foreach($staff as $key=>$who)echo '<option value="'.esc_attr($key).'" '.selected($key,$wait['id']??'',false).'>'.esc_html($who).'</option>';?></select></label>
    <label>Order note<input maxlength="200" name="remark" value="<?=esc_attr($o->note)?>"></label>
    <label>Reason for correction<input required maxlength="200" name="reason" placeholder="What did the cashier enter incorrectly?"></label>
    <div class="oc-note"><output id="oc-total"></output><input name="total" type="hidden"><p>Saving updates the sales record only. It does not collect or refund money.</p><label id="oc-diff" style="display:block"><input name="settled" type="checkbox" value="1"> I have reconciled the difference with the customer.</label></div>
    <?php audit1904_field(); ?>
    <button type="submit" disabled class="ui-btn">Save corrected order</button></form>
    <?php foreach(array_reverse($log??[]) as $event): ?>
    <p><b><?=esc_html($event['by'].' · '.$event['at'])?></b><br><?=esc_html($event['reason'])?></p>
    <p>Before · <?=esc_html(oc1904_text($event['before']))?><br>After · <?=esc_html(oc1904_text($event['after']))?></p>
    <?php endforeach; ?>
    </details>
    <script>
    (()=>{
        const f=document.getElementById('oc-form'),box=document.getElementById('oc-lines'),pick=document.getElementById('oc-add');
        const orig=<?=(int)$o->amount?>,money=n=>'₦'+n.toLocaleString('en-NG'),rows=new Map(),save=f.querySelector('button[type=submit]');
        <?=tx16_js()?>
        function update(){
            let total=0,base14=0,anyOut=false;
            for(const r of rows.values()){
                const n=Number(r.qty.value);r.out.max=n;if(n>0&&Number(r.out.value)>0)anyOut=true;
                if(Number(r.out.value)>n)r.out.value=n;
                if(![12,64].includes(+r.id)&&!/^bottled\s+water\b/i.test(r.name))base14+=n*r.price;
                total+=n*r.price;r.label.textContent=r.name+' · '+money(n*r.price);
            }
            if(<?=isset($before['items'][0]['tax14'])?'true':'false'?>)total+=tx16(base14,<?=wp_json_encode($before['items'][0]['tax14']['rates']??[0,0])?>).add;if(anyOut)total+=<?=(function_exists('c1904_takeout_applies')&&c1904_takeout_applies($o))?(int)($before['fee']?:c1904_takeout_fee()):0?>;const diff=total-orig;
            document.getElementById('oc-total').textContent=money(orig)+' → '+money(total)+(diff?' · '+money(Math.abs(diff))+(diff>0?' more':' less'):'');
            f.elements.total.value=total;
            f.elements.settled.checked=false;f.elements.settled.required=!!diff;
            document.getElementById('oc-diff').style.display=diff?'block':'none';
            save.disabled=!(total>0);
        }
        function add(id,name,price,qty,take){
            const row=document.createElement('div'),label=document.createElement('span');row.className='oc-line';row.append(label);
            function field(k,value,text){
                const i=document.createElement('input');i.type='number';i.name=k+'['+id+']';i.min=0;i.max=99;i.value=value;i.required=value!=='';i.setAttribute('aria-label',text+' for '+name);row.append(i);return i;
            }
            const q=field('qty',qty,'Quantity'),out=field('out',take,'Take out');
            q.addEventListener('input',()=>{if(q.value!=='')update()});
            rows.set(id,{id,qty:q,out,price,name,label});box.append(row);
        }
        const initial=<?=wp_json_encode($before['items'],JSON_HEX_TAG|JSON_HEX_AMP)?>,modes=<?=wp_json_encode($take?:[])?>;
        for(const l of initial)add(Number(l.id),l.name,Number(l.price),l.qty,modes[l.id]??'');
        pick.onchange=()=>{
            if(!pick.value)return;
            const id=Number(pick.value),opt=pick.selectedOptions[0],r=rows.get(id);
            if(r)r.qty.value=Math.min(99,Number(r.qty.value)+1);else add(id,opt.dataset.item,Number(opt.dataset.price),1,0);
            pick.value='';update();rows.get(id).qty.focus();
        };
        update();
        f.addEventListener('submit',e=>{
            if(!confirm('Save this correction to <?=esc_js(c1904_cafe_receipt_no($o))?> for '+money(Number(f.elements.total.value))+'?'))e.preventDefault();
            else save.disabled=true;
        });
    })();
    </script>
    <?php return ob_get_clean();
}
add_action('template_redirect',function(){
    if(($_GET['tab']??'')!=='cafe_receipt'||!oc1904_allowed())return;
    $editor=oc1904_editor(c1904_cafe_get_order(absint($_GET['id']??0)));
    if($editor)ob_start(fn($html)=>str_replace('<div class="cafe-actions no-print">','<div class="cafe-actions no-print">'.$editor,$html));
},-80);
