(function(){
var C=window.C1904CHU;if(!C)return;
var SR=window.SpeechRecognition||window.webkitSpeechRecognition,syn=window.speechSynthesis;
var hist=[],speak=localStorage.getItem('chuSpeak')!=='0',rec=null,audio=null,seq=0;
var el=document.createElement('div');el.className='chu';el.setAttribute('role','region');el.setAttribute('aria-label','Chuchu assistant');
var opts=C.voices.map(function(v){return '<option value="'+v[0]+'"'+(v[0]===C.voice?' selected':'')+'>'+v[0]+' \u00B7 '+v[1]+'</option>'}).join('');
el.innerHTML='<div class="chu__bar"><button class="chu__orb" type="button" aria-label="Open Chuchu"><i></i><i></i><i></i><i></i></button><span class="chu__hi"></span><input class="chu__in" type="text" maxlength="400" placeholder="Ask Chuchu anything" aria-label="Ask Chuchu">'+
(SR?'<button class="chu__b chu__mic" type="button" aria-label="Talk to Chuchu"><svg viewBox="0 0 24 24"><rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg></button>':'')+
'<button class="chu__b chu__spk" type="button" aria-label="Chuchu voice on or off" aria-pressed="'+speak+'"><svg viewBox="0 0 24 24"><path d="M4 9v6h4l5 4V5L8 9H4z"/><path class="w" d="M16 9a4 4 0 0 1 0 6M18.5 6.5a8 8 0 0 1 0 11"/></svg></button><button class="chu__b chu__x" type="button" aria-label="Close"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>'+
'<div class="chu__panel"><div class="chu__log" aria-live="polite"></div><div class="chu__foot"><label>Voice <select class="chu__sel" aria-label="Chuchu voice">'+opts+'</select></label><button class="chu__stop" type="button" hidden>Stop talking</button></div></div>';
document.body.appendChild(el);
var q=function(s){return el.querySelector(s)};
var hi=q('.chu__hi'),inp=q('.chu__in'),log=q('.chu__log'),mic=q('.chu__mic'),spk=q('.chu__spk'),x=q('.chu__x'),orb=q('.chu__orb'),sel=q('.chu__sel'),stop=q('.chu__stop');
hi.textContent=C.greeting;
function halt(){seq++;if(audio){try{audio.pause()}catch(e){}audio=null}if(syn)syn.cancel();el.classList.remove('is-talking');stop.hidden=true}
function browserSay(t,my){if(!syn||my!==seq)return;var u=new SpeechSynthesisUtterance(t);u.lang='en-GB';u.rate=.98;var vs=syn.getVoices().filter(function(v){return /^en-GB/i.test(v.lang)});var f=vs.filter(function(v){return /female|sonia|libby|hazel|susan|serena|kate|google uk english female/i.test(v.name)})[0]||vs[0];if(f)u.voice=f;u.onstart=function(){el.classList.add('is-talking');stop.hidden=false};u.onend=function(){el.classList.remove('is-talking');stop.hidden=true};syn.speak(u)}
function say(t){if(!speak)return;halt();var my=seq;
fetch(C.speak,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify({text:t})})
.then(function(r){return r.json()}).then(function(d){if(my!==seq)return;if(d&&d.wav){audio=new Audio('data:audio/wav;base64,'+d.wav);audio.onplay=function(){el.classList.add('is-talking');stop.hidden=false};audio.onended=function(){el.classList.remove('is-talking');stop.hidden=true};audio.play().catch(function(){browserSay(t,my)})}else{browserSay(t,my)}})
.catch(function(){browserSay(t,my)})}
function add(cls,t){var p=document.createElement('p');p.className='chu__m '+cls;p.textContent=t;log.appendChild(p);log.scrollTop=log.scrollHeight;return p}
function open(){el.classList.add('is-open');inp.focus()}
function ask(v){v=(v||'').trim();if(!v)return;open();halt();add('u',v);var w=add('c','');w.classList.add('is-thinking');w.innerHTML='<span class="chu__dots"><b></b><b></b><b></b></span>';inp.value='';
fetch(C.ask,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify({q:v,h:hist})})
.then(function(r){return r.json()}).then(function(d){var t=d&&d.say?d.say:'Sorry, I could not answer that.';w.classList.remove('is-thinking');w.textContent=t;hist.push({r:'u',t:v},{r:'c',t:t});
if(d&&d.note==='NO_KEY'){add('c','Heads up: no Gemini key is saved yet, so I can only give quick answers.')}
else if(d&&d.note){add('c','Heads up: Gemini did not answer ('+d.note+'), so this was a quick answer.')}
say(t);
if(d&&d.go){var a=document.createElement('a');a.href=d.go;a.textContent='Open it';a.className='chu__go';w.appendChild(document.createTextNode(' '));w.appendChild(a)}})
.catch(function(){w.classList.remove('is-thinking');w.textContent='I lost the connection. Try again in a moment.'})}
inp.addEventListener('keydown',function(e){if(e.key==='Enter')ask(inp.value)});
hi.addEventListener('click',open);orb.addEventListener('click',open);
x.addEventListener('click',function(){el.classList.remove('is-open');halt();if(rec)try{rec.stop()}catch(e){}});
stop.addEventListener('click',halt);
spk.addEventListener('click',function(){speak=!speak;localStorage.setItem('chuSpeak',speak?'1':'0');spk.setAttribute('aria-pressed',speak);if(!speak)halt()});
sel.addEventListener('change',function(){C.voice=sel.value;fetch(C.voiceUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify({voice:sel.value})}).then(function(){add('c','Voice changed. This is how I sound now.');say('Hello, this is how I sound now.')})});
if(mic){mic.addEventListener('click',function(){
if(el.classList.contains('is-listening')){try{rec.stop()}catch(e){}return}
halt();rec=new SR();rec.lang='en-NG';rec.interimResults=false;rec.maxAlternatives=1;
rec.onstart=function(){el.classList.add('is-listening');open()};
rec.onend=function(){el.classList.remove('is-listening')};
rec.onerror=function(){el.classList.remove('is-listening');add('c','I could not hear you. Check the microphone is allowed, or type instead.')};
rec.onresult=function(e){ask(e.results[0][0].transcript)};
rec.start()})}
})();
