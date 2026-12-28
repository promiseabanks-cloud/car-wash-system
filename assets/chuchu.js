(function(){
var C=window.C1904CHU;if(!C)return;
var SR=window.SpeechRecognition||window.webkitSpeechRecognition,syn=window.speechSynthesis;
var hist=[],speak=localStorage.getItem('chuSpeak')!=='0',rec=null;
var el=document.createElement('div');el.className='chu';el.setAttribute('role','region');el.setAttribute('aria-label','Chuchu assistant');
el.innerHTML='<div class="chu__bar"><span class="chu__dot"></span><span class="chu__hi"></span><input class="chu__in" type="text" maxlength="300" placeholder="Ask Chuchu anything" aria-label="Ask Chuchu">'+
(SR?'<button class="chu__b chu__mic" type="button" aria-label="Talk to Chuchu">\u{1F3A4}</button>':'')+
'<button class="chu__b chu__spk" type="button" aria-label="Chuchu voice" aria-pressed="'+speak+'">\u{1F50A}</button><button class="chu__b chu__x" type="button" aria-label="Close">\u2715</button></div><div class="chu__log" aria-live="polite"></div>';
document.body.appendChild(el);
var hi=el.querySelector('.chu__hi'),inp=el.querySelector('.chu__in'),log=el.querySelector('.chu__log'),mic=el.querySelector('.chu__mic'),spk=el.querySelector('.chu__spk'),x=el.querySelector('.chu__x');
hi.textContent=C.greeting;
function say(t){if(!speak||!syn)return;syn.cancel();var u=new SpeechSynthesisUtterance(t);u.lang='en-NG';u.rate=1;syn.speak(u)}
function add(cls,t){var p=document.createElement('p');p.className='chu__m '+cls;p.textContent=t;log.appendChild(p);log.scrollTop=log.scrollHeight;return p}
function open(){el.classList.add('is-open');inp.focus()}
function ask(q){q=(q||'').trim();if(!q)return;open();add('u',q);var w=add('c','Thinking...');inp.value='';
fetch(C.url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify({q:q,h:hist})})
.then(function(r){return r.json()}).then(function(d){var t=d&&d.say?d.say:'Sorry, I could not answer that.';w.textContent=t;hist.push({r:'u',t:q},{r:'c',t:t});say(t);
if(d&&d.go){var a=document.createElement('a');a.href=d.go;a.textContent='Open it';a.style.fontWeight='600';w.appendChild(document.createTextNode(' '));w.appendChild(a)}})
.catch(function(){w.textContent='I lost the connection. Try again in a moment.'})}
inp.addEventListener('keydown',function(e){if(e.key==='Enter')ask(inp.value)});
hi.addEventListener('click',open);el.querySelector('.chu__dot').addEventListener('click',open);
x.addEventListener('click',function(){el.classList.remove('is-open');if(syn)syn.cancel();if(rec)try{rec.stop()}catch(e){}});
spk.addEventListener('click',function(){speak=!speak;localStorage.setItem('chuSpeak',speak?'1':'0');spk.setAttribute('aria-pressed',speak);if(!speak&&syn)syn.cancel()});
if(mic){mic.addEventListener('click',function(){
if(el.classList.contains('is-listening')){try{rec.stop()}catch(e){}return}
if(syn)syn.cancel();rec=new SR();rec.lang='en-NG';rec.interimResults=false;rec.maxAlternatives=1;
rec.onstart=function(){el.classList.add('is-listening');open()};
rec.onend=function(){el.classList.remove('is-listening')};
rec.onerror=function(){el.classList.remove('is-listening');add('c','I could not hear you. Check the microphone is allowed, or type instead.')};
rec.onresult=function(e){ask(e.results[0][0].transcript)};
rec.start()})}
if(!sessionStorage.getItem('chuHi')){sessionStorage.setItem('chuHi','1');setTimeout(function(){say(C.greeting)},900)}
})();
