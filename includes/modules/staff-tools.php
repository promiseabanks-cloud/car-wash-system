<?php
defined('ABSPATH')||exit;
function st26_pay(){
 return c1904_in_unit('carwash')&&(bool)array_intersect(wp_get_current_user()->roles,['c1904_admin','c1904_clerk']);
}
function st26_station(){
 return in_array(cafe1904_service_role(),['c1904_kitchen','c1904_chef','c1904_linechef','c1904_assistant','c1904_barista'],true);
}
function st26_staff(){return is_user_logged_in()&&(c1904_is_staff()||cafe1904_service_role()||fh_who());}
function st26_dock($links,$active=''){
 echo '<div class="dock26" role="navigation" aria-label="Quick navigation">';
 foreach($links as $id=>$v){
 [$name,$href,$icon]=$v;
 echo '<a '.($id===$active?'aria-current="page" ':'').'href="'.esc_url($href).'">'.ds19_icon($icon).'<span>'.esc_html($name).'</span></a>';
 }
 echo '</div>';
}
function st26_css(){?>
<style media="screen">
.dock26{position:fixed;z-index:45;bottom:max(12px,env(safe-area-inset-bottom));left:50%;transform:translateX(-50%);display:flex;justify-content:space-evenly;gap:3px;align-items:stretch;width:min(94%,510px);background:#132e29;color:white;border:1px solid #ffffff42;box-shadow:0 5px 24px #10242330;padding:6px;border-radius:26px}
.dock26 a,.dock26 button{flex:1;min-width:0;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:4px;text-decoration:none;font:600 12px/1.2 "DM Sans",system-ui;color:#f6f6f3;background:transparent;padding:8px 2px;border:none;border-radius:19px;cursor:pointer}
.dock26 [aria-current=page],.dock26 [aria-pressed=true],.dock26 a:hover,.dock26 button:hover{background:#ffffff19;color:#ffda87}
body:has(.dock26) main{padding-bottom:calc(96px + env(safe-area-inset-bottom))}
</style><?php }
function st26_links(){
 $a=['home'=>['Home','/','home']];
 if(st26_station())$a['demand']=['Demand','/?tab=demand','pnl'];
 if(st26_pay())$a['washer_earnings']=['Washer pay','/?tab=washer_earnings','spend'];
 if(fh_who())$a['finance']=['Finance','/?tab=expenses&finance=home','revenue'];
 if(cafe1904_service_role()==='c1904_waiter')$a['menu']=['Menu','/?tab=waiter_menu','list'];
 return $a+['preferences'=>['Settings','/?tab=preferences','settings']];
}
function st26_save(){
 $u=wp_get_current_user();$p=wp_unslash($_POST);
 if(!wp_verify_nonce($p['st26_nonce']??'','st26_'.$u->ID))return new WP_Error('session','Reload Settings before saving.');
 if(($p['do26']??'')==='profile')return c1904_save_profile($u->ID,$p,c1904_profile_upload());
 if(($p['do26']??'')!=='password'||!wp_check_password((string)($p['current']??''),$u->user_pass,$u->ID))return new WP_Error('pw','Check your current password.');
 $one=(string)($p['pass1']??'');$err=c1904_password_problem($one,(string)($p['pass2']??''));
 if($err||strlen($one)>4096||strlen(trim($one))<8)return new WP_Error('pw',$err?:'Choose a valid password.');
 wp_set_password($one,$u->ID);WP_Session_Tokens::get_instance($u->ID)->destroy_all();
 wp_set_auth_cookie($u->ID,true);c1904_send_password_changed_email(get_userdata($u->ID),true);
 return 'Password changed. Reconnect phone alerts on your devices.';
}
function st26_preferences(){
 $u=wp_get_current_user();$photo=c1904_avatar_url($u->ID);
 ?>
 <h1>Settings</h1>
 <section><div class="pair"><strong><?=esc_html($u->display_name)?></strong><a href="<?=esc_url(wp_logout_url(home_url('/')))?>">Sign out</a></div>
 <?php if(st26_station()):?><a class="pair" href="/?tab=station_settings">Sound &amp; phone alerts <span>→</span></a><?php endif;?>
 <?php if(st26_pay()):?><a class="pair" href="/?tab=washer_earnings">Washer pay <span>→</span></a><?php endif;?></section>
 <section><h2>My profile</h2>
 <form method="post" enctype="multipart/form-data">
 <?php wp_nonce_field('st26_'.$u->ID,'st26_nonce',false);?>
 <input type="hidden" name="do26" value="profile">
 <div class="flex26"><img id="pic26" alt="Profile picture" width="76" height="76" style="border-radius:50%;object-fit:cover" src="<?=esc_url($photo?:C1904_URL.'assets/icon-192.png')?>"><label>Profile picture<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" onchange="if(this.files[0])document.getElementById('pic26').src=URL.createObjectURL(this.files[0])"></label></div>
 <?php if($photo):?><label><input type="checkbox" name="remove_photo" value="1"> Remove photo</label><?php endif;?>
 <label>Full name<input name="name" required autocomplete="name" value="<?=esc_attr($u->display_name)?>"></label>
 <label>Phone number<input type="tel" name="phone" autocomplete="tel" value="<?=esc_attr(get_user_meta($u->ID,'c1904_phone',true))?>"></label>
 <label>Email<input type="email" name="email" autocomplete="email" required value="<?=esc_attr($u->user_email)?>" oninput="document.getElementById('email26').hidden=this.value===this.defaultValue"></label>
 <label id="email26" hidden>Current password to change email<input type="password" autocomplete="current-password" name="current_password"></label>
 <button>Save profile</button></form></section>
 <section><details><summary>Change password</summary><form method="post">
 <?php wp_nonce_field('st26_'.$u->ID,'st26_nonce',false);?><input type="hidden" name="do26" value="password">
 <label>Current password<input type="password" autocomplete="current-password" name="current" required></label>
 <label>New password<input type="password" name="pass1" minlength="8" autocomplete="new-password" required></label>
 <label>Confirm new password<input type="password" name="pass2" minlength="8" autocomplete="new-password" required></label>
 <button>Change password</button></form></details><a class="pair" href="<?=esc_url(c1904_forgot_url())?>">Forgot your password? <span>→</span></a></section>
 <?php
}
function st26_rank($a,$b,$bar){
 global $wpdb;
 $map=kb19_items($bar);$rows=[];
 foreach(c1904_cafe_items() as $it)if(isset($map[$it->id]))$rows[$it->id]=['name'=>$it->name,'type'=>$map[$it->id],'qty'=>0,'orders'=>0];
 $end=gmdate('Y-m-d',strtotime($b.' +1 day'));$last=0;$table=c1904_table('cafe_orders');
 do{
 $orders=$wpdb->get_results($wpdb->prepare("SELECT id,items FROM $table WHERE status='OK' AND created_at>=%s AND created_at<%s AND id>%d ORDER BY id LIMIT 400",$a.' 00:00:00',$end.' 00:00:00',$last));
 foreach($orders as $o){$last=$o->id;$seen=[];
 foreach(c1904_cafe_lines($o) as $l){
 $id=(int)$l['id'];if(!isset($map[$id]))continue;
 $rows[$id]??=['name'=>$l['name'],'type'=>$map[$id],'qty'=>0,'orders'=>0];
 $rows[$id]['qty']+=(int)$l['qty'];if(!isset($seen[$id]))$rows[$id]['orders']++;
 $seen[$id]=1;
 }}
 }while(count($orders)===400);
 uasort($rows,fn($x,$y)=>$y['qty']<=>$x['qty']?:strcasecmp($x['name'],$y['name']));
 return $rows;
}
function st26_demand(){
 [$a,$b,$key,$opts]=fv_period();$today=c1904_today();$bar=kb19_bar();
 if(isset($_GET['from'],$_GET['to'])){$a=tx1904_day($_GET['from']);$b=tx1904_day($_GET['to']);$key='custom';}
 echo '<h1>'.($bar?'Drink demand':'Kitchen demand').'</h1><div class="flex26">';
 foreach($opts as $k=>$v)echo '<a class="chip '.($key===$k?'chosen26':'').'" href="/?tab=demand&amp;period='.$k.'">'.$v[0].'</a>';
 echo '</div>';
 if(!$a||!$b||$b>$today||$a>$b||strtotime($b)-strtotime($a)>90*86400){echo '<section>Choose up to 91 days ending today or earlier.</section>';return;}
 $rows=st26_rank($a,$b,$bar);
 ?>
 <section><form class="range26" method="get"><input type="hidden" name="tab" value="demand"><label>From<input type="date" name="from" required max="<?=$today?>" value="<?=$a?>"></label><label>To<input type="date" name="to" required max="<?=$today?>" value="<?=$b?>"></label><button>Apply</button></form>
 <div class="flex26"><label>Rank by<select id="metric26"><option value="qty">Units sold</option><option value="orders">Order count</option></select></label>
 <label>Show<select id="sort26"><option value="-1">Highest first</option><option value="1">Lowest first</option></select></label>
 <?php if(!$bar):?><label>Products<select id="type26"><option value="fresh">Made to order</option><option value="ready">Ready-made</option><option value="">All kitchen items</option></select></label><?php endif;?></div>
 <label>Find an item<input type="search" id="find26" placeholder="Search products"></label></section>
 <div id="best26" role="status"></div><section id="ranking26">
 <?php foreach($rows as $id=>$r):?>
 <article data-type="<?=$r['type']?>" data-qty="<?=$r['qty']?>" data-orders="<?=$r['orders']?>">
 <div class="flex26"><strong></strong><?php if(isset(ds19_photos()[$id])):?><img loading="lazy" width="60" height="60" style="object-fit:contain" src="<?=esc_url(ds19_photos()[$id])?>" alt=""><?php endif;?>
 <div><b><?=esc_html($r['name'])?></b><br><small><?=$r['qty']?> sold · <?=$r['orders']?> orders</small></div></div>
 <div class="track26"><i></i></div></article>
 <?php endforeach;?></section><p>Paid orders only. Each receipt counts once per product, even when several units were ordered. Bars compare each item with the highest result.</p>
 <script>
 (()=>{
 const el=id=>document.getElementById(id+'26'),box=el('ranking'),all=[...box.querySelectorAll('article')];
 function show(){
 const metric=el('metric').value,type=el('type')?.value||'',sort=+el('sort').value,term=el('find').value.toLowerCase().trim();
 const name=r=>r.querySelector('b').textContent,n=r=>+r.dataset[metric];
 const list=all.filter(r=>(!type||r.dataset.type===type)&&name(r).toLowerCase().includes(term)).sort((a,b)=>sort*(n(a)-n(b))||name(a).localeCompare(name(b)));
 const high=Math.max(0,...list.map(n)),leaders=list.filter(r=>n(r)===high);
 el('best').textContent=!list.length?'No matching products':!high?'No paid demand in this period':(leaders.length>1?'Joint leaders · ':'Top seller · ')+leaders.map(name).join(', ')+' · '+high+(metric==='qty'?' units':' orders');
 box.hidden=!list.length;
 list.forEach((r,i)=>{r.querySelector('strong').textContent='#'+(1+list.filter(a=>n(a)>n(r)).length);r.querySelector('i').style.width=(high?n(r)*100/high:0)+'%'});
 box.replaceChildren(...list)
 }
 for(const f of document.querySelectorAll('select,#find26'))f.addEventListener('input',show);show();
 })();
 </script><?php
}

add_action('template_redirect',function(){
 if(get_current_blog_id()!==3||!function_exists('c1904_is_staff_site')||!c1904_is_staff_site()||!st26_staff())return;
 $tab=$_GET['tab']??'';
 if(!in_array($tab,['preferences','demand','washer_earnings'],true))return;
 if(($tab==='demand'&&!st26_station())||($tab==='washer_earnings'&&!st26_pay()))wp_die('Unavailable for this role.','',['response'=>403]);
 nocache_headers();status_header(200);$msg=null;
 if($_SERVER['REQUEST_METHOD']==='POST'){
 if($tab!=='preferences'||isset($GLOBALS['pv19_assignment']))wp_die('Preview only.','',['response'=>403]);
 $msg=st26_save();
 if(!is_wp_error($msg)){wp_safe_redirect(home_url('/?tab=preferences&saved='.(str_starts_with($msg,'Password')?'password':(str_contains($msg,'email')?'email':'profile'))));exit;}
 }
 ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>1904 Staff · <?=esc_html(ucfirst(str_replace('_',' ',$tab)))?></title><?php ds19_style();st26_css();?>
 <style>*{box-sizing:border-box}body{margin:0;line-height:1.5}main{width:min(94%,850px);margin:22px auto}body>header{display:flex;align-items:center;justify-content:space-between;padding:16px 4%}a{color:inherit;text-decoration:none}section{background:white;border:1px solid var(--edge19);border-radius:20px;padding:clamp(14px,3vw,24px);margin:14px 0;overflow-wrap:anywhere}summary,label{font-weight:650;cursor:pointer}label{display:block;font-size:14px;margin:10px 0}label[hidden]{display:none}h2{margin-top:0}button,.chip,nav a,input,select{border-radius:15px;padding:12px;font:inherit;color:inherit;min-width:0;max-width:100%;background:white;border:1px solid #dadfd7}input:not([type=checkbox]),select{display:block;width:100%;min-height:46px;margin-top:5px;font-size:16px}button,.chosen26,#best26{background:#15382f;color:white;border:none;cursor:pointer}button{font-weight:700}.pair,.flex26,nav,.row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.pair{justify-content:space-between;padding:13px 0;border-bottom:1px solid #eee}.flex26 label,.row>*{flex:1 1 130px;min-width:0}.chip,nav a{font-size:14px;font-weight:650;padding:9px 12px}.tile{padding:14px;background:#eff3ec;border-radius:14px}.tile b{display:block;font-size:22px}.range26{display:grid;grid-template-columns:repeat(2,minmax(0,1fr)) auto;align-items:end;gap:10px}.range26 button{margin-bottom:10px}.range26 label{min-width:0}#best26{padding:18px;border-radius:18px;font:800 23px var(--title19);cursor:auto}#ranking26 article{padding:11px 0}#ranking26 strong{min-width:33px}#ranking26 .flex26 div{flex:1}.track26{margin-top:10px;height:7px;background:#eeeae2;border-radius:8px;overflow:hidden}.track26 i{display:block;height:100%;background:#226b53}article:first-child i{background:#e5a124}.flex26 label:has(input[type=file]){overflow:hidden}
 @media(max-width:550px){.range26{grid-template-columns:repeat(2,minmax(0,1fr))}.range26 button{grid-column:1/-1}.range26 input{padding:6px}.flex26{gap:7px}.chip{font-size:13px;padding:8px}.flex26 select{font-size:14px}.flex26 label{margin:4px 0}}</style></head>
 <body><header><b>1904 Staff</b><a href="/">Dashboard →</a></header><main>
 <?php if(is_wp_error($msg))echo '<section role="alert">'.esc_html($msg->get_error_message()).'</section>';
 elseif(isset($_GET['saved']))echo '<section role="status">'.esc_html(['password'=>'Password changed. Reconnect phone alerts in Settings.','email'=>'Check your new email to confirm the change.'][''.sanitize_key($_GET['saved'])]??'Profile saved.').'</section>';
 if($tab==='preferences')st26_preferences();elseif($tab==='demand')st26_demand();else{echo '<h1>Washer pay</h1>';dm19_payview(true);}
 st26_dock(st26_links(),$tab);?></main></body></html><?php exit;
},-249);

add_action('wp_head',function(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||!st26_staff()||isset($_GET['cafe_display']))return;
 ?><style media="screen">.quick26{display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 14px;align-items:center}.quick26 a{display:flex;align-items:center;gap:7px;padding:10px 14px;background:var(--card);color:var(--ink);border-radius:24px;font-weight:650;font-size:14px;border:1px solid var(--line)}.quick26 img{border-radius:50%;width:23px;height:23px;object-fit:cover}</style>
 <script>document.addEventListener('DOMContentLoaded',()=>{
 const host=document.querySelector('main.ui-main');if(!host)return;
 const box=document.createElement('div');box.className='quick26 no-print';
 box.innerHTML=<?=wp_json_encode((st26_pay()?'<a href="/?tab=washer_earnings">'.ds19_icon('spend').'Washer pay</a>':'').'<a href="/?tab=preferences">'.(c1904_avatar_url(get_current_user_id())?'<img alt="" src="'.esc_url(c1904_avatar_url(get_current_user_id())).'">':ds19_icon('settings')).'Settings</a>',JSON_HEX_TAG)?>;host.prepend(box);
 });</script><?php
},900);
