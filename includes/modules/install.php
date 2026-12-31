<?php
defined('ABSPATH') || exit;
function staff1904_icon($cafe,$size){
    return '/wp-content/plugins/1904-core/assets/icon-'.($cafe?'cafe-':'').$size.'.png?v=20261212';
}
function staff1904_manifest($cafe){
    $name=$cafe?'1904 Cafe':'1904 Staff';
    $icons=[];
    foreach([192,512] as $size)$icons[]=['src'=>staff1904_icon($cafe,$size),'sizes'=>$size.'x'.$size,'type'=>'image/png','purpose'=>'any'];
    $icons[]=['src'=>staff1904_icon($cafe,$cafe?512:'maskable'),'sizes'=>'512x512','type'=>'image/png','purpose'=>'maskable'];
    return ['id'=>$cafe?'/?app=cafe':'/?source=pwa','name'=>$name,'short_name'=>$name,'lang'=>'en-NG','start_url'=>$cafe?'/?app=cafe&source=pwa':'/?source=pwa','scope'=>'/','display'=>'standalone','orientation'=>'any','background_color'=>$cafe?'#F6F3EC':'#0E1B3D','theme_color'=>$cafe?'#16302A':'#0E1B3D','icons'=>$icons];
}
add_action('init',function(){
    if(!function_exists('c1904_is_staff_site')||!c1904_is_staff_site())return;
    if(isset($_GET['c1904_manifest'])){
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache, must-revalidate');
        echo wp_json_encode(staff1904_manifest($_GET['c1904_manifest']==='cafe'),JSON_UNESCAPED_SLASHES);
        exit;
    }
    if(isset($_GET['c1904_sw'])){
        header('Content-Type: application/javascript; charset=utf-8');
        header('Service-Worker-Allowed: /');
        header('Cache-Control: no-cache, must-revalidate');
        echo 'const quick19='.wp_json_encode(function_exists('oc19_shell')?oc19_shell():null).";\n";
        echo <<<'WORKER'
self.addEventListener('push',event=>event.waitUntil((async()=>{
 let data=null;
 try{
 const sub=await self.registration.pushManager.getSubscription();
 if(sub){
 const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),2500);
 try{const r=await fetch('/?stationNotice=1',{method:'POST',credentials:'same-origin',cache:'no-store',signal:controller.signal,body:new URLSearchParams({endpoint:sub.endpoint})});if(r.ok)data=await r.json()}finally{clearTimeout(timer)}
 }
 }catch{}
 const title=data?.test?'1904 Café · Test alert':'1904 Café · New order';
 await self.registration.showNotification(title,{body:data?.test?'Phone alerts are connected. No order was placed.':(data?.ref?data.ref+' · ':'')+'Tap to open your order queue.',icon:'/wp-content/plugins/1904-core/assets/icon-cafe-192.png',vibrate:[350,100,350,100,550],tag:'1904-'+(data?.ref||Date.now()),renotify:true,requireInteraction:true});
})()));
self.addEventListener('notificationclick',event=>{
 event.notification.close();
 event.waitUntil((async()=>{
 const windows=await self.clients.matchAll({type:'window',includeUncontrolled:true});
 for(const c of windows)if(new URL(c.url).searchParams.has('station19')){await c.focus();c.postMessage('station19');return}
 await self.clients.openWindow('/?station19=1');
 })());
});
self.addEventListener('install',e=>e.waitUntil(self.skipWaiting()));
self.addEventListener('activate',e=>e.waitUntil((async()=>{
  try{await caches.delete('c1904-v3')}catch(_){}
  try{await self.registration.navigationPreload.enable()}catch(_){} // Ask for the page while this worker starts up.
  await self.clients.claim();
})()));
// Let the browser handle versioned files. Never put a staff page or a transaction in Cache Storage.
// One exception: the blank wash form and its files in "wash19" (modules/offline-wash.php). It has no customers, balances or sales.
const wash19=async key=>{try{return await(await caches.open('wash19')).match(key,{ignoreVary:true})}catch(_){}};
const page19=async e=>{let r;try{r=await e.preloadResponse}catch(_){}return r||fetch(e.request)};
const lost19=async()=>new Response('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>1904 · Offline</title><body style="margin:0;background:#0E1B3D;color:white;padding:10%;font:18px/1.5 system-ui"><h1 style="line-height:1.15">Connection lost</h1><p>Reconnect to open this page.</p><p style="display:flex;flex-wrap:wrap;gap:12px"><button onclick="location.reload()" style="font:600 16px system-ui;padding:15px 24px;border:0;border-radius:999px;background:white;color:#14181F">Try again</button>'+(await wash19('/?ow19=page')?'<a href="/?tab=log&ow19=off" style="font:600 16px system-ui;padding:14px 24px;border:1px solid #ffffff66;border-radius:999px;color:white;text-decoration:none">Log a wash offline</a>':'')+'</p>',{headers:{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'}});
self.addEventListener('fetch',e=>{
  if(e.request.method!=='GET')return;
  if(e.request.mode!=='navigate'){
    if(e.request.url.endsWith('ow19=1'))e.respondWith(wash19(e.request).then(r=>r||fetch(e.request)));
    return;
  }
  const u=new URL(e.request.url),q=u.searchParams;
  if(u.origin===self.location.origin&&u.pathname==='/'&&q.get('tab')==='log'&&!q.has('edit')&&!q.has('missed')&&!q.has('booking')&&!q.has('pv19')&&q.get('ow19')!=='copy'){
    e.respondWith((async()=>{
      const net=page19(e);net.catch(()=>{});
      if(q.get('ow19')==='off'){const r=await wash19('/?ow19=page');if(r)return r}
      const slow=new Promise(ok=>setTimeout(ok,9000)).then(()=>wash19('/?ow19=page')).then(r=>r||net);
      try{return await Promise.race([net,slow])}catch(_){return await wash19('/?ow19=page')||lost19()}
    })());return;
  }
  const home=u.origin===self.location.origin&&u.pathname==='/'&&['','?source=pwa'].includes(u.search);
  if(quick19&&u.origin===self.location.origin&&u.pathname==='/'){
    const show=()=>new Response(quick19,{headers:{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'}});
    if(u.search==='?quick19=1'){e.respondWith(show());return}
    if(u.search===''||['?tab=cafe','?app=cafe'].includes(u.search)){e.respondWith(page19(e).catch(async()=>home&&await wash19('/?ow19=page')||show()));return}
  }
  e.respondWith(page19(e).catch(async()=>home&&await wash19('/?ow19=page')||lost19()));
});
WORKER;
        exit;
    }
},0);
function staff1904_install_html($html,$cafe){
    if(!str_contains($html,'<title>')||!str_contains($html,'</html>'))return $html;
    $name=$cafe?'1904 Cafe':'1904 Staff';
    $icon=staff1904_icon($cafe,192);
    $html=preg_replace('~<link\b[^>]*\brel=["\x27](?:manifest|apple-touch-icon|icon|shortcut icon)["\x27][^>]*>|<meta name="apple-mobile-web-app-title"[^>]*>~i','',$html);
    $tags='<link rel="manifest" href="/?c1904_manifest='.($cafe?'cafe':'1').'&amp;v=4"><link rel="icon" sizes="192x192" type="image/png" href="'.$icon.'"><link rel="apple-touch-icon" sizes="180x180" href="'.staff1904_icon($cafe,180).'"><meta name="apple-mobile-web-app-title" content="'.$name.'">';
    if(!str_contains($html,'name="apple-mobile-web-app-capable"'))$tags.='<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="theme-color" content="'.($cafe?'#16302A':'#0E1B3D').'">';
    $script=<<<'APP'
<script>
(()=>{
 const name=document.querySelector('meta[name="apple-mobile-web-app-title"]').content;
 const installed=matchMedia('(display-mode: standalone)').matches||navigator.standalone;
 const apple=/iPhone|iPad|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
 const guide=apple?'Open in Safari, tap Share, then Add to Home Screen.':'Open this page in Chrome. Tap ⋮ → Add to Home screen → Install. If Android cannot install, choose Create shortcut if offered.';
 let promptEvent,busy=false,message='';
 function status(msg){
   message=msg;
   document.querySelectorAll('[data-pwa-note]').forEach(el=>{el.textContent=msg});
 }
 function ready(){
   document.querySelectorAll('[data-install-go],[data-install],[data-pwa-install]').forEach(el=>{el.hidden=false;el.disabled=false});
   document.querySelectorAll('[data-install-manual]').forEach(el=>el.hidden=true);
 }
 window.addEventListener('beforeinstallprompt',ev=>{
    if(installed)return;
    ev.preventDefault();promptEvent=ev;ready();status('');
 });
 window.addEventListener('appinstalled',()=>{
    promptEvent=null;
    status('Install requested. Check your home screen or app drawer for '+name+'. If it is missing, retry in Chrome.');
 });
 document.addEventListener('click',async e=>{
    const b=e.target.closest('[data-install-go],[data-install],[data-pwa-install]');
    if(!b||installed)return;
    e.preventDefault();e.stopImmediatePropagation();
    if(busy)return;
    if(!promptEvent){status(guide);return}
    busy=true;const pending=promptEvent;promptEvent=null;
    try{
        await pending.prompt();
        const choice=await pending.userChoice;
        status(choice.outcome==='accepted'?'Check your home screen or app drawer for '+name+'. Android may take a moment. If it is missing, retry in Chrome.':guide);
    }catch(_){status(guide)}
    finally{busy=false;document.querySelectorAll('[data-install-manual]').forEach(el=>el.hidden=false)}
 },true);
 document.addEventListener('DOMContentLoaded',()=>{
    if(!(window.C1904&&window.C1904.sw) && 'serviceWorker' in navigator)
      navigator.serviceWorker.register('/?c1904_sw=1',{scope:'/',updateViaCache:'none'}).catch(()=>status('Reconnect and reload to try installation again.'));
    if(installed)return;
    const gate=document.querySelector('[data-install-gate]');
    const target=document.querySelector('.ui-welcome__card')||(!gate&&document.querySelector('main'));
    if(target&&!document.querySelector('#cafe-form')){
        const block=document.createElement('div');
        block.className='no-print';
        block.style.cssText='margin:12px 0;display:flex;align-items:center;flex-wrap:wrap;gap:8px';
        const button=document.createElement('button');
        button.type='button';button.dataset.pwaInstall='1';button.textContent='Install '+name;
        button.style.cssText='border:1px solid #baac79;background:#fff7dd;color:#183a30;border-radius:12px;font:600 14px system-ui;padding:12px 16px;cursor:pointer';
        const logo=document.createElement('img');logo.src=document.querySelector('link[rel="apple-touch-icon"]').href;logo.width=36;logo.height=36;logo.alt='';logo.style.borderRadius='9px';block.append(logo,button);target.append(block);
    }
    for(const host of document.querySelectorAll('.ui-install__card,.ui-installbar,[data-pwa-install]')){
        const note=document.createElement('p');note.dataset.pwaNote='1';note.setAttribute('role','status');note.style.cssText='font-size:14px;line-height:1.45;max-width:36em;white-space:normal';
        if(host.matches('[data-pwa-install]'))host.after(note);else host.append(note);
    }
    if(gate){
        const help=gate.querySelector('.ui-install__help');
        if(help){const retry=document.createElement('button');retry.type='button';retry.className='ui-btn ui-btn--ghost';retry.textContent='Retry installation';retry.onclick=()=>location.reload();help.replaceChildren(retry)}
    }
    status(message);
    if(promptEvent)ready();
 });
})();
</script>
APP;
    $at=strpos($html,'<title>'); // Only the page's own title: charts carry <title> tooltips too.
    if($at!==false)$html=substr_replace($html,$tags.$script,$at,0);
    if($cafe){
        $html=str_replace(['Install the 1904 Staff app','<b>1904 Staff</b>','assets/icon-192.png" alt="" width="76"'],['Install the 1904 Cafe app','<b>1904 Cafe</b>','assets/icon-cafe-192.png" alt="" width="76"'],$html);
    }
    $html=str_replace('<b>Installed.</b>','<b>Install requested.</b>',$html);
    return $html;
}
add_action('template_redirect',function(){
    if(!function_exists('c1904_is_staff_site') || !c1904_is_staff_site() || isset($_GET['cafe_display']) || isset($_GET['k_live']) || is_feed() || is_robots() || wp_doing_ajax() || ($_SERVER['REQUEST_METHOD']??'')!=='GET')return;
    $cafe=($_GET['app']??'')==='cafe' || (($_GET['source']??'')!=='pwa' && (str_starts_with((string)($_GET['tab']??''),'cafe') || ($_GET['tab']??'')==='waiter_menu'));
    ob_start(fn($html)=>staff1904_install_html($html,$cafe));
},-250);
