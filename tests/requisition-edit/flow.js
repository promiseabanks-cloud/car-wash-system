const {start,det,B}=require('./lib');const fs=require('fs');let n=0,bad=0;
const ok=(c,w)=>{if(c)n++;else{bad++;console.log('FAIL',w)}};
fs.writeFileSync('/tmp/wpl/p.png',Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==','base64'));
(async()=>{const s=await start(8000);const H=p=>p.innerText('main');
const go=async(p,v)=>{await Promise.all([p.waitForNavigation(),p.click(`button[name=go][value=${v}]`)])};
const tick=async p=>{for(const c of await p.$$('input[name^="confirm"]'))await c.check()};
const row=async(p,i,o)=>{const L=p.locator('.line').nth(i);if(o.item)await L.locator('[name="item[]"]').fill(o.item);if(o.cat)await L.locator('select').selectOption(o.cat);if(o.qty)await L.locator('[name="qty[]"]').fill(o.qty);if(o.unit)await L.locator('[name="unit[]"]').fill(o.unit);if(o.price)await L.locator('[name="price[]"]').fill(o.price)};
const m=await s.as('cwm'),b=await s.as('buyer'),a=await s.as('acct'),c=await s.as('ceo'),k=await s.as('mgr'),ad=await s.as('adm'),ct=await s.as('ctl');
const raise=async(p,title,rows)=>{await p.goto(B+'/?tab=expenses&finance=new');await p.fill('[name=title]',title);await p.fill('[name=due]','2026-12-30');for(let i=0;i<rows.length;i++){if(i)await p.click('[data-rqe=add]');await row(p,i,rows[i])}await go(p,'new');return +new URL(p.url()).searchParams.get('id')};
// bad unit keeps what was typed
await raise(m,'Fuel',[{item:'Fuel',cat:'Electricity',qty:'32300',unit:'28.84'},{item:'Soap',cat:'Cleaning supplies',qty:'2',unit:'litres'}]);
let h=await H(m);ok(h.includes('the unit must be a word'),'unit msg '+h.slice(0,300));ok(await m.locator('.line').count()===2&&await m.locator('[name="item[]"]').nth(1).inputValue()==='Soap'&&await m.inputValue('[name=title]')==='Fuel','typed kept');
await row(m,0,{unit:'litres'});await go(m,'new');let id=+new URL(m.url()).searchParams.get('id');ok(id,'raised');
h=await H(m);ok(h.includes('Edit this request')&&h.includes('Cancel this request'),'owner edit');
// owner fixes at REQUEST
await m.click('text=Edit this request');await go(m,'edit');ok((await H(m)).includes('Nothing was changed'),'nochange');
await row(m,0,{qty:'28.84'});await m.locator('.line').nth(1).locator('[data-rqe=drop]').click();await go(m,'edit');h=await H(m);ok(h.includes('Fuel · Electricity · 28.84 litres')&&!h.includes('Soap · Cl')&&h.includes('Removed Soap'),'edited '+h.slice(0,600));ok(h.includes('Procurement review'),'still REQUEST');
// others
await det(k,id);ok((await k.innerText('body')).includes('Request unavailable'),'cafe mgr blocked');
await det(ad,id);ok((await ad.innerText('body')).includes('Fix')||(await ad.innerText('body')).includes('Edit this request'),'adm(carwash grant) can');
await det(a,id);ok(!(await H(a)).includes('Edit this request'),'acct no edit');await det(a,id,'&edit=1');ok(!await a.$('[value=edit]'),'acct no form');
// buyer takes + quotes with live total
await det(b,id);await tick(b);await go(b,'advance');await b.fill('[name=supplier]','Station');await b.fill('[name^=cost]','32300');ok((await H(b)).includes('931,532'),'live total '+(await b.innerText('[data-rqe=total]')));
await b.fill('[name^=cost]','25');await go(b,'advance');h=await H(b);ok(h.includes('Accounts verification')&&h.includes('721'),'quoted '+h.slice(0,300));
// buyer corrects price after submit
await b.click('text=Edit this request');await row(b,0,{qty:'25',price:'1120'});await go(b,'edit');h=await H(b);ok(h.includes('28,000')&&h.includes('1,120'),'buyer price fix');
// acct verifies -> SIGN; ceo sends back
await det(a,id);await tick(a);await go(a,'advance');ok((await H(a)).includes('Executive approval'),'sign');
await det(c,id);await go(c,'fix');ok((await H(c)).includes('what needs to be fixed'),'needs reason');await c.fill('[name=reason]','Buy 20 litres only');await go(c,'fix');ok((await H(c)).includes('Needs fixing: Buy 20'),'sentback');
await det(b,id);ok(await b.inputValue('[name^=cost]')==='1120'&&await b.inputValue('[name=supplier]')==='Station','prefill');
await det(m,id,'&edit=1');ok(!await m.$('[name="price[]"]'),'mgr no price');await row(m,0,{qty:'20'});await go(m,'edit');ok((await H(m)).includes('Needs fixing'),'query stays');
await det(b,id);await go(b,'advance');h=await H(b);ok(h.includes('22,400')&&!h.includes('Needs fixing'),'requote');
// verify, approve, then owner edits at RELEASE -> VERIFY keeps price; unit change -> QUOTE
await det(a,id);await tick(a);await go(a,'advance');await det(c,id);await go(c,'advance');ok((await H(c)).includes('Awaiting release'),'release');
await det(m,id,'&edit=1');await row(m,0,{qty:'10'});await go(m,'edit');h=await H(m);ok(h.includes('Accounts verification')&&h.includes('11,200'),'owner edit at RELEASE '+h.slice(0,200));
await det(m,id,'&edit=1');await row(m,0,{unit:'jerrycans'});await go(m,'edit');ok((await H(m)).includes('Prepare requisition'),'unit->QUOTE');
// stale tab
await det(m,id,'&edit=1');const m2=await m.context().newPage();await det(m2,id,'&edit=1');await m2.fill('[name=title]','Fuel A');await go(m2,'edit');await m.fill('[name=title]','Fuel B');await go(m,'edit');ok((await H(m)).includes('has changed'),'stale');
await det(b,id);await b.fill('[name^=cost]','28000');await go(b,'advance');
// reject -> fix & resend
await det(a,id);await a.fill('[name=reason]','wrong unit');await go(a,'reject');await det(m,id);ok((await H(m)).includes('Fix and send again')&&!(await H(m)).includes('Cancel this'),'rejected opt');
await m.click('text=Fix and send again');await row(m,0,{qty:'1'});await go(m,'edit');h=await H(m);ok(h.includes('Accounts verification')&&h.includes('Corrected and sent again'),'resent');
await det(a,id);await tick(a);await go(a,'advance');await det(c,id);await go(c,'advance');await det(a,id);h=await H(a);console.log('release:',h.match(/Payment blocked|Record release/g));
await a.fill('[name=reference]','TR'+Date.now());await a.setInputFiles('[name=proof]','/tmp/wpl/p.png');await go(a,'advance');h=await H(a);ok(h.includes('Advance outstanding'),'released '+h.slice(0,300));
await det(m,id);ok(!(await H(m)).includes('Edit this request'),'no edit after money');
await det(b,id);await b.fill('[name^=cost]','27000');await b.fill('[name^=actual]','1');await b.fill('[name=returned]','1000');await b.fill('[name=return_ref]','R1');await b.setInputFiles('[name=return_proof]','/tmp/wpl/p.png');await b.setInputFiles('[name=proof]','/tmp/wpl/p.png');await go(b,'advance');h=await H(b);ok(h.includes('Confirm delivery')&&h.includes('Correct my figures'),'bought '+h.slice(0,300));
await go(b,'pull');h=await H(b);ok(h.includes('Correct evidence'),'pulled');ok(await b.inputValue('[name^=cost]')==='27000'&&await b.inputValue('[name=returned]')==='1000','figures prefilled');await go(b,'advance');h=await H(b);ok(h.includes('Confirm delivery'),'resubmitted w/ old return proof '+h.slice(0,200));
await det(m,id);await tick(m);await go(m,'advance');await det(ct,id);await tick(ct);await go(ct,'advance');await det(a,id);await tick(a);await go(a,'advance');h=await H(a);ok(h.includes('Closed')&&h.includes('27,000'),'closed '+h.slice(0,300));await det(b,id);ok(!(await H(b)).includes('Made a mistake'),'closed locked');
// cancel duplicate; cafe manager; forged
const d=await raise(k,'Dup',[{item:'Eggs',cat:'Food: Proteins',qty:'3',unit:'crates'}]);await go(k,'withdraw');ok((await H(k)).includes('Request cancelled'),'cancel');await k.click('text=Fix and send again');await go(k,'edit');ok((await H(k)).includes('Procurement review'),'uncancel');
await det(b,d);const f=await b.evaluate(async()=>{const x=new FormData(document.querySelector('form'));x.set('go','withdraw');const r=await fetch(location.href,{method:'POST',body:x});return (await r.text()).includes('cannot change this request')});ok(f,'forged withdraw refused');
await det(m,d);ok((await m.innerText('body')).includes('unavailable'),'other side blocked');
const e=[m,b,a,c,k,ad,ct].flatMap(p=>p.errs);ok(!e.length,'js '+e);
console.log(n,'ok',bad,'bad');await s.br.close()})().catch(e=>{console.log('ERR',e.message,e.stack.split('\n').slice(1,9).filter(x=>x.includes('t1.js')).join());process.exit(1)})
