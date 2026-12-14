<?php
defined('ABSPATH')||exit;
function ot1904_script($js,$uid){
    $boot=<<<'TABS'
  // One active checkout. Park the other tickets without creating sales.
  const keyField=form.elements.order_key, noteField=form.elements.note, serverField=form.elements.waiter_id;
  const localKey='counter1904:orders:'+__ACTOR__;
  const rail=document.createElement('div'), strip=document.createElement('div'), newBtn=document.createElement('button'), closeBtn=document.createElement('button');
  const message=document.createElement('div'),title=$('.cafe-sheet__head b',form);
  rail.className='ot-rail';strip.className='ot-strip';strip.setAttribute('role','group');strip.setAttribute('aria-label','Open orders');
  message.setAttribute('role','status');message.className='ot-msg';
  newBtn.type=closeBtn.type='button';newBtn.textContent='+ New';newBtn.className='ot-new';newBtn.setAttribute('aria-label','Hold current order and start another');
  closeBtn.className='ot-x';closeBtn.textContent='×';closeBtn.title='Close selected order';closeBtn.setAttribute('aria-label',closeBtn.title);
  rail.append(strip,newBtn,closeBtn);nameBar.before(rail,message);
  const hold=document.createElement('button');hold.type='button';hold.className='ot-hold';hold.textContent='Hold & new';
  title.after(hold);
  let list=[],active=null,changing=false,saving=true,sent=false,displayChain=Promise.resolve(),revision=0;
  function newKey(){return Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('')}
  function blank(key){return {key:key||newKey(),name:'',cart:{},take:{},method:'CASH',note:'',cash:'',server:''}}
  function empty(t){return !t.name&&!Object.keys(t.cart).length&&!t.note&&!t.server&&!t.cash}
  function write(){
    if(!active||sent)return;
    try{sessionStorage.setItem(localKey,JSON.stringify({list,current:active.key}));saving=true}
    catch(e){saving=false;message.textContent='Storage unavailable. Keep this page open and finish this order before starting another.'}
  }
  function draw(){
    if(!active)return;
    while(strip.children.length>list.length)strip.lastChild.remove();
    list.forEach((t,i)=>{
      let b=strip.children[i];
      if(!b){b=document.createElement('button');b.type='button';b.innerHTML='<strong></strong><small></small>';strip.append(b)}
      const n=Object.keys(t.cart).reduce((s,id)=>s+t.cart[id],0);
      const total=Object.keys(t.cart).reduce((s,id)=>s+t.cart[id]*(meta[id]?.price||0),0);
      const caption=t.name?(list.filter(x=>x.name===t.name).length>1?t.name+' · '+(i+1):t.name):'Order '+(i+1);
      b.firstChild.textContent=caption;b.lastChild.textContent=n?n+' · '+naira(total):'Empty';
      b.title=caption+' · '+n+' items · '+naira(total);b.setAttribute('aria-pressed',String(t===active));
      b.onclick=()=>activate(t);
    });
    const caption=active.name||'Order '+(list.indexOf(active)+1);
    title.textContent=strip.children[list.indexOf(active)].firstChild.textContent;
    openBtn.textContent=active.name?'Review · '+caption:'Review order';
    closeBtn.setAttribute('aria-label','Close '+caption);
  }
  function capture(){
    if(!active||changing||sent)return;
    active.cart={...cart};active.name=nameField.value;active.note=noteField.value;active.cash=given.value;
    active.method=method();active.server=serverField?.value||'';
    const dine={};form.querySelectorAll('[data-dine]').forEach(s=>{dine[s.closest('[data-id]').dataset.id]=Number(s.value)});
    if(Object.keys(dine).length||!sum().n)active.take=dine;
    draw();write();
  }
  function busy(){
    if(sent||okToSend||document.querySelector('.ui-dlg,.ui-dialog,[data-dialog-open]')||form.querySelector('[data-qr-load]:disabled'))return true;
    return false;
  }
  function activate(t,initial=false){
    if(!initial&&(busy()||active===t))return;
    if(!initial)capture();
    if(document.activeElement===nameInput||document.activeElement===reviewName)document.activeElement.blur();
    changing=true;clearTimeout(pushT);revision++;
    closeSheet();resetGuest();hadItems=false;
    active=t;keyField.value=t.key;message.textContent='';
    cart={};const unavailable=[];
    for(const id of Object.keys(t.cart)){
      if(meta[id]&&!meta[id].out&&Number.isInteger(t.cart[id])&&t.cart[id]>0)cart[id]=Math.min(99,t.cart[id]);
      else unavailable.push(meta[id]?.name||'Item '+id);
    }
    if(unavailable.length)message.textContent='Unavailable items removed. Review before payment: '+unavailable.join(', ');
    typedName=t.name;noteField.value=t.note;given.value=t.cash;
    const pay=$$('input[name=payment_method]',form);
    (pay.find(b=>b.value===t.method)||pay[0]).checked=true;
    if(serverField){serverField.value=t.server;if(!serverField.value){serverField.value='';if(t.server)message.textContent='Please select the waiter again.'}}
    if(t.method==='WALLET')message.textContent='Select the wallet customer again before charging.';
    nameInput.value=reviewName.value=typedName;syncName();search.value='';cat='0';chips.forEach(c=>c.classList.toggle('is-on',c.dataset.cafeCat==='0'));
    paint();filter();
    form.dispatchEvent(new CustomEvent('cafe-dining',{detail:{...t.take}}));
    changing=false;capture();
    const selected=strip.querySelector('[aria-pressed=true]');
    if(selected)strip.scrollLeft=Math.max(0,selected.offsetLeft-strip.clientWidth+selected.offsetWidth+6);
  }
  function another(){
    if(busy())return;
    capture();if(!saving)return;
    const existing=list.find(x=>x!==active&&empty(x));
    if(empty(active)&&!existing){closeSheet();nameInput.focus();return}
    if(!existing&&list.length>=6){message.textContent='Six orders open. Finish or close one to start another.';closeSheet();return}
    const next=existing||blank();if(!existing)list.push(next);
    activate(next);closeSheet();nameInput.focus();
  }
  function discard(){
    if(busy())return;
    capture();const victim=active;
    const remove=()=>{
      if(active!==victim||sent)return;
      list=list.filter(x=>x!==victim);
      let next=list.find(empty);
      if(!next){next=blank();list.push(next)}
      active=null;activate(next,true);
    };
    if(empty(victim))remove();
    else C1904UI.dialog({title:'Close this order?',text:'Discard '+(victim.name||'this order')+' · '+naira(sum().t)+'? Other open orders will stay.',ok:'Discard order',tone:'danger'}).then(ok=>{if(ok)remove()});
  }
  hold.title='Save this order and take another';newBtn.onclick=hold.onclick=another;closeBtn.onclick=discard;
  form.addEventListener('input',()=>queueMicrotask(capture));
  form.addEventListener('change',()=>queueMicrotask(capture));
  form.addEventListener('cafe-dining',()=>queueMicrotask(capture));
  window.addEventListener('pagehide',capture);
  window.addEventListener('pageshow',e=>{if(e.persisted){sent=true;location.reload()}});
  try{
    const state=JSON.parse(sessionStorage.getItem(localKey)||'null');
    if(state&&Array.isArray(state.list)){
      list=state.list.filter(t=>t&&/^[a-zA-Z0-9]{1,40}$/.test(t.key)&&t.cart&&typeof t.cart==='object').slice(0,6);
      active=list.find(t=>t.key===state.current)||null;
    }
  }catch(e){}
  if(!active){active=blank(keyField.value);if(!list.length)active.cart={...cart};list.push(active)}
  store.clear();
  activate(active,true);
  window.addEventListener('load',()=>{
    form.dispatchEvent(new CustomEvent('cafe-dining',{detail:{...active.take}}));
    const qr=form.querySelector('[data-qr-load]');
    if(qr){qr.classList.add('ot-qr');rail.after(qr)}
  });

TABS;
    $edits=[
<<<'BEFORE'
    store.set(cart);
BEFORE
=>
<<<'AFTER'
    if(!changing)queueMicrotask(capture);
AFTER
,
<<<'BEFORE'
    C1904UI.dialog({ title: 'Clear this order?', text: 'All items are taken off the order.', ok: 'Clear', tone: 'danger' }).then(function (ok) { if (ok) { cart = {}; paint(); closeSheet(); } });
BEFORE
=>
<<<'AFTER'
    discard();
AFTER
,
<<<'BEFORE'
  function queuePush() {
BEFORE
=>
<<<'AFTER'
  function queuePush() {
    if(!changing)queueMicrotask(capture);
AFTER
,
<<<'BEFORE'
      api('push', { code: c, cart: cart, first:nameField.value }).then(function (r) {
BEFORE
=>
<<<'AFTER'
      const token=++revision;
      displayChain=displayChain.then(()=>{if(token!==revision||okToSend||c!==screenCode())return;
      return api('push', { code: c, cart: cart, first:nameField.value }).then(function (r) {
AFTER
,
<<<'BEFORE'
      }).catch(function () {});
    }, 250);
BEFORE
=>
<<<'AFTER'
      });}).catch(function () {});
    }, 150);
