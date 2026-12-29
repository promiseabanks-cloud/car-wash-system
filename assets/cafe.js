/* 1904 Cafe counter: tap items, review the order, take payment, print or share the receipt. */
(function () {
  'use strict';
  var C = window.C1904 || {};
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var naira = function (n) { return '₦' + Number(n || 0).toLocaleString('en-NG'); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var vibrate = function () { if (navigator.vibrate) { try { navigator.vibrate(8); } catch (e) {} } };
  var KEY = 'c1904-cafe-cart';
  var store = {
    get: function () { try { return JSON.parse(sessionStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } },
    set: function (v) { try { sessionStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {} },
    clear: function () { try { sessionStorage.removeItem(KEY); } catch (e) {} }
  };

  /* ---------- Customer screen link (per device) ---------- */
  var SKEY = 'c1904-cafe-screen';
  function screenCode() { try { return localStorage.getItem(SKEY) || ''; } catch (e) { return ''; } }
  function setScreenCode(v) { try { if (v) localStorage.setItem(SKEY, v); else localStorage.removeItem(SKEY); } catch (e) {} }
  function api(path, body) {
    return fetch(C.rest + 'cafe-screen/' + path, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, data: j }; }); });
  }

  var linker = $('[data-cafe-linker]');
  function screenQr(url) {
    // QR version 4-L, one Reed-Solomon block, byte mode, mask 0.
    if(url.length>78 || /[^\x20-\x7e]/.test(url)) throw Error('Use the six-character code for this address.');
    var bits=[],data=[],n=33,m=Array.from({length:n},()=>Array(n).fill(null));
    function push(x,len){for(let i=len-1;i>=0;i--)bits.push((x>>i)&1);}
    push(4,4);push(url.length,8);
    for(let ch of url)push(ch.charCodeAt(0),8);
    push(0,4);
    while(bits.length)data.push(parseInt(bits.splice(0,8).join(''),2));
    for(let i=0;data.length<80;i++)data.push(i%2?17:236);
    function mul(a,b){let v=0;while(b){if(b&1)v^=a;b>>=1;a=(a<<1)^((a&128)?285:0);}return v;}
    let g=[1],root=1;
    for(let i=0;i<20;i++){let t=g.concat(0);g.forEach((v,j)=>t[j+1]^=mul(v,root));g=t;root=mul(root,2);}
    let ecc=Array(20).fill(0);
    for(let b of data){let f=b^ecc.shift();ecc.push(0);for(let j=0;j<20;j++)ecc[j]^=mul(f,g[j+1]);}
    data.concat(ecc).forEach(b=>push(b,8));
    for(let i=0;i<n;i++)m[6][i]=m[i][6]=1-i%2;
    for(let [x,y] of [[3,3],[29,3],[3,29],[26,26]]) {
      let align=x===26,r=align?2:4;
      for(let i=-r;i<=r;i++)for(let j=-r;j<=r;j++){
        let d=Math.max(Math.abs(i),Math.abs(j));
        if(m[y+j] && x+i>=0 && x+i<n)m[y+j][x+i]=+(align?d!==1:d!==2&&d!==4);
      }
    }
    for(let i=0;i<15;i++){
      let b=(0x77c4>>i)&1;
      if(i<8)m[i<6?i:i+1][8]=m[8][32-i]=b;
      else m[8][i===8?7:14-i]=m[18+i][8]=b;
    }
    m[25][8]=1;
    let up=true,k=0;
    for(let x=32;x>0;x-=2){
      if(x===6)x--;
      for(let i=0;i<n;i++){let y=up?32-i:i;for(let a=x;a>=x-1;a--)if(m[y][a]===null)m[y][a]=(bits[k++]||0)^+((a+y)%2===0);}
      up=!up;
    }
    let canvas=document.createElement('canvas');canvas.width=canvas.height=246;
    let ctx=canvas.getContext('2d');ctx.fillStyle='white';ctx.fillRect(0,0,246,246);ctx.fillStyle='black';
    m.forEach((row,y)=>row.forEach((b,x)=>{if(b)ctx.fillRect((x+4)*6,(y+4)*6,6,6);}));
    return canvas;
  }
  async function hub(op,body){
    var r=await api('hub/'+op,body);
    if(!r.ok)throw Error(r.data.message||'Reload the counter and try again.');
    return r.data;
  }
  function presence(s){
    if(!s.linked)return 'Link expired · pair again';
    if(s.age==null)return 'Waiting for display · reload the customer page';
    return (s.age<=20?'Online':'Offline')+' · last seen '+(s.age<60?s.age+'s':Math.floor(s.age/60)+' min')+' ago';
  }
  if(linker) (function(){
    var url=linker.querySelector('a[target="_blank"]').href;
    var layout=document.createElement('style');
    layout.textContent=[
      '.ds{max-width:760px;margin:auto;line-height:1.5}.ds [hidden]{display:none!important}',
      '.ds .ui-card{padding:clamp(14px,3vw,24px);margin:14px 0}.ds h2,.ds h3,.ds p{margin:0 0 10px}.ds summary{font-weight:700;cursor:pointer;padding:6px 0}',
      '.ds .row{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px}.ds button{cursor:pointer;border:1px solid var(--line,#ccc);border-radius:12px;padding:12px 15px;font:inherit;font-weight:650;color:inherit;background:transparent}',
      '.ds .go{background:#105444;color:white;border-color:#105444}.ds button:hover{box-shadow:inset 0 0 0 2px #c29943}.ds .choice{flex:1 1 170px;text-align:left}.ds .choice small{display:block;font-weight:400;margin-top:5px}',
      '.ds canvas{max-width:100%;height:auto;display:block;margin:auto}.ds code{overflow-wrap:anywhere;user-select:all}.ds label{display:grid;gap:4px;margin:12px 0;font-weight:600}',
      '.ds input,.ds select{background:transparent;color:inherit;border:1px solid var(--line,#aaa);padding:12px;border-radius:10px;font:inherit;width:100%;box-sizing:border-box}.ds option{color:#142e25;background:white}',
      '.ds [data-status]{display:block;padding:10px 14px;background:#ffcb451f;border-radius:10px;font-weight:bold}.ds [data-status].on{background:#39ba8526}.ds [role=status]{font-weight:600;overflow-wrap:anywhere}.ds li{margin:8px 0}.ds .manual{letter-spacing:.2em;text-transform:uppercase;font-size:20px}.ds .sample{padding:22px;background:#10372f;color:white;text-align:center;border-radius:12px;margin-top:12px;overflow-wrap:anywhere}'
    ].join('');
    document.head.appendChild(layout);
    linker.classList.add('ds');
    linker.innerHTML=[
      '<h2>Customer display</h2><p>Show customers their order and total as you add items.</p>',
      '<div data-start class="ui-card"><h3>Where will customers see the order?</h3><div class="row">',
      '<button class="choice go" data-monitor>Second monitor<small>Open a window on this PC</small></button>',
      '<button class="choice" data-scan>Tablet or phone<small>Scan a QR code to connect</small></button>',
      '<button class="choice" data-manual>Use a code<small>Any device with a browser</small></button></div>',
      '<div data-invite hidden></div><div data-entry hidden><p>Open this address on the customer device</p><code></code>',
      '<label>Six-character code on the display<input class="manual" autocomplete="off" maxlength="6" placeholder="ABC123"></label><button class="go" data-pair>Link screen</button></div></div>',
      '<div data-connected class="ui-card" hidden><h3 data-title>Linked display</h3><span data-status></span><div class="row"><button data-check>Check connection</button><button data-reopen>Reopen on this PC</button><button data-remove>Disconnect</button></div>',
      '<p style="margin-top:14px">For a separate tablet, reopen its original browser. It reconnects automatically while the link is valid.</p>',
      '<h3>Test the customer screen</h3><p>Only when idle. Tests run for 15 seconds and never create a sale.</p>',
      '<div class="row"><button class="go" data-mode="order">Sample order</button><button data-mode="thanks">Payment &amp; thanks</button><button data-mode="idle">Menu &amp; offers</button><button data-mode="clear">End test</button></div></div>',
      '<p role="status" aria-live="polite"></p>',
      '<details class="ui-card" data-guide><summary>Setup guide · connect and troubleshoot</summary>',
      '<ol><li><b>Second monitor</b> — Connect it to the counter PC. On Windows press Win + P and select Extend. Choose Second monitor above, allow the window, drag it to the customer monitor and tap once for full screen. Keep the cashier window on the staff side.</li>',
      '<li><b>Android or iPad</b> — Choose Tablet or phone. Scan the QR with the camera, open the link in the regular browser and leave the Screen tab open on the counter. The QR expires in two minutes. Tap the display for full screen if supported. Keep it powered and awake.</li>',
      '<li><b>Another computer or manual setup</b> — Open <code></code> on the customer device. Choose Use a code here and enter its six characters. No staff login is needed on the display.</li>',
      '<li><b>Verify</b> — Reload an existing customer display once after an update. Wait for Online. Run Sample order and check the correct display shows the test banner. Try Payment &amp; thanks, then End test. Go back to Counter.</li>',
      '<li><b>Offline?</b> Check internet and power. Reload the display in the same browser, then Check connection. Avoid private browsing. If the link expired or a new code appears, disconnect here and link again. Disconnect before moving devices between outlets.</li></ol></details>',
      '<details class="ui-card" data-manage hidden><summary>Display name and outlet</summary><label>Screen name<input data-name maxlength="48" placeholder="Front counter"></label><label>Outlet<select></select></label><button data-save>Save display</button></details>',
      '<details class="ui-card" data-design hidden><summary>Outlet slides and branding</summary><p data-scope></p><p>Leave fields blank to use defaults. Use image links from the 1904 media library.</p><div data-fields></div><div class="row"><button data-preview>Preview text here</button><button class="go" data-publish>Save outlet design</button></div><div class="sample" hidden></div></details>'
    ].join('');
    var q=s=>linker.querySelector(s),msg=t=>q('[role=status]').textContent=t;
    linker.querySelectorAll('code').forEach(e=>e.textContent=url);
    var fields={brand:'Brand name',logo:'Logo URL',welcome:'Welcome message',thanks:'Thank-you heading',promo:'Promotion',image:'Promotion image URL',feature:'Featured item · exact menu name',seconds:'Seconds per slide · 5 to 60'};
    Object.entries(fields).forEach(([key,label])=>{
      var l=document.createElement('label'),i=document.createElement('input');
      l.textContent=label;i.name=key;i.maxLength=key==='logo'||key==='image'?500:100;
      if(key==='seconds'){i.type='number';i.min=5;i.max=60;}
      l.appendChild(i);q('[data-fields]').appendChild(l);
    });
    var serial=0, busy=false;
    function report(e){msg(e.message||'Check your connection and retry.');}
    function bind(sel,fn){q(sel).onclick=()=>{msg('');Promise.resolve().then(fn).catch(report);};}
    async function refresh(detail){
      var code=screenCode();
      q('[data-start]').hidden=!!code;q('[data-connected]').hidden=!code;
      if(!code){q('[data-design]').hidden=q('[data-manage]').hidden=true;return;}
      try{
        var s=await hub('status',{code,detail});
        if(code!==screenCode())return;
        q('[data-status]').textContent=presence(s);
        q('[data-status]').classList.toggle('on',s.linked&&s.age!==null&&s.age<=20);
        if(!detail)return;
        q('[data-title]').textContent=[s.name||'Customer screen',s.outlets[s.outlet],code].join(' · ');
        q('[data-manage]').hidden=q('[data-design]').hidden=!s.manager||!s.linked;
        if(s.manager&&s.linked){
          q('[data-name]').value=s.name;
          var select=q('select');select.replaceChildren();
          Object.keys(s.outlets).forEach(id=>select.add(new Option(s.outlets[id],id)));
          select.value=s.outlet;select.disabled=!s.admin;
          q('[data-scope]').textContent='Applies to all screens using '+s.outlets[s.outlet]+'.';
          q('[data-fields]').querySelectorAll('input').forEach(i=>{i.value=s.design[i.name]||(i.name==='seconds'?9:'');i.parentNode.hidden=!s.admin&&['brand','logo'].includes(i.name);});
        }
      }catch(e){q('[data-status]').textContent='Status unavailable · reload to retry';report(e);}
    }
    async function pair(code){
      if(busy||screenCode())return;
      if(!/^[A-Z2-9]{6}$/.test(code))throw Error('Enter all six characters shown on the display.');
      busy=true;
      try{
        localStorage.setItem('cxds_check','1');localStorage.removeItem('cxds_check');
        var r=await api('pair',{code});
        if(!r.ok||!r.data.ok)throw Error(r.data.message||'Check the display code.');
        setScreenCode(code);serial++;msg('Linked. Run a sample order to confirm the display.');await refresh(true);
      }finally{busy=false;}
    }
    function manual(){serial++;q('[data-invite]').hidden=true;q('[data-entry]').hidden=false;q('.manual').focus();}
    bind('[data-manual]',manual);
    var input=q('.manual');
    input.oninput=()=>input.value=input.value.toUpperCase().replace(/[^A-Z0-9]/g,'');
    input.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();q('[data-pair]').click();}};
    bind('[data-pair]',()=>pair(input.value.trim().toUpperCase()));
    async function invite(monitor){
      var seq=++serial,box=q('[data-invite]'),win=monitor?window.open('','_blank','popup,width=960,height=680'):null;
      if(monitor&&!win)throw Error('Allow pop-ups for this site, or choose Use a code.');
      if(win)win.opener=null;
      q('[data-entry]').hidden=true;box.hidden=false;box.textContent='Preparing secure link…';
      var token=(await hub('invite',{})).token,link=url+'#'+token;
      if(seq!==serial)return;
      box.replaceChildren();
      if(win)win.location.replace(link);else box.appendChild(screenQr(link));
      var hint=document.createElement('p');box.appendChild(hint);
      var end=Date.now()+120000;
      while(seq===serial && !screenCode() && Date.now()<end){
        hint.textContent=(monitor?'Move the new window to the customer monitor.':'Scan with the customer tablet and open the link.')+' Waiting · '+Math.ceil((end-Date.now())/1000)+'s';
        await new Promise(resolve=>setTimeout(resolve,2200));
        if(seq!==serial||screenCode())return;
        var r;try{r=await hub('wait',{token});}catch(e){box.textContent='Start a new link or use the code.';throw e;}
        if(seq!==serial)return;
        if(r.code){await pair(r.code);return;}
      }
      if(seq===serial)box.textContent='Link expired. Choose a device again.';
    }
    bind('[data-monitor]',()=>invite(true));bind('[data-scan]',()=>invite(false));
    bind('[data-check]',()=>refresh(true));
    bind('[data-reopen]',()=>{
      if(localStorage.getItem('c1904-cd-code')!==screenCode())throw Error('Reopen the display on its original device, or disconnect and link this PC.');
      window.open(url,'_blank','noopener,popup,width=960,height=680');
    });
    bind('[data-remove]',async()=>{
      if(!confirm('Disconnect this screen and return it to pairing mode?'))return;
      var r=await api('unpair',{code:screenCode()});
      if(!r.ok||!r.data.ok)throw Error('Could not disconnect. Reload and try again.');
      setScreenCode('');serial++;input.value='';q('[data-invite]').hidden=true;await refresh(true);msg('Disconnected.');
    });
    linker.querySelectorAll('[data-mode]').forEach(b=>b.onclick=async()=>{
      try{await hub('test',{code:screenCode(),mode:b.dataset.mode});msg(b.dataset.mode==='clear'?'Test cleared.':'Test requested. Check the customer screen.');}catch(e){report(e);}
    });
    bind('[data-save]',async()=>{await hub('name',{code:screenCode(),name:q('[data-name]').value,outlet:q('select').value});await refresh(true);msg('Display saved.');});
    function designValues(){
      var obj={code:screenCode()};
      q('[data-fields]').querySelectorAll('input').forEach(i=>obj[i.name]=i.value.trim());
      return obj;
    }
    bind('[data-preview]',()=>{var d=designValues();q('.sample').hidden=false;q('.sample').textContent=[d.brand||'1904 Cafe',d.welcome||'Welcome',d.promo,d.feature,d.thanks||'Thank you!'].filter(Boolean).join(' · ');});
    bind('[data-publish]',async()=>{await hub('design',designValues());msg('Outlet design saved.');q('[data-publish]').textContent='Saved ✓';setTimeout(()=>q('[data-publish]').textContent='Save outlet design',2500);});
    refresh(true);setInterval(()=>{if(!document.hidden&&screenCode())refresh(false);},10000);
    window.addEventListener('storage',e=>{if(e.key===SKEY)refresh(true);});
    })();
  if(!linker && screenCode() && document.querySelector('[data-cafe-screen-chip] span')){
    var watchDisplay=async function(){
      var c=screenCode(),label=document.querySelector('[data-cafe-screen-chip] span');
      if(!c||document.hidden||!label)return;
      try{
        var health=await hub('status',{code:c});
        if(screenCode()===c)label.textContent='Display · '+presence(health);
      }catch(e){label.textContent='Display · status unavailable';}
    };
    watchDisplay();setInterval(watchDisplay,15000);
  }

  // Shared staff guide, independent of manager-only administration.
  (function () {
    var nav = document.querySelector('.cx-rail .cx-nav');
    var main = document.querySelector('main.cx-main');
    if (!main || !nav) return;
    var css = document.createElement('style');
    css.textContent = [
      '.cx-nav .pg-open{background:transparent;border:0;cursor:pointer;font-family:inherit;text-align:left}',
      '.cx-nav .pg-open:hover{background:#ffffff12}',
      '.pg-mobile{display:block;margin:6px 0 10px auto;padding:8px 12px;border:1px solid currentColor;border-radius:12px;background:transparent;color:inherit;font:600 14px system-ui;cursor:pointer}',
      '@media(min-width:900px){.pg-mobile{display:none}}',
      '#pg-guide{width:min(92vw,540px);max-height:85dvh;overflow:auto;overscroll-behavior:contain;margin:auto;padding:0;border:none;border-radius:18px;background:#fffdf8;color:#183831;font:15px/1.5 system-ui,sans-serif;text-align:left}',
      '#pg-guide::backdrop{background:#061f1ac4}',
      '#pg-guide .pg-head{position:sticky;top:0;background:#103c33;color:white;padding:16px 20px;display:flex;align-items:center;justify-content:space-between;gap:10px}',
      '#pg-guide .pg-head strong{display:block;font-size:20px;color:white}',
      '#pg-guide button{background:white;color:#103c33;padding:9px 14px;border:0;border-radius:12px;cursor:pointer;font-weight:700}',
      '#pg-guide section{padding:16px 20px;border-bottom:1px solid #dedfd6}',
      '#pg-guide h3{font:700 16px/1.4 system-ui;color:#103c33;margin:0 0 6px}',
      '#pg-guide p{margin:5px 0;color:inherit;font:inherit}',
      '#pg-guide dl{background:#eff4ed;border-radius:10px;margin:12px 0;padding:6px 12px}',
      '#pg-guide dl div{display:flex;justify-content:space-between;gap:12px;padding:6px 0}',
      '#pg-guide dd{margin:0;text-align:right;font-weight:700}',
      '@media print{.pg-open,.pg-mobile,#pg-guide{display:none!important}}'
    ].join('');
    document.head.appendChild(css);
    var guide = document.createElement('dialog');
    guide.id = 'pg-guide';
    guide.setAttribute('aria-labelledby','pg-title');
    guide.innerHTML = [
      '<div class="pg-head"><div><small>CAFÉ SETTINGS</small><strong id="pg-title">Receipt printer setup</strong></div><button type="button" autofocus>Close</button></div>',
      '<section><h3>1. Connect the Xprinter XP-80</h3><p>Load an 80 mm roll, switch on the printer and connect it to the counter PC. In Windows, search for <b>Printers &amp; scanners</b>. Select Xprinter XP-80, then Manage if shown, and open <b>Printing preferences</b>. If it is missing, ask your administrator to install the XP-80 driver.</p></section>',
      '<section><h3>2. Set the Windows driver</h3><p>In <b>Page Setup</b>, choose 80(72) mm × 210 mm if available. Open the <b>Printer Settings</b> tab.</p>',
      '<dl><div><dt>Feed before print</dt><dd>Per page · 0 mm</dd></div><div><dt>Feed after print</dt><dd>Per job · 15 mm</dd></div><div><dt>Paper Cutter</dt><dd>Cut paper per job</dd></div><div><dt>Paper Saving</dt><dd>Both</dd></div></dl><p>Click <b>Apply</b>, then <b>OK</b>. Repeat on each new PC.</p></section>',
      '<section><h3>3. Choose the layout in 1904</h3><p>Open an existing receipt from <b>Orders</b>. Expand <b>Printer settings</b> on the receipt screen. Choose your outlet or Platform default. Check that the active layout says <b>80 mm roll · 72 mm printable (XP-80)</b>. If needed, select it under Paper on this device.</p><p>Leave <b>Extra feed on this device</b> off. These choices are saved in this browser. For another printer, match its printable width and follow its own driver instructions.</p></section>',
      '<section><h3>4. Test twice without recording a sale</h3><p>Click <b>Print test receipt</b>. Choose Xprinter XP-80. Under More settings, use portrait, 100% scale, no margins and no headers or footers where available. Print, then repeat.</p><p>Check that both tickets have clear prices and end with <b>No sale recorded</b> above the cut. The second ticket should start cleanly.</p></section>',
      '<section><h3>If the footer lands on the next ticket</h3><p>Check that the 15 mm feed is <b>after</b> printing. If the driver cannot adjust feed, try <b>Extra feed on this device</b> at 12 mm in 1904 and test twice. Increase to 16 or 20 mm only if needed. Avoid adding extra feed in both places.</p><p>If staff controls appear on paper, use <b>Print receipt</b> inside 1904 instead of Ctrl+P.</p></section>'
    ].join('');
    document.body.appendChild(guide);
    guide.querySelector('button').onclick = function(){ guide.close(); };
    function openGuide(){ guide.showModal(); guide.scrollTop = 0; }
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'cx-nav__item pg-open no-print';
    button.setAttribute('aria-haspopup','dialog');
    button.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 9V3h12v6M6 17H3V9h18v8h-3M6 14h12v7H6z"/></svg>Printer setup';
    button.onclick = openGuide;
    nav.appendChild(button);
    var mobile = button.cloneNode(false);
    mobile.className = 'pg-mobile no-print';
    mobile.textContent = 'Printer setup';
    mobile.onclick = openGuide;
    main.before(mobile);
  })();

  /* ---------- Receipt screen ---------- */
  var rec = $('#cafe-receipt');
  if (rec) {
    store.clear();
    var pbtn = $('[data-cafe-print]');
    // Manual completion also works when the print dialog closes without printing.
    (function () {
      var code = screenCode();
      var order = $('.cafe-email input[name="order_id"]');
      var counter = $('.cafe-actions a.ui-btn--block:not([data-cafe-wa])');
      if (!pbtn || !order || !counter) return;
      var done = document.createElement('button');
      done.type = 'button';
      done.className = 'ui-btn ui-btn--block';
      done.textContent = 'Done';
      done.title = 'Return to Counter and resume the customer slideshow';
      var feedback = document.createElement('small');
      feedback.className = 'ui-fine';
      feedback.style.gridColumn = '1 / -1';
      feedback.setAttribute('role','status');
      feedback.hidden = true;
      pbtn.after(done, feedback);
      done.onclick = async function () {
        if (!code) { window.location.replace(counter.href); return; }
        feedback.hidden = false;
        if (screenCode() !== code) {
          feedback.textContent = 'The linked screen changed. Reload this receipt.';
          return;
        }
        done.disabled = true;
        feedback.textContent = 'Resuming slideshow…';
        try {
          var reply = await api('done', {code:code, order_id:order.value});
          if (!reply.ok || !reply.data.result) throw Error();
          var result = reply.data.result;
          if (result === 'different') feedback.textContent = 'Another order is on screen. It was left unchanged.';
          else if (['done','idle','unlinked'].includes(result)) window.location.replace(counter.href);
          else throw Error();
        } catch (e) {
          feedback.textContent = 'Could not reach the display service. Try Done again.';
          done.disabled = false;
        }
      };
    })();
    var paperConfig = window.Cafe1904Paper || {
      profiles: {default:{name:'Platform default',width:'72'}},
      choices: {'72':'XP-80 · 72 mm','48':'58 mm roll · 48 mm',auto:'Fit selected paper'}
    };
    var panel = document.createElement('details');
    panel.className = 'no-print';
    panel.style.cssText = 'grid-column:1/-1;padding:12px 0;text-align:left';
    panel.innerHTML = '<summary style="cursor:pointer;font-weight:600">Printer settings</summary>' +
      '<label class="ui-field">Outlet<select></select></label>' +
      '<label class="ui-field">Paper on this device<select></select></label>' +
      '<label class="ui-field">Extra feed on this device<select data-feed><option value="0">Off</option><option value="8">8 mm</option><option value="12">12 mm</option><option value="16">16 mm</option><option value="20">20 mm</option></select></label>' +
      '<small>If the footer appears on the next receipt, try 12 mm. This adds a small dash below the footer and uses the printer paper length.</small>' +
      '<small role="status"></small><p>Choose the matching printer and roll in the print dialog. Auto fits the selected paper width. Use the test before printing a sale.</p>' +
      '<button type="button" class="ui-btn ui-btn--ghost">Print test receipt</button>';
    var outlet = $('select',panel), paper = panel.querySelectorAll('select')[1], status = $('small',panel);
    Object.keys(paperConfig.profiles).forEach(function(id){outlet.add(new Option(paperConfig.profiles[id].name,id));});
    paper.add(new Option('Use outlet setting',''));
    Object.keys(paperConfig.choices).forEach(function(id){paper.add(new Option(paperConfig.choices[id],id));});
    var feed = panel.querySelector('[data-feed]');
    var storageKey = '1904.counter.paper.v1';
    try {
      var prefs = JSON.parse(localStorage.getItem(storageKey)||'{}');
      if (['8','12','16','20'].indexOf(prefs.feed) >= 0) feed.value = prefs.feed;
      if (Object.hasOwn(paperConfig.profiles,prefs.outlet)) outlet.value = prefs.outlet;
      if (Object.hasOwn(paperConfig.choices,prefs.width)) paper.value = prefs.width;
    } catch (ignore) {}
    function widthSetting(){return paper.value || paperConfig.profiles[outlet.value].width;}
    function showPaper(){status.textContent = 'Active layout · ' + paperConfig.choices[widthSetting()];}
    showPaper();
    panel.addEventListener('change',function(){
      showPaper();
      try {localStorage.setItem(storageKey,JSON.stringify({outlet:outlet.value,width:paper.value,feed:feed.value}));status.textContent += ' · Saved in this browser';}
      catch(ignore){status.textContent += ' · Temporary only. Browser storage unavailable.';}
    });
    if (pbtn) {
      pbtn.parentNode.appendChild(panel);
      pbtn.addEventListener('click',function(){
        var receiptOrder=$('.cafe-email input[name="order_id"]'),linked=screenCode();
        if(linked && receiptOrder){
          api('printed',{code:linked,order_id:receiptOrder.value}).catch(function(){});
        }
        printTicket(false);
      });
      $('button',panel).addEventListener('click',function(){printTicket(true);});
    }
    function printTicket(test){
      var layout = widthSetting();
      var width = Number(layout) || 72;
      // Print a standalone copy. The staff shell and its fixed bars never enter this document.
      var old = $('#cafe-print-frame');
      if (old) old.remove();
      var frame = document.createElement('iframe');
      frame.id = 'cafe-print-frame';
      frame.title = 'Receipt print preview';
      frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:' + width + 'mm;height:210mm;border:0;pointer-events:none';
      document.body.appendChild(frame);
      var doc = frame.contentDocument;
      doc.title = '1904 Cafe receipt';
      var style = doc.createElement('style');
      style.textContent = [
        '*{box-sizing:border-box;color:black}html,body{margin:0;padding:0;background:white}',
        'article{width:100%;max-width:' + width + 'mm;margin:auto;padding:2mm 1.5mm;font:12px/1.35 Consolas,monospace;overflow-wrap:anywhere}',
        'header,footer{text-align:center}header span,footer span,.cafe-receipt__meta span,small{display:block}',
        '.cafe-receipt__brand{font:bold 20px Arial,sans-serif;letter-spacing:1px}',
        '.cafe-receipt__meta,footer,.cafe-receipt__total{border-top:1px dashed;padding-top:2mm}',
        '.cafe-receipt__meta{border-bottom:1px dashed;padding-bottom:2mm}',
        'article>*{margin:0}article>*+*{margin-top:2mm}table{font:12px/1.3 Consolas,monospace;border-collapse:collapse;width:100%}',
        'td{vertical-align:top;padding:1mm 0}td.q,td.p{width:1%;white-space:nowrap}td.q{padding-right:1mm}td.p{padding-left:1mm;text-align:right}',
        '.cafe-receipt__total,.cafe-receipt__pay{display:flex;justify-content:space-between;gap:2mm}',
        '.cafe-receipt__total{font-size:14px;break-after:avoid}.cafe-receipt__void{border:2px solid;font-weight:bold;text-align:center}',
        'tr,article>:not(table){break-inside:avoid}'
      ].join(' ');
      doc.head.appendChild(style);
      var ticket = doc.importNode(rec, true);
      if (test) ticket.innerHTML = '<header><b>1904 · TEST ONLY</b></header><table><tr><td class="q">1 ×</td><td>Suya Buttermilk Wings</td><td class="p">₦9,000</td></tr></table><footer>Check both edges and cut<br>No sale recorded</footer>';
      // A printed mark keeps blank-line trimming from discarding the extra feed.
      var extra = Number(feed.value);
      if (extra) {
        var mark = doc.createElement('div');
        mark.style.cssText = 'width:2mm;margin:0 auto;padding-top:' + extra + 'mm;border-bottom:1px solid black';
        (ticket.querySelector('footer') || ticket).appendChild(mark);
      }
      doc.body.appendChild(ticket);
      var mm = Math.ceil(ticket.getBoundingClientRect().height * 25.4 / 96) + 4;
      style.textContent += '@page{margin:0;size:' + (extra || layout === 'auto' ? 'auto' : width + 'mm ' + Math.max(width, mm) + 'mm') + '}';
      frame.contentWindow.print();
    }
    var wa = $('[data-cafe-wa]'), ph = $('[data-cafe-wa-phone]');
    if (wa && ph) {
      ph.addEventListener('input', function () {
        var d = ph.value.replace(/\D/g, '');
        if (d.charAt(0) === '0') d = '234' + d.slice(1);
        wa.href = 'https://wa.me/' + d + '?text=' + wa.getAttribute('data-wa-text');
      });
    }
    return;
  }

  /* ---------- Counter ---------- */
  var form = $('form[data-cafe]');
  if (!form) return;
  var tiles = $$('[data-cafe-item]', form);
  var meta = {};
  tiles.forEach(function (t) { meta[t.getAttribute('data-cafe-item')] = { name: t.getAttribute('data-name'), price: +t.getAttribute('data-price'), el: t, out: t.disabled }; });
  var cart = {};
  var saved = store.get();
  Object.keys(saved).forEach(function (id) { if (meta[id] && !meta[id].out) cart[id] = Math.min(99, Math.max(1, +saved[id] || 0)); });

  var cartField = $('[data-cafe-cart]', form), dock = $('[data-cafe-dock]', form);
  var countEl = $('[data-cafe-count]', form), totalEl = $('[data-cafe-total]', form), total2 = $('[data-cafe-total2]', form);
  var openBtn = $('[data-cafe-open]', form), sheet = $('[data-cafe-sheet]', form), linesEl = $('[data-cafe-lines]', form);
  var charge = $('[data-cafe-charge]', form);
  var webBox = $('[data-cafe-web]', form), walletBox = $('[data-cafe-wallet]', form), cashBox = $('[data-cafe-cash-box]', form);
  var lookup = $('[data-cafe-lookup]', form), chosen = $('[data-cafe-chosen]', form), custId = $('[data-cafe-customer-id]', form);
  var walletHint = $('[data-cafe-wallet-hint]', form);
  var given = $('[data-cafe-given]', form), change = $('[data-cafe-change]', form);
  var balance = null;
  var chip = $('[data-cafe-screen-chip] span', form), scField = $('[data-cafe-screen-code]', form), pushT = null;
  if (chip) chip.textContent = screenCode() ? 'Customer screen: linked' : 'Customer screen: not linked';
  if (chip && screenCode()) chip.parentNode.classList.add('is-on');
  // Keep the same optional first name in the order builder and payment sheet.
  var nameBar=document.createElement('label');
  nameBar.className='ui-field';
  nameBar.style.cssText='display:block;margin:10px 0 12px';
  nameBar.innerHTML='<span>Customer first name <small>Optional · shown on the display and receipt</small></span><input type="text" autocomplete="off" maxlength="28" placeholder="Ask what name to use" autocapitalize="words">';
  var payName=nameBar.cloneNode(true);
  var nameInput=nameBar.querySelector('input'), reviewName=payName.querySelector('input');
  var nameField=document.createElement('input');
  nameField.type='hidden';nameField.name='customer_name';form.appendChild(nameField);
  $('.cafe-mine',form).after(nameBar);
  $('.cafe-pay',form).before(payName);
  var flowField=document.createElement('input');
  flowField.type='hidden';flowField.name='cx_flow';flowField.value='1';form.appendChild(flowField);
  var typedName='',walletFirst='',hadItems=!!sum().n;
  function firstName(raw){
    var word=String(raw||'').trim().split(/\s+/)[0];
    return /^[\p{L}\p{M}][\p{L}\p{M}'’\-]{0,27}$/u.test(word)?word:'';
  }
  function cleanName(raw){
    var s=String(raw||'').replace(/[^\p{L}\p{M}'’.\- ]/gu,' ').replace(/\s+/g,' ').trim().slice(0,40);
    return /^[\p{L}\p{M}]/u.test(s)?s:'';
  }
  function syncName(){
    var n=typedName||(method()==='WALLET'?walletFirst:'');
    nameField.value=cleanName(n);
    [nameInput,reviewName].forEach(function(i){if(document.activeElement!==i)i.value=n;});
  }
  [nameInput,reviewName].forEach(function(i){
    i.addEventListener('input',function(){typedName=i.value;syncName();queuePush();});
    i.addEventListener('blur',function(){typedName=cleanName(typedName);syncName();});
    i.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();i.blur();}});
  });
  function resetGuest(){
    typedName=walletFirst=nameInput.value=reviewName.value=nameField.value='';
    custId.value='0';balance=null;chosen.hidden=true;chosen.innerHTML='';lookup.value='';lookup.closest('.ui-search').hidden=false;
  }
  function queuePush() {
    var c = screenCode(); if (!c || okToSend) return;
    clearTimeout(pushT);
    pushT = setTimeout(function () {
      api('push', { code: c, cart: cart, first:nameField.value }).then(function (r) {
        if (r.data && r.data.linked === false) { // The screen was reset: forget the link so the cashier is not misled.
          setScreenCode(''); if (chip) { chip.textContent = 'Customer screen: not linked'; chip.parentNode.classList.remove('is-on'); }
        }
      }).catch(function () {});
    }, 250);
  }

  function sum() {
    var n = 0, t = 0;
    Object.keys(cart).forEach(function (id) { n += cart[id]; t += cart[id] * meta[id].price; });
    if (window.c1904TakeoutFee) t += window.c1904TakeoutFee(form) || 0; // One takeout pack fee per order (takeout-fee.php).
    return { n: n, t: t };
  }
  form.addEventListener('c1904-takeout', function () { paint(); });
  function method() { var r = $('input[name=payment_method]:checked', form); return r ? r.value : ''; }

  function paint() {
    var s = sum();
    if(!s.n && hadItems)resetGuest();
    hadItems=!!s.n;
    cartField.value = JSON.stringify(cart);
    store.set(cart);
    countEl.textContent = s.n ? s.n + (s.n === 1 ? ' item' : ' items') : 'Tap items to start';
    if (totalEl.textContent !== naira(s.t)) { totalEl.textContent = naira(s.t); totalEl.classList.remove('is-bump'); void totalEl.offsetWidth; totalEl.classList.add('is-bump'); }
    total2.textContent = naira(s.t);
    openBtn.disabled = !s.n;
    tiles.forEach(function (t) {
      var id = t.getAttribute('data-cafe-item'), q = cart[id] || 0, b = $('[data-qty]', t);
      t.classList.toggle('is-in', q > 0);
      if (b) { b.hidden = !q; b.textContent = q; }
    });
    renderLines();
    gate();
    cashChange();
    queuePush();
    if (!s.n && !sheet.hidden) closeSheet();
  }

  function renderLines() {
    var ids = Object.keys(cart);
    linesEl.innerHTML = ids.map(function (id) {
      var m = meta[id];
      return '<div class="cafe-line" data-id="' + id + '"><span class="cafe-line__name"><b>' + esc(m.name) + '</b><small>' + naira(m.price) + ' each</small></span>' +
        '<span class="cafe-qty"><button type="button" data-act="dec" aria-label="One less ' + esc(m.name) + '">−</button><b>' + cart[id] + '</b><button type="button" data-act="inc" aria-label="One more ' + esc(m.name) + '">+</button></span>' +
        '<b class="cafe-line__sum">' + naira(cart[id] * m.price) + '</b></div>';
    }).join('');
  }

  function add(id, d) {
    var q = (cart[id] || 0) + d;
    if (q <= 0) delete cart[id]; else cart[id] = Math.min(99, q);
    vibrate(); paint();
  }

  tiles.forEach(function (t) { t.addEventListener('click', function () { if (!t.disabled) add(t.getAttribute('data-cafe-item'), 1); }); });
  linesEl.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]'); if (!b) return;
    var id = b.closest('.cafe-line').getAttribute('data-id');
    add(id, b.getAttribute('data-act') === 'inc' ? 1 : -1);
  });

  /* Sheet */
  function openSheet() { if (!sum().n) return; sheet.hidden = false; document.body.style.overflow = 'hidden'; }
  function closeSheet() { sheet.hidden = true; document.body.style.overflow = ''; }
  openBtn.addEventListener('click', openSheet);
  $$('[data-cafe-close]', form).forEach(function (b) { b.addEventListener('click', closeSheet); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !sheet.hidden && !document.querySelector('.ui-dlg')) closeSheet(); });
  $('[data-cafe-clear]', form).addEventListener('click', function () {
    C1904UI.dialog({ title: 'Clear this order?', text: 'All items are taken off the order.', ok: 'Clear', tone: 'danger' }).then(function (ok) { if (ok) { cart = {}; paint(); closeSheet(); } });
  });

  /* Search and categories */
  var search = $('[data-cafe-search]', form), chips = $$('[data-cafe-cat]', form), groups = $$('[data-cafe-group]', form), none = $('[data-cafe-none]', form);
  var cat = '0';
  function filter() {
    var q = (search.value || '').trim().toLowerCase(), any = false;
    groups.forEach(function (g) {
      var inCat = cat === '0' || g.getAttribute('data-cafe-group') === cat, shown = 0;
      $$('.cafe-tile', g).forEach(function (t) {
        var ok = inCat && (!q || t.getAttribute('data-name').toLowerCase().indexOf(q) > -1);
        t.hidden = !ok; if (ok) shown++;
      });
      g.hidden = !shown; if (shown) any = true;
    });
    none.hidden = any;
  }
  chips.forEach(function (c) { c.addEventListener('click', function () { cat = c.getAttribute('data-cafe-cat'); chips.forEach(function (x) { x.classList.toggle('is-on', x === c); }); filter(); }); });
  search.addEventListener('input', filter);
  search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

  /* Payment: cash change, wallet customer */
  function cashChange() {
    var s = sum(), g = +given.value || 0;
    if (method() === 'CASH' && g && s.t) {
      change.hidden = false;
      change.className = 'cafe-change' + (g < s.t ? ' is-short' : '');
      change.textContent = g < s.t ? 'Short by ' + naira(s.t - g) : 'Change to give: ' + naira(g - s.t);
    } else { change.hidden = true; }
  }
  function gate() {
    var s = sum(), m = method(), ok = s.n > 0;
    cashBox.hidden = m !== 'CASH';
    walletBox.hidden = m !== 'WALLET';
    if (webBox) webBox.hidden = m !== 'WEBSITE';
    if (m === 'WALLET') {
      if (!custId.value || custId.value === '0') { ok = false; walletHint.textContent = 'Search for the customer to charge their wallet.'; walletHint.classList.remove('is-bad'); }
      else if (balance !== null && s.t > balance) { ok = false; walletHint.textContent = 'Wallet has ' + naira(balance) + ', not enough for ' + naira(s.t) + '. Top up first or pick another way to pay.'; walletHint.classList.add('is-bad'); }
      else { walletHint.textContent = 'Wallet balance: ' + naira(balance); walletHint.classList.remove('is-bad'); }
    }
    if (m === 'WEBSITE') { var wr = $('[data-cafe-webref]', form); if (!wr || !wr.value.trim()) ok = false; }
    charge.disabled = !ok;
    charge.textContent = s.t ? 'Take ' + naira(s.t) : 'Take payment';
  }
  $$('input[name=payment_method]', form).forEach(function (r) { r.addEventListener('change', function () { gate(); cashChange(); syncName();queuePush(); }); });
  given.addEventListener('input', cashChange);
  var webRef = $('[data-cafe-webref]', form); if (webRef) webRef.addEventListener('input', gate);

  function pickCustomer(it) {
    custId.value = it.id; balance = it.balance;
    walletFirst=firstName(it.name);syncName();queuePush();
    chosen.hidden = false; lookup.closest('.ui-search').hidden = true;
    chosen.innerHTML = '<span class="ui-avatar">' + esc((it.name || '?').charAt(0).toUpperCase()) + '</span><span><b>' + esc(it.name) + '</b><small>' + esc(it.code) + ' · Wallet ' + naira(it.balance) + '</small></span><button type="button" class="ui-iconbtn" data-cafe-unpick aria-label="Not this customer"><svg class="ui-i" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>';
    gate();
  }
  if (lookup) {
    lookup.addEventListener('c1904:pick', function (e) {
      var it = e.detail; e.preventDefault();
      if (it.kind !== 'customer') return;
      lookup.value = ''; pickCustomer(it);
    });
    chosen.addEventListener('click', function (e) {
      if (!e.target.closest('[data-cafe-unpick]')) return;
      walletFirst='';syncName();queuePush();
      custId.value = '0'; balance = null; chosen.hidden = true; chosen.innerHTML = '';
      lookup.closest('.ui-search').hidden = false; lookup.focus(); gate();
    });
  }

  /* Take payment: confirm the total and the way it was paid, then submit once. */
  var okToSend = false;
  form.addEventListener('submit', function (e) {
    if (scField) scField.value = screenCode();
    if (okToSend) { clearTimeout(pushT);store.clear();return; }
    e.preventDefault();
    var s = sum(); if (!s.n) return;
    var m = method(), label = { CASH: 'cash', POS: 'POS', TRANSFER: 'bank transfer', WALLET: 'wallet', WEBSITE: 'website order (already paid online)' }[m] || m;
    C1904UI.dialog({ title: m === 'WEBSITE' ? 'Website order' : 'Take payment', text: (m === 'WEBSITE' ? 'Record ' : 'Receive ') + naira(s.t) + ' by ' + label + '?', ok: m === 'WEBSITE' ? 'Yes, send to kitchen' : 'Yes, ' + naira(s.t) + ' received', tone: 'money', busy: true }).then(function (ok) {
      if (!ok) return;
      syncName();
      if(method()!=='WALLET')custId.value='0';
      clearTimeout(pushT);
      okToSend = true;
      if (form.requestSubmit) form.requestSubmit(); else HTMLFormElement.prototype.submit.call(form);
    });
  });
  window.addEventListener('pageshow', function (e) { if(e.persisted){if(okToSend){cart={};resetGuest();paint();closeSheet();}okToSend=false;} });

  paint();
  filter();
})();
