<?php
defined('ABSPATH')||exit;
function dining1904_label($qty,$out){
    return !$out?'Eat in':($out===$qty?'Take out':($qty-$out).' eat in · '.$out.' take out');
}
add_action('wp_footer',function(){
    if(!cafe1904_waiter_access() || (c1904_shell()['render']??'')!=='c1904_staff_screen_cafe')return; ?>
<script>
(()=>{
 const form=document.querySelector('form[data-cafe]'),lines=form?.querySelector('[data-cafe-lines]');
 if(!lines)return;
 let take={},prev={};
 function update(){
    const cart=JSON.parse(form.querySelector('[data-cafe-cart]').value||'{}');
    for(const id in take)if(!cart[id])delete take[id];
    lines.querySelectorAll('.cafe-line[data-id]').forEach(row=>{
       const id=row.dataset.id,q=Number(cart[id]);
       if(!q||row.querySelector('[data-dine]'))return;
       if(prev[id]&&take[id]===prev[id])take[id]=q;
       take[id]=Math.min(q,Number(take[id]||0));
       const sel=document.createElement('select');
       sel.dataset.dine='1';sel.name='takeout['+id+']';
       sel.style.cssText='display:block;width:100%;max-width:175px;border:1px solid #a6afa9;border-radius:8px;background:transparent;color:inherit;padding:8px 3px;margin:5px 0;font:inherit;font-size:14px';
       sel.setAttribute('aria-label','Dining choice for '+row.querySelector('b').textContent);
       for(let n=0;n<=q;n++)sel.add(new Option(!n?'Eat in':n===q?'Take out':(q-n)+' in · '+n+' out',n));
       sel.value=String(take[id]);sel.onchange=()=>take[id]=Number(sel.value);
       row.querySelector('.cafe-line__name').append(sel);
    });
    prev=cart;
 }
 form.addEventListener('cafe-dining',e=>{take={...e.detail};prev={};lines.querySelectorAll('[data-dine]').forEach(s=>s.remove());update()});
 new MutationObserver(update).observe(lines,{childList:true});
 new MutationObserver(()=>{if(form.querySelector('[data-cafe-open]').disabled){take={};prev={}}}).observe(form.querySelector('[data-cafe-open]'),{attributes:true,attributeFilter:['disabled']});
 update();
})();
</script><?php
},99);
add_action('init',function(){
    if(($_POST['c1904_staff_action']??'')!=='cafe_sale'||!cafe1904_waiter_access()||!wp_verify_nonce($_POST['_c1904']??'','c1904s_cafe_sale'))return;
    $cart=json_decode(wp_unslash($_POST['cart']??''),true);
    $take=$_POST['takeout']??[];
    $key=(string)($_POST['order_key']??'');
    if(!is_array($cart)||!is_array($take)||!preg_match('/^[A-Za-z0-9]{1,40}$/D',$key))return;
    $modes=[];
    foreach($cart as $id=>$qty){
        $n=$take[$id]??'0';
        if(!is_scalar($n)||!ctype_digit((string)$n)||(int)$n>(int)$qty)wp_die('Check takeaway quantities and retry.');
        $modes[(int)$id]=(int)$n;
    }
    $actor=get_current_user_id();
    add_filter('wp_redirect',function($url)use($key,$actor,$modes){
        parse_str((string)wp_parse_url($url,PHP_URL_QUERY),$args);
        if(($args['tab']??'')==='cafe_receipt' && !empty($args['new']) && !empty($args['id'])){
            $o=c1904_cafe_get_order((int)$args['id']);
            if($o && $o->order_key===$key && (int)$o->cashier_id===$actor && $o->status==='OK')add_option('dining1904_'.$o->id,$modes,'',false);
        }
        return $url;
    },2);
},9);
add_action('template_redirect',function(){
    if(($_GET['tab']??'')!=='cafe_receipt'||!cafe1904_waiter_access())return;
    $id=absint($_GET['id']??0);
    $take=get_option('dining1904_'.$id);
    if(!$take)return;
    $order=c1904_cafe_get_order($id);
    if(!$order)return;
    $lines=c1904_cafe_lines($order);
    ob_start(function($html)use($lines,$take){
        $i=0;
        return preg_replace_callback('~<tr><td class="q">[^<]*</td><td>.*?</td>~s',function($m)use(&$i,$lines,$take){
            $line=$lines[$i++]??null;
            if(!$line||!isset($take[$line['id']]))return $m[0];
            return substr($m[0],0,-5).'<small>'.esc_html(dining1904_label((int)$line['qty'],$take[$line['id']])).'</small></td>';
        },$html);
    });
},-90);
