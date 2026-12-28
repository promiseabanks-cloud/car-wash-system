(function(){
var C=window.C1904CHU;if(!C)return;
var SR=window.SpeechRecognition||window.webkitSpeechRecognition,syn=window.speechSynthesis;
var KEY='chuState';
var st={open:false,conv:false,hist:[],msgs:[]};
try{st=Object.assign(st,JSON.parse(sessionStorage.getItem(KEY)||'{}'))}catch(e){}
var speakOn=localStorage.getItem('chuSpeak2')==='1',seq=0,audio=null,busy=false,rec=null,mode='',silence=null,buf='',navTimer=null;
function save(){try{sessionStorage.setItem(KEY,JSON.stringify({open:st.open,conv:st.conv,hist:st.hist.slice(-8),msgs:st.msgs.slice(-24)}))}catch(e){}}
var svg=function(d,x){return '<svg viewBox="0 0 24 24"'+(x||'')+'>'+d+'</svg>'};
var I={mic:svg('<rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>'),spk:svg('<path d="M4 9v6h4l5 4V5L8 9H4z"/><path class="w" d="M16 9a4 4 0 0 1 0 6M18.5 6.5a8 8 0 0 1 0 11"/>'),x:svg('<path d="M6 6l12 12M18 6 6 18"/>'),send:svg('<path d="M5 12h14M13 6l6 6-6 6"/>'),wave:svg('<path d="M4 10v4M8 7v10M12 4v16M16 7v10M20 10v4"/>'),stop:svg('<rect x="7" y="7" width="10" height="10" rx="2"/>')};
var el=document.createElement('div');el.className='chu';el.setAttribute('role','region');el.setAttribute('aria-label','Chuchu assistant');
var opts=C.voices.map(function(v){return '<option value="'+v[0]+'"'+(v[0]===C.voice?' selected':'')+'>'+v[0]+' \u00B7 '+v[1]+'</option>'}).join('');
var chips=(C.chips||[]).map(function(c){return '<button type="button" class="chu__chip">'+c+'</button>'}).join('');
el.innerHTML='<button class="chu__pill" type="button" aria-label="Open Chuchu"><span class="chu__orb"><i></i><i></i><i></i><i></i></span><span class="chu__lbl">Ask Chuchu</span></button>'+
'<div class="chu__card" role="dialog" aria-label="Chuchu chat"><header class="chu__head"><span class="chu__orb"><i></i><i></i><i></i><i></i></span><div class="chu__ttl"><b>Chuchu</b><small class="chu__state">Ready</small></div>'+
'<button class="chu__b chu__spk" type="button" aria-label="Chuchu voice on or off" aria-pressed="'+speakOn+'">'+I.spk+'</button><button class="chu__b chu__x" type="button" aria-label="Close">'+I.x+'</button></header>'+
'<div class="chu__log" aria-live="polite"></div>'+
'<div class="chu__empty"><div class="chu__greet"></div>'+(chips?'<p>Try asking</p><div class="chu__chips">'+chips+'</div>':'')+'</div>'+
'<div class="chu__live" hidden><div class="chu__big"></div><div class="chu__livestate">Listening</div><button class="chu__end" type="button">End conversation</button></div>'+
'<div class="chu__dbar" hidden><span class="chu__rec"></span><span>Listening. Keep talking, then tap send.</span><button class="chu__dstop" type="button">Stop</button></div><div class="chu__comp"><textarea class="chu__in" rows="1" maxlength="400" placeholder="Ask Chuchu anything" aria-label="Ask Chuchu"></textarea>'+
(SR?'<button class="chu__b chu__dict" type="button" aria-label="Dictate: keep talking, then send" title="Dictate">'+I.mic+'</button><button class="chu__b chu__conv" type="button" aria-label="Start a voice conversation" title="Talk with Chuchu">'+I.wave+'</button>':'')+
'<button class="chu__b chu__send" type="button" aria-label="Send">'+I.send+'</button></div>'+
'<footer class="chu__foot"><label>Voice <select class="chu__sel" aria-label="Chuchu voice">'+opts+'</select></label><button class="chu__stop" type="button" hidden>Stop talking</button></footer></div>';
document.body.appendChild(el);
var q=function(s){return el.querySelector(s)};
var dbar=q('.chu__dbar'),hi=q('.chu__greet'),log=q('.chu__log'),inp=q('.chu__in'),stateEl=q('.chu__state'),live=q('.chu__live'),heard=document.createElement('p'),ls=q('.chu__livestate'),empty=q('.chu__empty'),spk=q('.chu__spk'),stopBtn=q('.chu__stop'),dict=q('.chu__dict'),conv=q('.chu__conv'),sel=q('.chu__sel');
hi.textContent=C.greeting;
var lbl=q('.chu__lbl'),hints=['Ask Chuchu','Talk to Chuchu','Need a hand?'],hi_i=0;setInterval(function(){if(st.open)return;lbl.classList.add('is-out');setTimeout(function(){hi_i=(hi_i+1)%hints.length;lbl.textContent=hints[hi_i];lbl.classList.remove('is-out')},350)},6000);
function setState(t,cls){stateEl.textContent=t;ls.textContent=t;['is-listening','is-thinking','is-talking'].forEach(function(c){el.classList.remove(c)});if(cls)el.classList.add(cls)}
function grow(){inp.style.height='40px';inp.style.height=Math.max(40,Math.min(inp.scrollHeight,110))+'px'}
function render(){log.innerHTML='';st.msgs.forEach(function(m){bubble(m.r,m.t,m.go,true)});empty.hidden=st.msgs.length>0;el.classList.toggle('is-open',st.open);live.hidden=!st.conv;el.classList.toggle('is-conv',st.conv)}
function bubble(r,t,go,quiet){var p=document.createElement('div');p.className='chu__m '+r;var s=document.createElement('span');s.textContent=t;p.appendChild(s);if(go){var a=document.createElement('a');a.href=go;a.textContent='Open';a.className='chu__go';p.appendChild(a)}log.appendChild(p);log.scrollTop=log.scrollHeight;if(!quiet)empty.hidden=true;return p}
/* ---------- speaking ---------- */
function halt(){seq++;if(audio){try{audio.pause()}catch(e){}audio=null}if(syn)syn.cancel();stopBtn.hidden=true;if(el.classList.contains('is-talking'))setState('Ready','')}
function fetchWav(t){return fetch(C.speak,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify({text:t})}).then(function(r){return r.json()}).then(function(d){return d&&d.wav?d.wav:null}).catch(function(){return null})}
var fillers=['One moment.','Let me check.','Hmm, let me see.'],fillerWav={},noVoiceNote=false;
function prefetchFiller(){fillers.forEach(function(f){if(!fillerWav[f]){fillerWav[f]=fetchWav(f)}})}
function playWav(w,done){if(!w){done();return}audio=new Audio('data:audio/wav;base64,'+w);audio.onended=done;audio.onerror=done;audio.play().catch(done)}
/* One voice only: Gemini's. If it cannot speak (daily free limit), answer in text and say so, never switch to a robot voice. */
function say(t,after,pre,force){after=after||function(){};if(!(speakOn||force||st.conv)){setState(st.conv?'Listening':'Ready',st.conv?'is-listening':'');after();return}
if(!pre)halt();var my=seq;stopBtn.hidden=false;setState('Speaking','is-talking');
var fin=function(){if(my!==seq)return;stopBtn.hidden=true;setState(st.conv?'Listening':'Ready',st.conv?'is-listening':'');after()};
fetchWav(t).then(function(w){if(my!==seq)return;if(!w){if(!noVoiceNote){noVoiceNote=true;st.msgs.push({r:'n',t:'My voice has reached its free limit for now, so I am answering in text.'});bubble('n','My voice has reached its free limit for now, so I am answering in text.')}fin();return}
var go=function(){if(my!==seq)return;playWav(w,fin)};if(pre&&pre.playing){pre.then=go}else go()})}
/* ---------- asking ---------- */
function wantsVoice(v){return /\b(in voice|your voice|by voice|talk to me|speak to me|say it|say that|read (it|that|this) (out|aloud)|out loud|aloud|respond (to me )?in voice|reply (to me )?in voice)\b/i.test(v)}
function go(url,spoken){if(!url)return;save();var d=spoken?0:600;var run=function(){location.href=url};if(!d){run();return}navTimer=setTimeout(run,d)}
function ask(v){v=(v||'').trim();if(!v)return;st.open=true;halt();stopListen();busy=true;
st.msgs.push({r:'u',t:v});bubble('u',v);inp.value='';grow();empty.hidden=true;el.classList.add('is-open');
var w=bubble('c','');w.classList.add('is-thinking');w.innerHTML='<span class="chu__dots"><b></b><b></b><b></b></span>';setState('Thinking','is-thinking');save();
var fil={playing:false,then:null},ft=null;if(st.conv){prefetchFiller();ft=setTimeout(function(){var f=fillers[Math.floor(Math.random()*fillers.length)];(fillerWav[f]||Promise.resolve(null)).then(function(w){if(!busy||!w)return;fil.playing=true;playWav(w,function(){fil.playing=false;audio=null;if(fil.then){var g=fil.then;fil.then=null;g()}})})},1100)}
fetch(C.ask,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify({q:v,h:st.hist})})
.then(function(r){return r.json()}).then(function(d){busy=false;clearTimeout(ft);var t=d&&d.say?d.say:'Sorry, I could not answer that.';w.classList.remove('is-thinking');w.innerHTML='';var sp=document.createElement('span');sp.textContent=t;w.appendChild(sp);
st.hist.push({r:'u',t:v},{r:'c',t:t});st.msgs.push({r:'c',t:t,go:d&&d.go||''});
if(d&&d.note){var n=d.note==='NO_KEY'?'No Gemini key is saved yet, so this was a quick answer.':'Gemini did not answer ('+d.note+'), so this was a quick answer.';st.msgs.push({r:'n',t:n});bubble('n',n)}
save();log.scrollTop=log.scrollHeight;
var goUrl=d&&d.go;
if(goUrl){var a=document.createElement('a');a.href=goUrl;a.textContent='Open';a.className='chu__go';w.appendChild(a)}
var wv=wantsVoice(v);
if(goUrl){say(t,function(){go(goUrl,true)},fil,wv)}
else say(t,function(){if(st.conv)listen('conv')},fil,wv)})
.catch(function(){busy=false;w.classList.remove('is-thinking');w.textContent='I lost the connection. Try again in a moment.';setState('Ready','')})}
/* ---------- listening: dictation and conversation ---------- */
function stopListen(keep){clearTimeout(silence);if(rec){var r=rec;rec=null;r.onend=null;try{r.stop()}catch(e){}}if(!keep){mode='';el.classList.remove('is-dict');dbar.hidden=true}dict&&dict.classList.remove('is-on')}
function listen(m){if(!SR||busy)return;halt();stopListen(true);mode=m;buf=inp.value&&m==='dict'?inp.value.trim()+' ':'';
var r=new SR();rec=r;r.lang='en-NG';r.continuous=true;r.interimResults=true;r.maxAlternatives=1;
var finals=buf;
function bump(){clearTimeout(silence);if(mode==='conv'){silence=setTimeout(function(){var t=(finals+' '+(heard.dataset.i||'')).trim();finals='';heard.textContent='';heard.dataset.i='';if(t)ask(t);else if(rec===r){try{r.stop()}catch(e){}}},2000)}}
r.onstart=function(){setState('Listening','is-listening');if(m==='dict'){dict.classList.add('is-on');el.classList.add('is-dict');dbar.hidden=false}};
r.onresult=function(e){var interim='';for(var i=e.resultIndex;i<e.results.length;i++){var s=e.results[i][0].transcript;if(e.results[i].isFinal)finals+=(finals&&!/\s$/.test(finals)?' ':'')+s.trim();else interim+=s}
heard.dataset.i=interim;if(m==='dict'){inp.value=(finals+' '+interim).trim();grow()}bump()};
r.onerror=function(e){if(e.error==='not-allowed'||e.error==='service-not-allowed'){mode='';st.conv=false;save();render();bubble('n','Microphone is blocked. Allow it for this app, or type instead.')}};
r.onend=function(){if(rec!==r)return;if(mode===m&&!busy){setTimeout(function(){if(rec===r&&mode===m){try{r.start()}catch(e){}}},150)}else{setState('Ready','')}};
try{r.start()}catch(e){}}
function startConv(){prefetchFiller();st.conv=true;st.open=true;save();render();el.classList.add('is-open');listen('conv')}
function endConv(){st.conv=false;save();stopListen();halt();render();setState('Ready','')}
/* ---------- wiring ---------- */
function openCard(){st.open=true;save();el.classList.add('is-open');inp.focus()}
function closeCard(){st.open=false;if(st.conv){st.conv=false}save();stopListen();halt();clearTimeout(navTimer);render()}
q('.chu__pill').addEventListener('click',openCard);
q('.chu__x').addEventListener('click',closeCard);
q('.chu__send').addEventListener('click',function(){if(mode==='dict')stopListen();ask(inp.value)});
inp.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();if(mode==='dict')stopListen();ask(inp.value)}});
inp.addEventListener('input',grow);
el.querySelectorAll('.chu__chip').forEach(function(b){b.addEventListener('click',function(){ask(b.textContent)})});
stopBtn.addEventListener('click',function(){halt();if(st.conv)listen('conv')});
q('.chu__end').addEventListener('click',endConv);q('.chu__dstop').addEventListener('click',function(){stopListen();setState('Ready','')});
if(dict)dict.addEventListener('click',function(){if(mode==='dict'){stopListen();return}if(st.conv)endConv();listen('dict')});
if(conv)conv.addEventListener('click',function(){if(st.conv)endConv();else startConv()});
spk.addEventListener('click',function(){speakOn=!speakOn;localStorage.setItem('chuSpeak2',speakOn?'1':'0');spk.setAttribute('aria-pressed',speakOn);if(!speakOn)halt()});
sel.addEventListener('change',function(){C.voice=sel.value;fetch(C.voiceUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify({voice:sel.value})}).then(function(){say('Hello, this is how I sound now.')})});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&st.open)closeCard()});
render();
if(st.conv&&SR){setTimeout(function(){listen('conv')},400)}
})();
