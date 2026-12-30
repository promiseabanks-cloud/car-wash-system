/* 1904 Cafe customer screen: asks for a code, then shows the order as it is rung up. */
(function () {
  'use strict';
  var API = (window.C1904_DISPLAY || {}).rest || '/wp-json/c1904/v1/';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var naira = function (n) { return '₦' + Number(n || 0).toLocaleString('en-NG'); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var KEY = 'c1904-cd-code';
  var cup = '<svg viewBox="0 0 24 24"><path d="M5 8h11v6a5 5 0 0 1-5 5H10a5 5 0 0 1-5-5z"/><path d="M16 9.5h1.5a2.5 2.5 0 0 1 0 5H16"/><path d="M8 3.5c-.8 1 .8 1.6 0 2.8M12 3.5c-.8 1 .8 1.6 0 2.8"/></svg>';
  var code = '', mv = '', menu = [], promos = [], shown = '', slideIdx = 0, slideTimer = null, last = {};
  var design={}, ticket=location.hash.slice(1), pending=/^[0-9a-f]{24}$/.test(ticket), demo='', lastOK=Date.now();
  if(pending) history.replaceState(null,'',location.pathname+location.search);
  var banner=document.createElement('div');
  banner.style.cssText='position:fixed;z-index:99;top:8px;left:50%;transform:translateX(-50%);padding:8px 18px;background:#ffda65;color:#132f27;border-radius:16px;font:bold 15px sans-serif;text-align:center';
  banner.hidden=true;document.body.appendChild(banner);
  function note(msg){banner.textContent=msg;banner.hidden=!msg;}
  function safeImage(url){return /^https:\/\/([a-z0-9-]+\.)*1904solutions\.com\//i.test(url||'')?url.replace(/["<>]/g,''):'';}
  var panes = {};
  ['pair', 'idle', 'order', 'thanks', 'member'].forEach(function (k) { panes[k] = $('[data-pane=' + k + ']'); });

  function store(v) { try { if (v == null) localStorage.removeItem(KEY); else localStorage.setItem(KEY, v); } catch (e) {} }
  function saved() { try { return localStorage.getItem(KEY) || ''; } catch (e) { return ''; } }
  function post(path, body) {
    return fetch(API + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) }).then(function (r) { return r.json(); });
  }

  function show(name) {
    if (shown === name) return;
    shown = name;
    Object.keys(panes).forEach(function (k) { var p = panes[k]; p.hidden = k !== name; if (k === name) { p.classList.remove('is-in'); void p.offsetWidth; p.classList.add('is-in'); } });
    if (name === 'idle') startSlides(); else stopSlides();
  }

  /* ---- Idle: menu slides and messages ---- */
  var posterStyle=document.createElement('style');
  posterStyle.textContent=`
.cd-idle .cd-slide{position:absolute;inset:0;display:block;padding:0;animation:none;overflow:hidden}
.cd-idle .cd-foot{display:none}
.showcard{position:absolute;inset:0;overflow:hidden;background:var(--bgc);color:var(--textc);animation:revealDish .86s cubic-bezier(.6,0,.2,1) both;isolation:isolate}
.showcard:before{content:"";position:absolute;left:42%;top:-30%;width:95%;height:160%;border-radius:50%;background:repeating-conic-gradient(from 0deg at 34% 50%,#ffefb917 0deg 6deg,transparent 6deg 12deg)}
.sc-brand{position:absolute;top:6%;left:6%;font:900 min(2.8vw,5vh) "Segoe UI",sans-serif;display:flex;align-items:center;gap:.6em}
.sc-brand svg{width:1.4em;height:1.4em;fill:currentColor}
.sc-title{position:absolute;left:5.7%;top:50%;transform:translateY(-50%);width:min(41vw,76vh);overflow:visible}
.sc-title text{fill:var(--textc);font:157px Impact,"Arial Black",sans-serif;animation:scRise .72s .42s both cubic-bezier(.18,.83,.23,1)}
.sc-title text:first-child{font:italic 900 101px Georgia,serif;fill:var(--accentc);animation-delay:.27s}
.sc-title text:nth-child(3){animation-delay:.56s}
.sc-title path{fill:none;stroke:var(--accentc);stroke-width:7;stroke-dasharray:520;animation:scInk .62s .9s both}
.sc-plate{position:absolute;width:min(48vw,84vh);aspect-ratio:1;left:74%;top:50%;transform:translate(-50%,-50%)}
.sc-plate:before{content:"";position:absolute;inset:-3%;border:2px dashed var(--accentc);border-radius:50%;opacity:.68;animation:scSpin 105s linear infinite}
.sc-img{width:100%;height:100%;object-fit:contain;filter:drop-shadow(0 1.5vh 1.6vh #240d0340);animation:scServe 1.36s cubic-bezier(.12,.77,.18,1) both,scFloat 6s 1.36s ease-in-out infinite}
.sc-price{position:absolute;bottom:0;left:-5%;width:38%;aspect-ratio:1;display:grid;place-items:center;animation:scPop .68s .9s cubic-bezier(.21,1.63,.32,1) both;transform:rotate(-8deg)}
.sc-price svg{width:100%;overflow:visible}
.sc-spark{position:absolute;font-size:5vmin;color:var(--accentc);animation:scGlint 2.6s ease-in-out infinite alternate}
.sc-meter{position:absolute;left:6%;bottom:8%;width:21%;height:5px;background:#ffffff40}
.sc-meter i{display:block;height:100%;background:var(--textc);transform-origin:left;animation:scFill var(--duration) linear both}
.sc-message{position:absolute;inset:0;padding:5vmin;display:grid;place-content:center;background:#073e35;color:#fff2cf;animation:revealDish .7s both}
@keyframes scFill{from{transform:scaleX(0)}}
@keyframes scGlint{from{transform:scale(.55) rotate(-15deg)}to{transform:scale(1.2) rotate(22deg)}}
@keyframes revealDish{from{clip-path:circle(0% at 74% 50%)}to{clip-path:circle(125% at 74% 50%)}}
@keyframes scRise{from{opacity:0;transform:translateY(64px)}}
@keyframes scInk{from{stroke-dashoffset:520}}
@keyframes scSpin{to{transform:rotate(360deg)}}
@keyframes scServe{from{transform:translateX(85%) rotate(-23deg) scale(1.13)}to{transform:none}}
@keyframes scFloat{50%{transform:rotate(2deg) scale(1.025) translateY(-1%)}}
@keyframes scPop{from{transform:scale(0) rotate(18deg)}}
@media(max-aspect-ratio:6/5){
.sc-brand{top:3%;font-size:3.6vmin}.sc-plate{left:52%;top:69%;width:min(78vw,52vh)}
.sc-title{left:50%;top:23%;width:min(61vw,37vh);transform:translate(-50%,-50%)}
.showcard:before{left:-15%;top:39%;width:140%;height:100%;background-position:center}
.sc-meter{bottom:2%;left:25%;width:50%}.sc-price{left:-8%}
}
@media(prefers-reduced-motion:reduce){.showcard,.showcard *,.sc-plate:before,.sc-message{animation:none!important}}
`;
  document.head.appendChild(posterStyle);
  var missingPhotos=new Set();
  function slides(){
    var items=menu.flatMap(g=>g.items).filter(it=>it.photo&&!it.out&&!missingPhotos.has(it.photo));
    var feature=(design.feature||'').trim().toLowerCase();
    if(feature)items.sort((a,b)=>Number(b.name.toLowerCase()===feature)-Number(a.name.toLowerCase()===feature));
    var out=items.map((item,index)=>({item,index}));
    promos.forEach((msg,i)=>out.splice(Math.min(out.length,2+3*i),0,{msg}));
    if(design.promo||design.image)out.push({msg:design.promo||design.brand||'1904 Cafe',art:design.image});
    if(design.welcome||design.logo)out.unshift({msg:design.welcome||'Welcome',art:design.logo});
    return out.length?out:[{msg:'Welcome to 1904 Café'}];
  }
  function poster(it,index){
    var name=it.name.trim(),words=name.split(/\s+/),lead=words.length>=3?words.shift():'1904',end=words.length>1?words.pop():'',mid=words.join(' ');
    var palettes=[['#073e35','#fff2cf','#ffbd38','#ffbf33','#132e26'],['#ffb83c','#6b1920','#922327','#841d24','#fff4d3'],['#86251d','#fff2cf','#ffc34e','#ffc34e','#5b130a'],['#193655','#fff2cf','#ffbc53','#ffbc53','#142944']];
    var known=['Sticky Teriyaki Wings','1904 Waffle Combo','Suya Buttermilk Wings','Firehouse Burger'].indexOf(name);
    var [bg,fg,accent,badge,price]=palettes[known>=0?known:index%4];
    var points=Array.from({length:44},(_,i)=>{var r=i%2?91:99;return (100+r*Math.cos(i*Math.PI/22))+','+(100+r*Math.sin(i*Math.PI/22));}).join(' ');
    return `<div class="showcard" style="--bgc:${bg};--textc:${fg};--accentc:${accent};--duration:${design.seconds||7}s">
      <div class="sc-brand"><svg viewBox="0 0 50 50"><path d="M2 17h36v12Q38 42 20 42T2 29Z"/><path fill="none" stroke="currentColor" stroke-width="4" d="M36 20Q56 25 36 34M0 46H44M12 12l4-9M21 12l4-9M30 12l4-9"/></svg>${esc(design.brand||'1904 CAFÉ')}</div>
      <svg class="sc-title" viewBox="0 0 530 480" aria-label="${esc(name).replace(/"/g,'&quot;')}">
        <text x="4" y="103" textLength="${Math.min(490,lead.length*51)}" lengthAdjust="spacingAndGlyphs" rotate="-5">${esc(lead)}</text>
        <text x="0" y="252" textLength="${Math.min(502,mid.length*81)}" lengthAdjust="spacingAndGlyphs">${esc(mid.toUpperCase())}</text>
        <text x="0" y="399" textLength="${Math.max(1,Math.min(494,end.length*76))}" lengthAdjust="spacingAndGlyphs">${esc(end.toUpperCase())}</text>
        <path d="M4 448 Q195 414 421 426 M6 461 Q130 435 334 438"/>
      </svg>
      <div class="sc-plate"><img class="sc-img" alt=""><span class="sc-price"><svg viewBox="0 0 200 200"><polygon points="${points}" fill="${badge}"/><circle cx="100" cy="100" r="85" stroke="${price}" fill="none"/><text x="100" y="113" text-anchor="middle" textLength="145" lengthAdjust="spacingAndGlyphs" fill="${price}" style="font:900 38px 'Segoe UI',sans-serif">${naira(it.price)}</text></svg></span></div>
      <span class="sc-spark" style="left:40%;top:17%">✦</span><span class="sc-spark" style="left:94%;top:9%;animation-delay:-1s">✦</span><span class="sc-spark" style="left:46%;top:61%;animation-delay:-2s">✦</span><div class="sc-meter"><i></i></div></div>`;
  }
  function nextSlide(){
    var list=slides(),s=list[slideIdx++%list.length],el=$('[data-slide]');
    var box=document.createElement('div');
    box.innerHTML=s.item?poster(s.item,s.index):'<div class="sc-message"><div class="cd-msg"><div>'+(safeImage(s.art)?'<img style="max-width:75vw;max-height:38vh;object-fit:contain;display:block;margin:0 auto 1rem" src="'+safeImage(s.art)+'">':'')+'<b>'+esc(s.msg)+'</b><small>'+esc(design.brand||'1904 Cafe')+'</small></div></div></div>';
    var node=box.firstElementChild,old=el.lastElementChild;
    if(s.item){
      var photo=node.querySelector('img');
      photo.onerror=function(){missingPhotos.add(s.item.photo);if(shown==='idle'&&el.lastElementChild===node)nextSlide();};
      photo.src=s.item.photo;
    }
    el.appendChild(node);
    if(old)setTimeout(()=>old.remove(),930);
    var next=list[slideIdx%list.length];if(next.item){var pre=new Image();pre.src=next.item.photo;}
  }
  function startSlides(){stopSlides();slideIdx=0;nextSlide();slideTimer=setInterval(nextSlide,(design.seconds||7)*1000);}
  function stopSlides(){if(slideTimer){clearInterval(slideTimer);slideTimer=null;} $('[data-slide]').replaceChildren();}
  /* ---- Order and thank-you ---- */
  var salute=document.createElement('style');
  salute.textContent=`
  .cd-order__list h2.cx-greeting{font-size:clamp(19px,4vmin,58px);line-height:1.12;overflow-wrap:anywhere}
  .cx-greeting span{display:block;font:600 .68em/1.35 "DM Sans",sans-serif;margin-top:.5em;color:#405651}
  .cd-thanks h1{font-size:clamp(22px,5.6vmin,78px);line-height:1.1;max-width:90vw;overflow-wrap:anywhere;text-wrap:balance}
  .cd-thanks h1 strong{display:block;font:italic 800 1.06em Georgia,serif;color:#ffcb55;margin-top:.22em}
  .cd-thanks .cd-receipt{max-height:31vh;overflow:auto;max-width:min(88vw,74vmin);font-size:max(12px,1.9vmin)}
  .cd-thanks .cd-receipt .t{position:sticky;bottom:0;background:var(--cream)}
  .cd-thanks .cd-thanks__tick{width:10vmin;height:10vmin}
  .cd-thanks{background:radial-gradient(ellipse at top,#175947,#073e35);gap:1.6vmin;overflow:hidden}
  .cd-thanks>*{z-index:1}
  .cd-thanks h1,.cx-greeting{animation:scRise .56s both}
  .cd-thanks h1 strong{animation:cxCheer .78s .35s cubic-bezier(.2,1.45,.32,1) both}
  .cd-thanks i.cx-party{position:absolute;pointer-events:none;z-index:0;top:-5vh;left:var(--x);width:1.1vmin;height:2.3vmin;background:var(--conf);animation:cxFall var(--speed) var(--wait) ease-in both}
  @keyframes cxFall{0%{transform:translate(0,-5vh) rotate(0)}100%{transform:translate(var(--drift),115vh) rotate(680deg)}}
  @keyframes cxCheer{from{transform:scale(.56);opacity:0}}
  @media(prefers-reduced-motion:reduce){.cd-thanks i.cx-party{display:none}.cd-thanks h1,.cd-thanks h1 strong,.cx-greeting{animation:none}}
  `;
  document.head.appendChild(salute);
  var greeting=$('[data-pane=order] h2'),thanksTitle=$('[data-pane=thanks] h1');
  greeting.classList.add('cx-greeting');
  var welcomePane=document.createElement('section');
  welcomePane.className='cd-pane';welcomePane.hidden=true;
  welcomePane.style.cssText='text-align:center;place-content:center;padding:6vmin;background:radial-gradient(circle at 50% 45%,#20614c,#073e35);overflow-wrap:anywhere';
  welcomePane.innerHTML='<div style="font-weight:800;font-size:4vmin">1904 CAFÉ</div><h1 style="font-size:clamp(28px,10vmin,140px);line-height:1.14;color:#ffcb55;max-width:90vw"></h1><div style="font-size:3.4vmin;margin-top:3vmin">Your order will appear here.</div>';
  panes.idle.parentNode.appendChild(welcomePane);panes.welcome=welcomePane;
  function sayOrder(name){
    greeting.textContent=name?'Welcome, '+name+'!':'Welcome to 1904 Café';
    var label=document.createElement('span');label.textContent=name?'Here’s your order':'Your order';greeting.appendChild(label);
  }
  function wish(lines){
    if(!lines.length||lines.length>2)return 'Enjoy your order!';
    var words=lines.map(function(l){
      var name=l.name.toLowerCase().trim(),group=menu.find(g=>g.items.some(i=>i.name===l.name)),cat=group?group.cat.toLowerCase():'';
      var single=l.qty===1;
      if(name==='hot chocolate')return single?'hot chocolate':'hot chocolates';
      if(/chocolates?|truffles?|pralines?/.test(name)&&!/waffles?|pancakes?|cake|cookies?/.test(name))return single?'chocolate':'chocolates';
      if(/drinks|beverages|smoothies|coffees/.test(cat)||/coffee|latte|water|juice|shake|espresso|tea\b|cappuccino|frappe/.test(name))return single?'drink':'drinks';
      if(/waffle/.test(name))return 'waffles';
      if(/pancakes?/.test(name))return 'pancakes';
      if(/doughnut/.test(name))return single?'doughnut':'doughnuts';
      if(/pie$/.test(name))return single?'pie':'pies';
      if(/wings/.test(name))return 'wings';
      if(/burger/.test(name))return single?'burger':'burgers';
      if(/fries/.test(name))return 'fries';
      if(/pastries|snacks/.test(cat))return single?'snack':'snacks';
      return 'meal';
    });
    if(words.length===2 && words[0].replace(/s$/,'')===words[1].replace(/s$/,'')){
      var w=words[0];return 'Enjoy your '+(w.endsWith('s')||w==='meal'?w:w+'s')+'!';
    }
    return 'Enjoy your '+words.join(' and ')+'!';
  }
  function celebrate(t){
    thanksTitle.textContent=(design.thanks||'Thank you for your order').replace(/[.!]+$/,'')+(t.first?', '+t.first:'')+'!';
    var line=document.createElement('strong');line.textContent=wish(t.lines);thanksTitle.appendChild(line);
    panes.thanks.querySelectorAll('.cx-party').forEach(e=>e.remove());
    for(var j=0;j<40;j++){
      var piece=document.createElement('i');piece.className='cx-party';
      piece.style.cssText='--x:'+(j*37%101)+'%;--speed:'+(2.6+Math.random()*2)+'s;--wait:'+Math.random()+'s;--drift:'+(Math.random()*28-14)+'vw;--conf:'+['#ffcb55','#8cdeba','#fff1bc','#ff8865'][j%4];
      panes.thanks.appendChild(piece);
    }
  }
  function renderOrder(o) {
    var key = JSON.stringify(o); if (last.order === key) return; last.order = key; sayOrder(o.first);
    var box = $('[data-lines]');
    box.innerHTML = o.lines.map(function (l) {
      return '<div class="cd-line"><span class="cd-thumb">' + (l.photo ? '<img src="' + esc(l.photo) + '" alt="">' : cup) + '</span><span class="cd-line__n"><b>' + esc(l.name) + '</b><small>' + l.qty + ' × ' + naira(l.price) + '</small></span><span class="cd-line__p">' + naira(l.line) + '</span></div>';
    }).join('');
    var t = $('[data-total]'), nt = naira(o.total);
    if (t.textContent !== nt) { t.textContent = nt; t.classList.remove('is-bump'); void t.offsetWidth; t.classList.add('is-bump'); }
    $('[data-count]').textContent = o.count + (o.count === 1 ? ' item' : ' items');
  }
  function renderThanks(t) {
    var key = JSON.stringify(t); if (last.thanks === key) return; last.thanks = key; celebrate(t);
    $('[data-thanks-paid]').textContent = naira(t.total) + ' paid · ' + t.method;
    $('[data-thanks-receipt]').innerHTML = '<div><span>Receipt</span><span>' + esc(t.no) + '</span></div>' + t.lines.map(function (l) { return '<div><span>' + l.qty + ' × ' + esc(l.name) + '</span><span>' + naira(l.line) + '</span></div>'; }).join('') + '<div class="t"><span>TOTAL</span><span>' + naira(t.total) + '</span></div>';
  }

  /* Members checking in and out: the code, then a short hello or goodbye to each person who scans it. */
  function renderMember(m) {
    var q = $('[data-member-qr]'), hi = $('[data-member-hi]'), h = m.hi, ok = h && /^(in|back|out)$/.test(h.status);
    if (q.getAttribute('d') !== m.qr) q.setAttribute('d', m.qr);
    if (!h) { hi.hidden = true; last.hi = ''; return; }
    if (last.hi === h.n) return;
    last.hi = h.n;
    hi.classList.toggle('is-no', !ok); hi.classList.toggle('is-out', !!h && h.status === 'out');
    $('[data-member-name]').textContent = ({ 'in': 'Welcome, ', back: 'Welcome back, ', out: 'See you soon, ' }[h.status] || 'Hello, ') + h.first + '!';
    $('[data-member-words]').textContent = ok ? (h.status === 'out' ? 'You are checked out · ' : '') + h.words + ' · ' + h.washes + (h.washes === 1 ? ' free car wash' : ' free car washes') : 'Please ask at the counter about your membership.';
    hi.hidden = true; void hi.offsetWidth; hi.hidden = false;
  }

  /* ---- Talking to the server ---- */
  function register() {
    return post('cafe-screen/register', { code: code }).then(function (r) { if (r && r.code) { code = r.code; store(code); $('[data-code]').textContent = code; } });
  }
  function claim(){
    if(!pending)return;
    pending=false;
    return post('cafe-screen/hub/claim',{code:code,token:ticket}).then(function(r){
      if(!r.ok)note('Use the code below to link manually');
    }).catch(function(){note('Use the code below to link manually');});
  }
  setInterval(function(){if(Date.now()-lastOK>20000){note('Connection lost · retrying'); if(shown==='thanks'||shown==='order'||shown==='member')show('idle');}},4000);
  function tick() {
    if (!code) return register().then(schedule, schedule);
    fetch(API + 'cafe-screen/state?display=1&code=' + encodeURIComponent(code) + '&mv=' + encodeURIComponent(mv), { cache: 'no-store' })
      .then(function (r) { if(!r.ok)throw Error();return r.json(); })
      .then(function (s) {
        if(!s || typeof s.known!=='boolean')throw Error();
        lastOK=Date.now();
        if(!s.known) { note('Renewing screen code'); code = ''; store(null); shown = ''; last = {}; return register(); }
        if(pending && s.paired){pending=false;note('Already linked · unlink on the original counter first');}
        if(!s.paired && pending)return claim();
        if(s.paired){
          if(JSON.stringify(design)!==JSON.stringify(s.design||{})){
            design=s.design||{};
            last.thanks='';
            if(shown==='idle')startSlides();
          }
          if(s.demo!==demo && s.demo==='idle' && shown==='idle')startSlides();
          demo=s.demo||'';
          note(demo?'TEST · No payment taken':'');
          if(demo==='order'||demo==='thanks'){
            var sample={first:'Alex',no:'TEST',method:'Simulation',count:1,total:3500,lines:[{name:'Sample coffee',qty:1,price:3500,line:3500}]};
            s.state=demo;s[demo]=sample;
          }
        }else if(banner.textContent.indexOf('Connection lost')===0||demo){note('');demo='';}
        if (s.menu) { missingPhotos.clear();menu = s.menu; promos = s.promos || []; mv = s.mv; if (shown === 'idle') startSlides(); } else { mv = s.mv; }
        $('[data-code]').textContent = code;
        if (!s.paired) {if(banner.textContent==='Renewing screen code')note('');show('pair');}
        else if (s.state === 'member' && s.member) { renderMember(s.member); show('member'); }
        else if(s.state==='welcome' && s.welcome){welcomePane.querySelector('h1').textContent='Welcome, '+s.welcome+'!';show('welcome');}
        else if (s.state === 'order' && s.order) { renderOrder(s.order); show('order'); }
        else if (s.state === 'thanks' && s.thanks) { renderThanks(s.thanks); show('thanks'); }
        else show('idle');
      })
      .catch(function () {})
      .then(schedule);
  }
  function schedule() { setTimeout(tick, 1500); }

  /* ---- Small things ---- */
  function clock() { var d = new Date(), h = String(d.getHours()).padStart(2, '0'), m = String(d.getMinutes()).padStart(2, '0'); document.querySelectorAll('[data-clock]').forEach(function (e) { e.textContent = h + ':' + m; }); }
  setInterval(clock, 15000); clock();
  document.addEventListener('click', function () { var d = document.documentElement; if (!document.fullscreenElement && d.requestFullscreen) d.requestFullscreen().catch(function () {}); });
  var ct; document.addEventListener('mousemove', function () { document.body.classList.add('show-cursor'); clearTimeout(ct); ct = setTimeout(function () { document.body.classList.remove('show-cursor'); }, 3000); });
  if ('wakeLock' in navigator) { try { navigator.wakeLock.request('screen').catch(function () {}); } catch (e) {} }

  code = saved();
  tick();
})();
