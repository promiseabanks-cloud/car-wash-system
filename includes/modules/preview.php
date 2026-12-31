<?php
defined('ABSPATH')||exit;
function pv19_roles(){
 return [
 'accounts'=>['Accountant','accountant','both','home'],
 'buyer'=>['Procurement Officer','procurement','both','home'],
 'control'=>['Internal Control','control','both','home'],
 'cfo'=>['CFO','cfo','both','home'],
 'ceo'=>['CEO','ceo','both',''],
 'reports'=>['Reports only','clerk','carwash','home','viewer'],
 'hr'=>['HR','hr','both',''],
 'cafe'=>['Café Manager','kitchen','cafe','home'],
 'wash'=>['Car Wash Manager','admin','carwash','home','carwash'],
 'both'=>['Manager · Both','manager','both',''],
 'cafeadmin'=>['Café Admin','admin','cafe',''],
 'washadmin'=>['Car Wash Admin','admin','carwash',''],
 'cashier'=>['Café Clerk','clerk','cafe',''],
 'clerk'=>['Car Wash Clerk','clerk','carwash',''],
 'waiter'=>['Waiter','waiter','cafe',''],
 'chef'=>['Head Chef','chef','cafe',''],
 'assistant'=>['Assistant Chef','assistant','cafe',''],
 'linechef'=>['Chef','linechef','cafe',''],
 'barista'=>['Barista','barista','cafe',''],
 'washmanager'=>['Car Wash Manager · Staff role','manager','carwash',''],
 'cafemanager'=>['Café · General manager','manager','cafe','']
 ];
}
function pv19_virtual($entry){
 global $wpdb;
 $role='c1904_'.$entry[1];$id=2147483619;
 if(!get_role($role)||get_userdata($id))return false;
 $caps=$wpdb->prefix.'capabilities';
 $meta=[$caps=>[$role=>true],'c1904_unit'=>$entry[2]];
 add_filter('get_user_metadata',static function($old,$user,$key,$single)use($id,$meta){
 if((int)$user!==$id)return $old;
 if(!$key)return array_map(fn($v)=>[maybe_serialize($v)],$meta);
 return isset($meta[$key])?[$meta[$key]]:[];
 },100,4);
 $v=new WP_User();
 $v->init((object)['ID'=>$id,'user_login'=>'preview-'.wp_generate_uuid4(),'user_email'=>'','user_pass'=>'','display_name'=>$entry[0].' · Preview','user_nicename'=>'preview','user_url'=>'','user_registered'=>current_time('mysql'),'user_activation_key'=>'','user_status'=>0],3);
 if(!wp_using_ext_object_cache()&&get_class($GLOBALS['wp_object_cache'])==='WP_Object_Cache'){
 // Core's in-memory cache lasts only for this request. Support user_can(ID) lookups.
 wp_cache_set($id,clone $v->data,'users');
 }
 $GLOBALS['current_user']=$v;
 if(!in_array($role,$v->roles,true)||is_super_admin())return false;
 $GLOBALS['pv19_assignment']=$entry[4]??'';
 return true;
}
function pv19_guard(){
 add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
 add_filter('pre_http_request',fn()=>new WP_Error('preview','Preview only'),PHP_INT_MAX);
 add_filter('wp_redirect','__return_false',PHP_INT_MAX);
 add_filter('pre_update_option',fn($v,$k,$prev)=>$prev,PHP_INT_MAX,3);
 foreach(['add','update','delete'] as $op)add_filter($op.'_user_metadata','__return_false',PHP_INT_MAX);
 add_filter('query',static fn($sql)=>preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)?$sql:'',PHP_INT_MAX);
 wp_suspend_cache_addition(true);
}
function pv19_launch(){
 $roles=pv19_roles();$selected=sanitize_key($_GET['viewas']??'');
 if(!isset($roles[$selected]))$selected='accounts';
 ?><!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><meta charset="utf-8"><title>View as · 1904</title>
 <style>*{box-sizing:border-box}body{margin:0;font:15px system-ui;color:#fff;background:#12382f;height:100dvh;display:flex;flex-direction:column}header,nav{display:flex;align-items:center;gap:8px;flex-wrap:wrap}header{padding:12px 3vw 6px}nav{padding:6px 3vw 12px}button,a,select{color:inherit;font:600 14px system-ui;border:1px solid #ffffff55;border-radius:24px;background:transparent;cursor:pointer;text-decoration:none;padding:9px 14px}select{background:#fff;color:#13372e;max-width:100%}button:hover,a:hover{background:#ffffff25}header b{color:#ffdd88;margin-right:6px}a{margin-left:auto}small{color:#d7e8de}iframe{width:100%;background:white;border:none;flex:1;min-height:0;align-self:center}#hint{padding:6px 3vw 10px;font-size:13px;color:#ffe7ac}#hint:empty{display:none}button[disabled]{opacity:.5}@media(max-width:600px){header,nav{gap:5px}button,a,select{font-size:12px;padding:8px 10px}header b{font-size:12px}small{width:100%}}</style></head>
 <body><header><b>VIEW AS</b><select id="roles" aria-label="Preview role"><?php foreach($roles as $key=>$r)echo '<option value="'.$key.'" '.selected($selected,$key,false).'>'.esc_html($r[0]).'</option>';?></select><a href="/?tab=expenses&amp;finance=home">Exit preview</a></header>
 <nav><button id="back">← Back</button><button id="home">Dashboard</button><button id="finance">Finance</button><button id="reload">Refresh</button><button id="access">Permissions</button><button id="width">Phone view</button><small>Live data · Saving disabled</small></nav>
 <div id="hint" role="status"></div>
 <iframe sandbox="allow-scripts" referrerpolicy="no-referrer" title="Staff dashboard preview"></iframe>
 <script>
 const profiles=<?=wp_json_encode($roles)?>,token=<?=wp_json_encode(wp_create_nonce('pv19_read'))?>;
 const $=id=>document.getElementById(id),frame=document.querySelector('iframe'),role=()=>$('roles').value;
 let trail=[],seq=0,rights='';$('access').onclick=()=>hint($('hint').textContent===rights?'':rights);
 function hint(t){$('hint').textContent=t}
 async function visit(path,remember=true){
 const url=new URL(path,location.origin);
 if(url.origin!==location.origin||url.pathname!=='/'||/logout|reset|password|_nonce|_c1904|c1904_file|csv|viewas/i.test(url.search)){hint('This action is unavailable in preview.');return}
 for(const k of [...url.searchParams.keys()])if(!'tab finance id day period date pg stage from to page q search filter range unit side app month year item run staff uid status category view rq week order receipt edit wash user_id customer_id customer sort mode start end s'.split(' ').includes(k))url.searchParams.delete(k);
 if(remember&&trail.at(-1)!==url.search)trail.push(url.search);
 $('back').disabled=trail.length<2;
 const version=++seq;rights='';
 url.searchParams.set('pv19',role());
 hint('Opening '+profiles[role()][0]+'…');
 frame.srcdoc='';
 try{
 const res=await fetch(url,{headers:{'X-1904-View':token},cache:'no-store',redirect:'error'});
 const body=await res.text();
 if(version!==seq)return;
 if(!res.ok||res.headers.get('X-1904-Preview')!==role()||!body.trim())throw Error();
 rights=decodeURIComponent(res.headers.get('X-1904-Access')||'')||'No additional permissions';
 const prefix='<base href="'+location.origin+'/"><meta http-equiv="Content-Security-Policy" content="connect-src '+ "'none'"+'; form-action '+ "'none'"+'; object-src '+ "'none'"+'; frame-src '+ "'none'"+'"><scr'+'ipt>('+inside.toString()+')('+JSON.stringify(url.origin+url.pathname+url.search).replaceAll('<','%3C')+','+JSON.stringify(shade())+');</scr'+'ipt>';
 frame.srcdoc=/<head[ >]/i.test(body)?body.replace(/<head[^>]*>/i,h=>h+prefix):prefix+body;
 hint('');
 }catch(e){if(version===seq)hint('This screen could not be previewed. Refresh the page or select another role.')}
 }
 /* The preview frame cannot read this device's saved theme, so it is told which one to use. */
 function shade(){let t='auto';try{t=localStorage.getItem('c1904-theme')||'auto'}catch{}return t==='dark'||t==='light'?t:(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')}
 function inside(page,theme){
 const send=data=>parent.postMessage(data,'*');
 const stop=()=>send({notice:'Preview only. No changes were submitted.'});
 const go=href=>{const u=new URL(href,page);u.searchParams.delete('pv19');send({path:u.href})};
 window.open=()=>{stop();return null};
 window.fetch=async(url,opt)=>{if(opt?.method==='POST')stop();throw Error('Preview only')};
 for(const key of ['localStorage','sessionStorage']){try{const m=new Map(key==='localStorage'?[['c1904-theme',theme]]:[]);Object.defineProperty(window,key,{value:{getItem:k=>m.get(k)??null,setItem:(k,v)=>m.set(k,String(v)),removeItem:k=>m.delete(k),clear:()=>m.clear()}})}catch{}};
 window.print=stop;
 document.addEventListener('click',e=>{
 const a=e.target.closest('a[href]');if(!a||a.getAttribute('href').startsWith('#'))return;
 e.preventDefault();e.stopImmediatePropagation();go(a.getAttribute('href'));
 },true);
 function submit(f){
 if(f.method!=='get'){
 const btn=f.querySelector('button[type=submit],button:not([type]),input[type=submit]');
 const label=(btn?.innerText||btn?.value||'Submit').trim().slice(0,70);
 send({notice:'Preview · '+label+' — submission stopped. No records changed.'});return
 }
 const u=new URL(f.getAttribute('action')||'/',page);u.search=new URLSearchParams(new FormData(f));go(u.href);
 }
 document.addEventListener('submit',e=>{e.preventDefault();e.stopImmediatePropagation();submit(e.target)},true);
 HTMLFormElement.prototype.submit=function(){submit(this)};
 }
 window.addEventListener('message',e=>{
 if(e.source!==frame.contentWindow||e.origin!=='null')return;
 if(typeof e.data?.path==='string')visit(e.data.path);
 if(typeof e.data?.notice==='string')hint(e.data.notice);
 });
 function choose(){
 trail=[];const p=profiles[role()];
 $('finance').hidden=['clerk','waiter','chef','linechef','assistant','barista'].includes(p[1])&&!p[4];
 $('home').hidden=['control','procurement'].includes(p[1])||role()==='reports';
 history.replaceState(null,'','/?viewas='+role());
 visit(p[3]?'/?tab=expenses&finance=home':'/');
 }
 $('roles').onchange=choose;$('home').onclick=()=>visit('/');
 $('finance').onclick=()=>visit('/?tab=expenses&finance=home');
 $('back').onclick=()=>{trail.pop();visit(trail.at(-1)||'/',false)};
 $('reload').onclick=()=>visit(trail.at(-1)||'/',false);
 $('width').onclick=()=>{frame.style.maxWidth=frame.style.maxWidth?'':'390px';$('width').textContent=frame.style.maxWidth?'Full width':'Phone view'};
 choose();
 </script></body></html><?php
}

add_action('init',static function(){
 if(get_current_blog_id()!==3||!function_exists('c1904_is_staff_site')||!c1904_is_staff_site()||is_admin()||(!isset($_GET['pv19'])&&!isset($_GET['viewas'])))return;
 nocache_headers();header('Cache-Control: private, no-store');header('X-Robots-Tag: noindex');
 if($_SERVER['REQUEST_METHOD']!=='GET'||!is_user_logged_in()||!is_super_admin()||wp_parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)!=='/'){status_header(403);exit;}
 if(!isset($_GET['pv19'])){pv19_launch();exit;}
 $k=sanitize_key($_GET['pv19']);$entry=pv19_roles()[$k]??null;
 if(!$entry||!wp_verify_nonce($_SERVER['HTTP_X_1904_VIEW']??'','pv19_read')){status_header(403);exit;}
 $allow=explode(' ','tab finance id day period date pg stage from to page q search filter range unit side app month year item run staff uid status category view rq week order receipt edit wash user_id customer_id customer sort mode start end s');
 $get=[];foreach($_GET as $key=>$val)if(in_array($key,$allow,true)&&is_string($val))$get[$key]=sanitize_text_field($val);
 if(in_array($get['tab']??'',['reset','forgot','login','logout'],true)){status_header(403);exit;}
 $_REQUEST=$_GET=$get;
 header('X-1904-Preview: '.$k);header("Content-Security-Policy: sandbox allow-scripts; form-action 'none'; connect-src 'none'");
 pv19_guard();
 if(!pv19_virtual($entry)){status_header(403);exit;}
 add_action('template_redirect',function(){
 $list=[];foreach(['c1904_staff'=>'Staff app','c1904_manage'=>'Team management','c1904_hr_review'=>'HR review','c1904_expenses'=>'Expense tools','c1904_finance'=>'Finance desk','c1904_ceo'=>'Executive controls'] as $cap=>$label)if(current_user_can($cap))$list[]=$label;
 if(cafe1904_service_role())$list[]=cafe1904_service_roles()[cafe1904_service_role()];
 if(fh_who())$list[]='Finance · '.fh_who();
 if(fh_who()==='manager')$list=array_merge($list,array_values(dm19_tabs()));
 header('X-1904-Access: '.rawurlencode(implode('  /  ',$list)));
 },-9998);
},-9999);
add_action('template_redirect',static function(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||!is_super_admin()||!is_user_logged_in()||isset($_GET['pv19'])||$_SERVER['REQUEST_METHOD']!=='GET'||isset($_GET['c1904_file']))return;
 ob_start(static function($h){
 if(!str_contains($h,'</body>')||!str_contains($h,'<main')||!str_contains($h,'<nav')||str_contains($h,'id="viewas19"'))return $h;
 $link='<a id="viewas19" href="/?viewas=accounts" style="display:inline-flex;align-items:center;background:#12382f;color:white;border:1px solid #c5a668;padding:9px 16px;border-radius:26px;font:600 14px system-ui;text-decoration:none;margin:6px 0">View as ↗</a>';
 return preg_replace_callback('~<main\\b[^>]*>~i',fn($m)=>$m[0].$link,$h,1);
 });
},-9999);