AFTER
,
<<<'BEFORE'
    C1904UI.dialog({ title: 'Take payment', text: 'Receive ' + naira(s.t) + ' by ' + label + '?', ok: 'Yes, ' + naira(s.t) + ' received', tone: 'money', busy: true }).then(function (ok) {
BEFORE
=>
<<<'AFTER'
    C1904UI.dialog({ title: 'Take payment · '+(nameField.value||title.textContent), text: 'Receive ' + naira(s.t) + ' by ' + label + '?', ok: 'Yes, ' + naira(s.t) + ' received', tone: 'money', busy: true }).then(function (ok) {
AFTER
,
<<<'BEFORE'
      okToSend = true;
BEFORE
=>
<<<'AFTER'
      capture();sent=true;revision++;okToSend = true;
AFTER
,
<<<'BEFORE'
  window.addEventListener('pageshow', function (e) { if(e.persisted){if(okToSend){cart={};resetGuest();paint();closeSheet();}okToSend=false;} });

  paint();
  filter();
BEFORE
=>
<<<'AFTER'
__OT_BOOT__
AFTER
,
    ];
    foreach($edits as $a=>$b){
        if(substr_count($js,$a)!==1)return '';
        $js=str_replace($a,$b,$js);
    }
    return str_replace(['__OT_BOOT__','__ACTOR__'],[$boot,(int)$uid],$js);
}
add_filter('script_loader_tag',function($tag,$handle){
    if($handle!=='c1904-cafe'||!cafe1904_waiter_access()||(c1904_shell()['render']??'')!=='c1904_staff_screen_cafe')return $tag;
    $script=ot1904_script(file_get_contents(C1904_DIR.'assets/cafe.js'),get_current_user_id());
    if(!$script||stripos($script,'</script')!==false)return $tag;
    return '<style>.ot-rail{display:flex;align-items:stretch;gap:7px;margin:12px 0 8px;min-width:0;max-width:100%}.ot-strip{display:flex;position:relative;min-width:0;gap:7px;overflow-x:auto;scrollbar-width:thin;overscroll-behavior-x:contain;flex:1}.ot-rail button,.ot-hold{border:1px solid var(--line,#d9e0dc);color:var(--ink,#183a30);background:transparent;border-radius:14px;font:700 14px var(--body,system-ui);padding:8px 12px;cursor:pointer;white-space:nowrap}.ot-strip button{flex:1 0 104px;max-width:174px;text-align:left;min-width:0}.ot-strip button[aria-pressed=true]{background:#174a3b;color:#fff;border-color:#174a3b;box-shadow:inset 0 -3px #ffc531}.ot-strip strong,.ot-strip small{display:block;overflow:hidden;text-overflow:ellipsis}.ot-strip small{font-size:12px;font-weight:550;opacity:.86;margin-top:3px}.ot-rail .ot-new,.ot-hold{background:#ffc531;color:#18372e;border-color:transparent}.ot-rail .ot-x{font-size:21px}.ot-hold{margin-left:auto}.ot-msg:not(:empty){font-size:14px;padding:8px 0 12px;color:var(--ink)}.cafe-sheet__head{gap:7px}.cafe-sheet__head>b,.cafe-dock [data-cafe-open]{white-space:nowrap;text-overflow:ellipsis;overflow:hidden;max-width:60%}.cafe-left{min-width:0}.cafe .ot-qr{font-size:13px;min-height:36px;padding:6px 12px}.ot-qr+p:empty{display:none}@media(max-width:560px){.ot-rail{gap:5px}.ot-rail button{padding:8px}.ot-strip button{flex-basis:98px}.ot-rail .ot-x{width:36px}.ot-hold{font-size:13px;padding:9px}.cafe-sheet__head>b{max-width:43%}}</style><script id="c1904-cafe-js">'.$script.'</script>';
},22,2);
add_action('wp_head',function(){
    if(($_GET['tab']??'')!=='cafe_receipt'||empty($_GET['id'])||!cafe1904_waiter_access())return;
    $o=c1904_cafe_get_order(absint($_GET['id']));
    if(!$o||$o->status!=='OK'||(int)$o->cashier_id!==get_current_user_id()||empty($o->order_key))return;
    $cleanup=<<<'PAID'
(()=>{
 const key='counter1904:orders:'+__ACTOR__, paid=__PAID__;
 try{
   const state=JSON.parse(sessionStorage.getItem(key)||'null');
   if(!state||!state.list.some(t=>t.key===paid))return;
   state.list=state.list.filter(t=>t.key!==paid);
   if(state.current===paid)state.current=null;
   if(state.list.length)sessionStorage.setItem(key,JSON.stringify(state));else sessionStorage.removeItem(key);
 }catch(e){}
})();
PAID;
    echo '<script>'.str_replace(['__ACTOR__','__PAID__'],[get_current_user_id(),wp_json_encode($o->order_key,JSON_HEX_TAG)],$cleanup).'</script>';
},5);
