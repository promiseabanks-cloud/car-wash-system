<?php
defined('ABSPATH')||exit;
function oc19_allowed(){
 return get_current_blog_id()===3 && is_user_logged_in() && function_exists('cafe1904_waiter_access') && cafe1904_waiter_access() && c1904_cafe_enabled() && (is_super_admin()||array_intersect(wp_get_current_user()->roles,['c1904_admin','c1904_manager','c1904_ceo','c1904_clerk']));
}
function oc19_catalog(){
 $menu=[];
 foreach(c1904_cafe_menu() as $cat)foreach($cat['items'] as $i)if(!$i->sold_out&&$i->active)$menu[$i->id]=[$i->name,(int)$i->price,$cat['cat']->name];
 return ['menu'=>$menu,'staff'=>cafe1904_picker(),'at'=>time(),'name'=>wp_get_current_user()->display_name,'fee'=>function_exists('c1904_takeout_fee')?c1904_takeout_fee():0];
}
function oc19_save($s,$t,$options){
 global $wpdb;
 $uid=get_current_user_id();
 if(!is_array($s)||!is_string($s['key']??null)||!is_string($s['name']??null)||!isset($s['at'],$s['total'])||$s['at']<time()-30*DAY_IN_SECONDS||!preg_match('/^Q[0-9a-f]{32}$/D',$s['key']??'')||($s['uid']??0)!==$uid||empty($s['cart'])||!is_array($s['cart'])||!is_int($s['at'])||$s['at']>time()+300)return false;
 $method=(string)($s['method']??'CASH');if(!in_array($method,['CASH','POS','TRANSFER'],true))return false;
 $key=$s['key'];$digest=hash('sha256',wp_json_encode($s));
 $prior=$wpdb->get_row($wpdb->prepare("SELECT id,cashier_id FROM $t WHERE order_key=%s",$key));
 if($prior)return (int)$prior->cashier_id===$uid && $wpdb->get_var($wpdb->prepare("SELECT option_value FROM $options WHERE option_name=%s",'oc19_'.$prior->id))===$digest?(int)$prior->id:false;
 $pack=oc19_catalog();$lines=[];$total=$count=0;$take=[];
 foreach($s['cart'] as $id=>$q){
  $item=$pack['menu'][$id]??null;
  if(!is_int($id)||!$item||!is_int($q)||$q<1||$q>99||array_slice($item,0,2)!==($s['items'][$id]??null))return false;
  $n=$s['take'][$id]??0;if(!is_int($n)||$n<0||$n>$q)return false;
  if($n)$take[$id]=$n;
  $lines[]=['id'=>(int)$id,'name'=>$item[0],'price'=>$item[1],'qty'=>$q,'line'=>$q*$item[1]];
  $count+=$q;$total+=$q*$item[1];
 }
 $w=(string)($s['waiter']??'');if($w==='NaN'&&empty($s['served']))$w='';
 if(!empty($s['tax14'])){
 $rates=$s['rates16']??[75,50];
 if(!in_array($rates,[[75,50],[75,0],[0,50]],true))return false;
 $total=t14_calc($lines,false,$rates);
 }
 $fee=function_exists('c1904_takeout_fee_for')?c1904_takeout_fee_for($take,$s['cart']):0;
 if($fee&&$total+$fee===$s['total']){$lines[]=c1904_takeout_line($fee);$total+=$fee;}
 if($total!==$s['total']||!$total||($w&&!isset($pack['staff'][$w]))||!isset(c1904_payment_methods()[$method]))return false;
 if(false===$wpdb->query('START TRANSACTION'))return false;
 try{
 if(!$wpdb->insert($t,['order_key'=>$key,'items'=>wp_json_encode($lines),'item_count'=>$count,'amount'=>$total,'payment_method'=>$method,'customer_id'=>0,'customer_name'=>sanitize_text_field($s['name']),'wallet_tx_id'=>0,'note'=>'Quick '.strtolower($method).' '.substr($key,-10),'cashier_id'=>$uid,'cashier_name'=>$pack['name'],'status'=>'OK','created_at'=>wp_date('Y-m-d H:i:s',$s['at']),'source'=>'COUNTER']))return false;
 $id=(int)$wpdb->insert_id;
 $meta=['oc19_'.$id=>$digest,'dining1904_'.$id=>$take];
 if($w)$meta['cafe1904_waiter_order_'.$id]=['id'=>$w,'name'=>$pack['staff'][$w]];
 foreach($meta as $k=>$v)if(!$wpdb->insert($options,['option_name'=>$k,'option_value'=>maybe_serialize($v),'autoload'=>'no']))return false;
 $ok=false!==$wpdb->query('COMMIT');return $ok?$id:false;
 }finally{if(empty($ok))$wpdb->query('ROLLBACK');}
}
add_action('template_redirect',function(){
 if(get_current_blog_id()!==3)return;
 if(isset($_GET['quick19'])){
 nocache_headers();header('Content-Type: text/html; charset=utf-8');echo oc19_shell();exit;
 }
 if(!isset($_GET['oc19']))return;
 global $wpdb;
 nocache_headers();
 if(!oc19_allowed()||$_SERVER['REQUEST_METHOD']!=='POST'||!wp_verify_nonce($_SERVER['HTTP_X_OC19']??'','oc19'))wp_send_json(false,403);
 if($_GET['oc19']==='load')wp_send_json(oc19_catalog());
 $s=json_decode(file_get_contents('php://input'),true);
 $id=oc19_save($s,c1904_table('cafe_orders'),$wpdb->options);if($id)do_action('kb19_quick',$id);
 wp_send_json(['id'=>$id],$id?200:409);
},-99);
function oc19_script(){return str_replace(['__LIVE14__','__FEE19__'],[tx16_js(),'const FEE19='.(function_exists('c1904_takeout_fee')?(int)c1904_takeout_fee():0).';'],<<<'OCJS'
(()=>{
const auth=JSON.parse(sessionStorage.oc19||'null'), root=document.getElementById('oc19'), link=document.getElementById('ocLink');
if(!auth||auth.end<Date.now())return;
const valid=()=>JSON.parse(sessionStorage.oc19||'{}').secret===auth.secret;
const {uid,nonce}=auth, enc=new TextEncoder(),prefix=uid+':', money=n=>'₦'+n.toLocaleString('en-NG'), esc=x=>String(x??'').replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';');
let pack,db,key,busy=false,notice='',current,orders=[],receipt,writing=false;
function tx(mode,op){return new Promise((resolve,reject)=>{
const t=db.transaction('data',mode),r=op(t.objectStore('data'));
t.oncomplete=()=>resolve(r.result);t.onabort=()=>reject(t.error)
})}
async function put(id,data,add=false){
const iv=crypto.getRandomValues(new Uint8Array(12)),v=await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:enc.encode(prefix+id)},key,enc.encode(JSON.stringify(data)));
await tx('readwrite',s=>{if(add)s.add(1,prefix+'done'+id);return s[add?'add':'put']({iv,v},prefix+id)})
}
async function read(id){
const row=await tx('readonly',s=>s.get(prefix+id));if(!row)return;
return JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({name:'AES-GCM',iv:row.iv,additionalData:enc.encode(prefix+id)},key,row.v)))
}
async function api(path,data){
const r=await fetch('/?oc19='+path,{method:'POST',headers:{'X-OC19':nonce,'Content-Type':'application/json'},body:JSON.stringify(data||{}),signal:AbortSignal.timeout(12000)});
if(!r.ok)throw Error(r.status===409?'Review required':r.status===403?'Reopen full counter to sign in':'Sync unavailable');
return r.json()
}
const ids=async()=> (await tx('readonly',s=>s.getAllKeys())).filter(x=>x.startsWith(prefix+'Q')).map(x=>x.slice(prefix.length));
function status(n){
if(link)link.textContent='Quick cash'+(n?' · '+n+' pending':'')+(notice?' · '+notice:'');
if(root)document.getElementById('message').textContent=(n?n+' pending · ':'')+(notice||'Saved locally · connected')
}
async function sync(refresh=false){
if(busy||!valid()||Date.now()>auth.end)return;
busy=true;
try{
let queue=await ids();notice=navigator.onLine?'':'Offline';status(queue.length);
if(!navigator.onLine)return;
for(const id of queue){
const s=await read(id);if(!s)continue;
try{const res=await api('save',s);if(!Number.isSafeInteger(res.id)||res.id<1)throw Error('Sync incomplete');
await tx('readwrite',o=>{o.put(1,prefix+'done'+id);return o.delete(prefix+id)})
}catch(e){notice=e.message;if(notice!=='Review required')break}
}
if(refresh){
const next=await api('load');if(!next.menu||!next.at)throw Error('Sign in again');
await put('menu',next);if(!pack||!root){pack=next;if(root)start()}
}
}catch(e){notice=e.message}
finally{busy=false;status((await ids()).length)}
}
const draft='quick19-'+uid;
function blank(){return {key:'Q'+crypto.randomUUID().replaceAll('-',''),cart:{},take:{},name:'',waiter:''}}
function persist(){sessionStorage[draft]=JSON.stringify({orders,id:current.key})}
function start(){
const old=JSON.parse(sessionStorage[draft]||'{}');orders=old.orders||[blank()];current=orders.find(o=>o.key===old.id)||orders[0];
root.innerHTML='<div id="shop"><div id="tabs"></div><div class="grid"><section><input id="search" placeholder="Find a menu item"><div id="products"></div></section><section><input id="guest" maxlength="64" placeholder="Customer name"><select id="server"><option value="">Waiter (optional)</option>'+Object.entries(pack.staff).map(([id,n])=>'<option value="'+esc(id)+'">'+esc(n)+'</option>').join('')+'</select><div id="cart"></div><button id="pay" class="primary"></button><button id="discard">Discard tab</button></section></div></div><div id="ticket"></div>';
$('search').oninput=products;$('guest').oninput=e=>{current.name=e.target.value;persist();tabs()};$('server').onchange=e=>{current.waiter=e.target.value;persist()};
$('discard').onclick=()=>{if(!writing&&confirm('Discard this unpaid tab?'))remove()};
$('pay').onclick=pay;products();draw()
}
const $=id=>document.getElementById(id);
function button(el,label,fn){let b=document.createElement('button');b.textContent=label;b.onclick=()=>{if(!writing)fn()};el.append(b);return b}
function tabs(){let t=$('tabs');t.replaceChildren();orders.forEach((o,i)=>button(t,o.name||'Order '+(i+1),()=>{current=o;draw()}).className=o===current?'primary':'');
if(orders.length<6)button(t,'+ New',()=>{orders.push(current=blank());draw()})}
function products(){let p=$('products');p.replaceChildren();for(let [id,[name,price,cat]] of Object.entries(pack.menu)){
if((name+' '+cat).toLowerCase().includes($('search').value.toLowerCase()))button(p,name+'\n'+money(price),()=>change(id,1))
}}
function change(id,n){let q=Math.min(99,(current.cart[id]||0)+n);if(q)current.cart[id]=q;else delete current.cart[id];current.take[id]=Math.min(q,current.take[id]||0);draw()}
__LIVE14__
__FEE19__
const live14=tx16rates.some(Boolean);
function tax14(cart,get){let b=0;for(const [id,q] of Object.entries(cart)){const i=get(id);if(i&&![12,64].includes(+id)&&!/^bottled\s+water\b/i.test(i[0]))b+=i[1]*q}return b}
function desc14(b,r){return tx16(b,r).text}
function draw(){
persist();tabs();$('guest').value=current.name;$('server').value=current.waiter;let c=$('cart');c.replaceChildren();let total=0;
for(let [id,q] of Object.entries(current.cart)){
let el=document.createElement('p');c.append(el);let item=pack.menu[id];total+=item?item[1]*q:NaN;
el.textContent=q+' × '+(item?item[0]+' · '+money(item[1]*q):'Unavailable · remove')+' ';
button(el,'−',()=>change(id,-1));button(el,'+',()=>change(id,1));button(el,current.take[id]?current.take[id]+' takeout':'Eat in',()=>{current.take[id]=((current.take[id]||0)+1)%(q+1);draw()})
}
if(live14&&total){let b=tax14(current.cart,id=>pack.menu[id]);total+=tx16(b).add;let p=document.createElement('small');p.textContent=desc14(b);c.append(p)}
if(total&&FEE19&&Object.keys(current.cart).some(i=>current.take[i]>0)){total+=FEE19;let p=document.createElement('small');p.textContent='Takeout pack fee '+money(FEE19);c.append(p)}
$('pay').disabled=!total;$('pay').textContent='Cash received · '+money(total);return total
}
function remove(){orders=orders.filter(o=>o!==current);if(!orders.length)orders.push(blank());current=orders[0];draw()}
async function pay(){
if(writing)return;
const total=draw(),at=Math.floor(Date.now()/1000);
if(at-pack.at>43200||at<pack.at-300||Date.now()>auth.end||!valid())return alert('Refresh the full counter online before selling.');
if(!total||!confirm('Confirm you have received '+money(total)+' in cash?'))return;
writing=true;
const items=Object.fromEntries(Object.keys(current.cart).map(id=>[id,pack.menu[id].slice(0,2)]));
const sale={...current,tax14:live14,rates16:tx16rates,items,total,uid,at,by:pack.name,served:pack.staff[current.waiter]||''};
try{await put(current.key,sale,true)}catch(e){writing=false;alert('Save failed or duplicate. Check pending sales before retrying.');return}
writing=false;remove();show(sale);sync()
}
function show(s){
$('shop').hidden=true;const t=$('ticket');t.replaceChildren();const a=document.createElement('article');t.append(a);
a.innerHTML='<center><b>1904 CAFE</b><br>30A Iju Rd, Ifako-Ijaiye, Lagos<br>+234 703 607 6757<br><strong id="copy">Customer copy</strong></center><p>Cash ref '+esc(s.key.slice(-10))+'<br>'+new Date(s.at*1000).toLocaleString('en-GB',{timeZone:'Africa/Lagos'})+'<br>'+esc(s.name)+'<br>Cashier '+esc(s.by)+(s.served?'<br>Waiter '+esc(s.served):'')+'</p><hr>'+Object.entries(s.cart).map(([id,q])=>'<p>'+q+' × '+esc(s.items[id][0])+' '+money(q*s.items[id][1])+(s.take[id]?' · '+s.take[id]+' out':'')+'</p>').join('')+(s.tax14?'<small>'+desc14(tax14(s.cart,id=>s.items[id]),s.rates16||[75,50])+'</small>':'')+'<hr><b>Total · Cash '+money(s.total)+'</b><p>Thank you for visiting 1904!<br>1904solutions.com</p>';
for(let label of ['Customer copy','Cashier copy'])button(t,'Print '+label,()=>{$('copy').textContent=label;window.print()});
button(t,'Done',()=>{t.replaceChildren();$('shop').hidden=false;$('search').value='';products()})
}
async function init(){
key=await crypto.subtle.importKey('raw',Uint8Array.from(atob(auth.secret),c=>c.charCodeAt(0)),'AES-GCM',false,['encrypt','decrypt']);
db=await new Promise((resolve,reject)=>{let r=indexedDB.open('1904Cash',1);r.onupgradeneeded=()=>r.result.createObjectStore('data');r.onsuccess=()=>resolve(r.result);r.onerror=reject});
pack=await read('menu');if(root&&pack)start();
if(root)$('pending').onclick=async()=>{let rows=[];for(let id of await ids()){let s=await read(id);if(s)rows.push(id.slice(-10)+' · '+money(s.total)+' · '+Object.entries(s.cart).map(([i,q])=>q+' × '+s.items[i][0]).join(', '))}alert(rows.join('\n')||'No pending sales');sync()};
sync(!pack||!!link&&Date.now()/1000-pack.at>120);window.addEventListener('online',()=>sync(!pack));setInterval(()=>{if(!document.hidden)sync(!pack)},30000);window.addEventListener('pageshow',()=>{if(!valid()||Date.now()>auth.end)location.reload()})
}
init().catch(()=>{notice='Storage unavailable';status(0)})
})();
OCJS);
}
function oc19_shell(){return <<<'OCHTML'
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>1904 · Quick cash</title><style>
*{box-sizing:border-box}body{margin:auto;max-width:1220px;background:#f5f5ee;color:#15382f;font:16px system-ui;padding:16px}header,#tabs{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:16px}header strong{margin-right:auto}button,input,select,a{font:inherit;color:inherit;border:1px solid #15382f22;border-radius:14px;background:white;padding:12px;cursor:pointer;max-width:100%}button:hover{border-color:#bc841a}.primary{background:#15382f;color:white;font-weight:600}input,select,#pay{width:100%;margin-bottom:10px}.grid{display:grid;grid-template-columns:3fr 2fr;gap:22px}#products{display:grid;grid-template-columns:repeat(auto-fill,minmax(145px,1fr));gap:8px;max-height:65vh;overflow:auto}#products button{white-space:pre-line;text-align:left;min-height:84px}#cart p{border-bottom:1px solid #ddd;padding-bottom:10px}article{background:white;width:70mm;margin:auto;padding:2mm;font:12px monospace;overflow-wrap:anywhere}#ticket{text-align:center}article{text-align:left}
@media(max-width:720px){.grid{display:block}#products{max-height:31vh;margin-bottom:16px}}
@page{margin:0}@media print{body{background:white;color:black;padding:0}header,#shop,button,aside{display:none!important}article{margin:0}}
</style><body><header><strong>1904 Café · Quick cash</strong><span id="message"></span><button id="pending">Pending</button><a href="/?tab=cafe">Full counter</a></header><aside>Separate cash tabs · Send kitchen orders manually during outages. Keep this device until pending sales sync.</aside><main id="oc19">Open the full counter online to prepare this session.</main>
OCHTML
. '<script>'.oc19_script().'</script></body></html>';
}
add_action('wp_head',function(){
 if(get_current_blog_id()!==3)return;
 if(!oc19_allowed()){echo '<script>sessionStorage.removeItem("oc19")</script>';return;}
 $uid=get_current_user_id();
 $auth=['uid'=>$uid,'secret'=>base64_encode(hash_hmac('sha256','quick19:'.$uid,wp_salt('auth'),true)),'nonce'=>wp_create_nonce('oc19'),'end'=>(time()+43200)*1000];
 echo '<script id="oc19-boot">document.addEventListener("DOMContentLoaded",()=>{sessionStorage.oc19=JSON.stringify('.wp_json_encode($auth).');document.addEventListener("click",e=>{if(e.target.closest("a[href*=logout]"))sessionStorage.removeItem("oc19")},true);';
 echo '(()=>{const ocForm=document.querySelector("form[data-cafe]");if(ocForm){const a=document.createElement("a");a.id="ocLink";a.href="/?quick19=1";a.textContent="Quick cash";a.style.cssText="display:inline-block;padding:8px 14px;background:#15382f;color:white;border-radius:20px;font-size:14px";const bar=ocForm.querySelector(".cafe-bar");if(bar){bar.style.cssText+=";display:flex;align-items:center;gap:8px;flex-wrap:wrap";const search=bar.querySelector("label");if(search)search.style.cssText+=";flex:1 1 155px;min-width:0";a.style.cssText+=";flex:none;font-weight:700;line-height:24px;text-decoration:none";bar.append(a)}else ocForm.prepend(a)}})();';
 echo oc19_script().'}, {once:true});</script>';
},90);
add_action('login_footer',function(){if(get_current_blog_id()===3)echo '<script>sessionStorage.removeItem("oc19")</script>';});
