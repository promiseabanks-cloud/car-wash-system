<?php
if (!defined('ABSPATH')) exit;
function cafe1904_service_roles(){
    return ['c1904_waiter'=>'Waiter','c1904_kitchen'=>'Café Manager','c1904_chef'=>'Head Chef','c1904_linechef'=>'Chef','c1904_assistant'=>'Assistant Chef','c1904_barista'=>'Barista'];
}
function cafe1904_service_role(){
    if (!function_exists('c1904_is_staff_site') || !c1904_is_staff_site()) return '';
    return array_key_first(array_intersect_key(cafe1904_service_roles(),array_flip(wp_get_current_user()->roles))) ?: '';
}
function cafe1904_team_access(){
    return cafe1904_waiter_access() && current_user_can('c1904_manage');
}
function cafe1904_head_invite($role,$post){
    return $role==='c1904_chef' && ($post['c1904_staff_action']??'')==='invite_cafe_chef'
        && !array_intersect(['role','user_id','password','unit'],array_keys($post));
}
add_action('init',function(){
    if (!function_exists('c1904_is_staff_site') || !c1904_is_staff_site()) return;
    foreach(cafe1904_service_roles() as $role=>$label) if(!get_role($role)) add_role($role,$label,['read'=>true]);
    $action=sanitize_key($_POST['c1904_staff_action']??'');
    $invite=$action==='invite_cafe_chef';
    if(!$invite&&!in_array($action,['add_staff','change_role','set_unit'],true)) return;
    $post=wp_unslash($_POST);
    if($invite){
        if(!is_user_logged_in()||!cafe1904_head_invite(cafe1904_service_role(),$post))wp_die('Head Chef access required.','',['response'=>403]);
        check_admin_referer('c1904s_invite_cafe_chef','_c1904');
        $post['role']='c1904_linechef';
    }
    $role=(string)($post['role']??'');
    $me=get_current_user_id();
    $base=$invite?home_url('/'):c1904_staff_link('team');
    $uid=(int)($post['user_id']??0);
    $u=$uid && $action!=='add_staff'?get_userdata($uid):false;
    $roles=cafe1904_service_roles();
    $old=$u?array_key_first(array_intersect_key($roles,array_flip($u->roles))):null;
    if(!isset($roles[$role]) && !$old) return;
    if(!is_string($post['role']??'')) wp_die('Invalid role.');
    if(!$invite&&!cafe1904_team_access()) wp_die('Café manager access required.');
    check_admin_referer('c1904s_'.$action,'_c1904');
    if($role==='c1904_kitchen'&&!current_user_can('c1904_ceo')&&!is_super_admin())wp_die('Executive access required.');
    if($action==='set_unit') c1904_redirect_with($base,'This role works at the Café.',true);
    if($action==='change_role'){
        $r=cafe1904_change_team_role($uid,$role,$me);
        c1904_redirect_with($base,is_wp_error($r)?$r->get_error_message():$r,is_wp_error($r));exit;
    }
    $email=sanitize_email($post['email']??'');
    $name=sanitize_text_field($post['name']??'');
    $existing=email_exists($email);
    if($invite&&(!$name||!is_email($email)))c1904_redirect_with($base,'Enter a full name and a valid email address.',true);
    if($existing && is_user_member_of_blog($existing,get_current_blog_id()))
        c1904_redirect_with($base,'Use Change role with CEO access for an existing staff member.',true);
    $pass  = trim( (string) ( $post['password'] ?? '' ) );
			if ( ! $name || ! is_email( $email ) || ( '' !== $pass && strlen( $pass ) < 8 ) ) {
				c1904_redirect_with( $base, 'Enter a name and a valid email. A starting password needs 8 or more characters, or leave it blank.', true );
			}
			$uid = email_exists( $email );
			$new = ! $uid;
            if($invite&&!$new)c1904_redirect_with($base,'This email already has an account. Ask a manager to review it.',true);
			if ( $new ) {
				$uid = wp_insert_user(
					array(
						'user_login'   => sanitize_user( current( explode( '@', $email ) ) . wp_rand( 10, 99 ), true ),
						'user_email'   => $email,
						'user_pass'    => '' !== $pass ? $pass : wp_generate_password( 24 ),
						'display_name' => $name,
						'first_name'   => $name,
						'role'         => $role,
					)
				);
				if ( is_wp_error( $uid ) ) {
					c1904_redirect_with( $base, $uid->get_error_message(), true );
				}
			} else {
				// An existing account keeps its role unless the person adding them outranks it:
				// only the CEO or a super admin may change a manager, CEO or admin, and nobody can touch a super admin.
				$senior = user_can( $uid, 'c1904_manage' ) || user_can( $uid, 'c1904_ceo' ) || user_can( $uid, 'manage_options' );
				if ( is_super_admin( $uid ) || (int) $uid === (int) $me || ( $senior && ! current_user_can( 'c1904_ceo' ) ) ) {
					c1904_redirect_with( $base, 'That person is already on the team at manager level or above. Only the CEO can change their role.', true );
				}
				$ok=add_user_to_blog( get_current_blog_id(), $uid, $role );
                if(is_wp_error($ok)) c1904_redirect_with($base,$ok->get_error_message(),true);
			}
			
    update_user_meta($uid,'c1904_unit','cafe');
    $person=get_userdata($uid);
    $guide=$role==='c1904_waiter'?'Open Menu to take orders and share the code with the counter. My orders shows your completed sales.':'Open Kitchen to see today’s paid tickets and item quantities.';
    if($role==='c1904_barista')$guide='Open the bar queue to see new drinks. Enable sounds and phone alerts on your device.';
    if($role==='c1904_kitchen')$guide='Open Finance to review Café transactions, kitchen activity and physical stock counts.';
    if(in_array($role,['c1904_chef','c1904_linechef','c1904_assistant'],true))$guide='Open the kitchen order queue, enable sound and log batches under Pastries.';
    c1904_send_email($person->user_email,'You have been added to the 1904 team as '.$roles[$role],[
        'title'=>'Welcome to the team, '.esc_html(c1904_first_name($person)).'!',
        'eyebrow'=>'1904 Staff','tone'=>'mint','preheader'=>$roles[$role].' · Café',
        'intro'=>'<p>'.$guide.'</p>',
        'body'=>c1904_email_rows(['Your role'=>$roles[$role],'Staff app'=>C1904_STAFF_DOMAIN,'Log in with'=>$person->user_email]),
        'cta'=>$new?['Set your password',c1904_password_link($person,true)]:['Open staff app',home_url('/')],
        'note'=>'Sign in with your email at '.C1904_STAFF_DOMAIN]);
    add_filter('wp_mail',function($mail)use($roles,$role){
        foreach(['subject','message'] as $key) $mail[$key]=str_replace('Clerk',$roles[$role],$mail[$key]);
        return $mail;
    });
    c1904_send_staff_added_alerts($uid,$role,$me);
    c1904_redirect_with($base,$name.' is on the team.');exit;
},9);
function cafe1904_team_label($role){return cafe1904_service_roles()[$role]??c1904_role_name($role);}
function cafe1904_change_team_role( $uid, $role, $by ) {
	$roles = array( 'c1904_clerk', 'c1904_admin', 'c1904_manager', 'c1904_ceo', 'c1904_accountant', 'c1904_cfo', 'c1904_hr', 'c1904_waiter', 'c1904_kitchen', 'c1904_chef', 'c1904_linechef', 'c1904_assistant', 'c1904_barista' );
	if ( ! current_user_can( 'c1904_ceo' ) ) {
		return new WP_Error( 'c1904_role', 'Only the CEO can change staff roles.' );
	}
	if ( ! in_array( $role, $roles, true ) ) {
		return new WP_Error( 'c1904_role', 'Pick Clerk, Admin, Manager, CEO, Accountant or CFO.' );
	}
	$blog = get_current_blog_id();
	$u    = $uid ? get_userdata( $uid ) : false;
	if ( ! $u || ! is_user_member_of_blog( $uid, $blog ) || ! array_intersect( $roles, (array) $u->roles ) ) {
		return new WP_Error( 'c1904_role', 'That person is not on the staff team.' );
	}
	if ( (int) $uid === (int) $by ) {
		return new WP_Error( 'c1904_role', 'You cannot change your own role. Ask another CEO.' );
	}
	if ( is_super_admin( $uid ) || in_array( 'administrator', (array) $u->roles, true ) ) {
		return new WP_Error( 'c1904_role', 'Admin accounts cannot be changed here.' );
	}
	$old = current( array_intersect( $roles, (array) $u->roles ) );
	if ( $old === $role && 1 === count( (array) $u->roles ) ) {
		return $u->display_name . ' is already a ' . cafe1904_team_label( $role ) . '.';
	}
	if ( 'c1904_ceo' === $old && 'c1904_ceo' !== $role && count( get_users( array( 'role' => 'c1904_ceo', 'fields' => 'ID', 'blog_id' => $blog ) ) ) <= 1 ) {
		return new WP_Error( 'c1904_role', $u->display_name . ' is the only CEO. Make someone else CEO first.' );
	}
	$u->set_role( $role ); // Replaces every role on this site, so no leftover higher role.
	if(isset(cafe1904_service_roles()[$role])) update_user_meta($uid,'c1904_unit','cafe');
    clean_user_cache( $uid );
	c1904_fin_audit( 'role changed', $u->display_name . ': ' . cafe1904_team_label( $old ) . ' to ' . cafe1904_team_label( $role ) );
	$label=cafe1904_team_label($role);
    c1904_send_email($u->user_email,'Your 1904 staff role changed',[
        'title'=>'Your new role is '.esc_html($label),'eyebrow'=>'1904 Staff','tone'=>'mint','preheader'=>$label,
        'intro'=>'<p>Sign in with your usual email and password.</p>',
        'body'=>c1904_email_rows(['Previous role'=>cafe1904_team_label($old),'New role'=>$label]),
        'cta'=>['Open staff app',home_url('/')],'note'=>'Contact your manager if this change was unexpected.']);
	return sprintf( '%s is now a %s. We emailed them.', $u->display_name, cafe1904_team_label( $role ) );
}


add_action('pre_get_users',function($query){
    $roles=$query->get('role__in');
    if(function_exists('c1904_is_staff_site') && ($_GET['tab']??'')==='team' && is_array($roles) && in_array('c1904_clerk',$roles,true) && in_array('c1904_hr',$roles,true) && cafe1904_team_access())
        $query->set('role__in',array_unique(array_merge($roles,array_keys(cafe1904_service_roles()))));
});
function cafe1904_team_html($html,$users){
    $roles=cafe1904_service_roles();
    $choices='';
    foreach($roles as $slug=>$label) $choices.='<label><input type="radio" name="role" value="'.$slug.'"><span>'.$label.'</span></label>';
    $marker='<span>Clerk</span></label>';
    $html=str_replace($marker,$marker.$choices,$html);
    $html=str_replace('</head>','<style id="cafe-role-layout">.ui-seg.ui-seg--chips:has(>label>input[name="role"]){display:flex;flex-wrap:wrap;gap:10px 8px;border-radius:0;min-width:0}.ui-seg.ui-seg--chips>label:has(>input[name="role"]){flex:1 0 auto;min-width:88px}.ui-seg.ui-seg--chips>label>input[name="role"]+span{box-sizing:border-box;padding:9px 17px;white-space:nowrap;line-height:1.3;min-height:46px}</style></head>',$html);
    $html=preg_replace_callback('~<div class="ui-item">.*?(?=<div class="ui-item">|</div></section>)~s',function($m)use($roles,$users){
        $row=$m[0];$current='';
        foreach($users as $email=>$slug) if(str_contains($row,' · '.esc_html($email).'</small>') || str_contains($row,' · '.esc_html($email).' · ')){
            $current=$slug;
            $row=str_replace('<small>Clerk · ','<small>'.$roles[$slug].' · ',$row);
            $row=preg_replace('~<form [^>]*data-busy>\s*<input [^>]*value="set_unit".*?</form>~s','<small>Works at Cafe</small>',$row);
            break;
        }
        return preg_replace_callback('~<select name="role"[^>]*>.*?</select>~s',function($m)use($current,$roles){
            $select=$current?str_replace(' selected="selected"','',$m[0]):$m[0];
            $opts='';
            foreach($roles as $slug=>$label) $opts.='<option value="'.$slug.'"'.selected($slug,$current,false).'>'.$label.'</option>';
            return str_replace('</select>',$opts.'</select>',$select);
        },$row);
    },$html);
    return $html.'<script>document.querySelectorAll("input[type=radio][name=role]").forEach(r=>r.addEventListener("change",()=>{const fixed=["c1904_waiter","c1904_kitchen","c1904_chef","c1904_assistant","c1904_linechef","c1904_barista"].includes(r.value);r.form.querySelectorAll("input[name=unit]").forEach(u=>{u.disabled=fixed&&u.value!=="cafe";if(fixed&&u.value==="cafe")u.checked=true})}))</script>';
}
function w19_served($orders,$key){
 $served=[];
 if(function_exists('wp_prime_option_caches'))wp_prime_option_caches(array_map(fn($o)=>'cafe1904_waiter_order_'.$o->id,$orders));
 foreach($orders as $o){
 if($o->status!=='OK'||(get_option('cafe1904_waiter_order_'.$o->id)['id']??'')!==$key)continue;
 $served[]=$o;
 }
 return $served;
}
function cafe1904_tickets($orders,$waiter){
    if(function_exists('wp_prime_option_caches')) wp_prime_option_caches(array_map(fn($o)=>'cafe1904_waiter_order_'.$o->id,$orders));
    $count=0;
    foreach($orders as $o){
        $profile=get_option('cafe1904_waiter_order_'.$o->id);
        if($waiter ? (($profile['id']??'')!==$waiter) : $o->status!=='OK') continue;
        $count++; ?>
        <article class="history19"><small><?= esc_html(c1904_cafe_receipt_no($o).' · '.mysql2date('g:i a',$o->created_at)) ?></small>
        <h2><?= esc_html(explode(' ',trim($o->customer_name??''))[0]?:'Walk-in') ?></h2>
<?php foreach(c1904_cafe_lines($o) as $line)ds19_line($line); ?>
        <footer><?= esc_html($waiter ? ($o->status==='OK'?'Paid':'Voided').' · '.c1904_naira($o->amount) : ($profile['name']??'Counter').' · '.($o->stage?:'Paid')) ?></footer></article>
    <?php }
    if(!$count) echo '<p>No orders yet for this day.</p>';
}
add_action('template_redirect',function(){
    $tab=$_GET['tab']??'';
    if($tab==='team' && cafe1904_team_access()){
        $users=[];
        foreach(get_users(['role__in'=>array_keys(cafe1904_service_roles())]) as $u) $users[$u->user_email]=current($u->roles);
        ob_start(fn($html)=>cafe1904_team_html($html,$users));
    }
    $role=cafe1904_service_role();
    if($role==='c1904_barista')return;
    if(!$role || $tab==='reset') return;
    $wait=$role==='c1904_waiter';
    if($wait && $tab==='waiter_menu') return;
    nocache_headers();
    $today=c1904_today();
    $day=$wait ? sanitize_text_field($_GET['day']??$today) : $today;
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)||$day>$today||gmdate('Y-m-d',strtotime($day))!==$day) $day=$today;
    if($wait){
    $all=c1904_cafe_orders_between($day,$day);
    $wk='staff_'.get_current_user_id();
    $served=w19_served($all,$wk);
    if(isset($_POST['w19_size'])){
     check_admin_referer('w19_'.$day,'w19_token');
     $sizes=[];
     foreach($served as $s){
      $qty=filter_var($_POST['w19_size'][$s->id]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>200]]);
      if($qty!==false)$sizes[$s->id]=$qty;
     }
     $prior=get_option('w19_'.$wk.'_'.$day,[]);
     update_option('w19_'.$wk.'_'.$day,$sizes+$prior,false);
     wp_safe_redirect(home_url('/?day='.$day.'&served=1'));exit;
    }
    $sizes=get_option('w19_'.$wk.'_'.$day,[]);
    $people=array_sum(array_map(fn($s)=>$sizes[$s->id]??1,$served));
    }
    nocache_headers();status_header(200); ?>
    <!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>1904 Café · <?= $wait?'My orders':'Kitchen' ?></title>
    <style>*{box-sizing:border-box}body{margin:0;background:#f6f4ee;color:#183a30;font:16px system-ui}nav,form{display:flex;align-items:center;gap:12px;flex-wrap:wrap}nav{background:#15382f;color:white;padding:14px 5%;position:sticky;top:0}a{color:inherit}nav b{margin-right:auto}button,input,.menu{border:0;padding:13px;border-radius:12px;font:inherit;background:white;color:#15382f}.menu,button{background:#f8bd50;text-decoration:none;font-weight:bold}main{max-width:1100px;margin:32px auto;padding:0 5%}section{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,285px),1fr));gap:16px;margin-top:24px;align-items:start}article{background:white;padding:22px;border-radius:20px;overflow-wrap:anywhere}small,footer{font-weight:bold;color:#487061}footer{border-top:1px solid #ddd;padding-top:15px}h2{margin:8px 0}body{background:#f5f5ef;font:16px/1.5 "Segoe UI",system-ui,sans-serif;color:#17382f}nav{background:#10342d;border-bottom:1px solid #ffffff25;z-index:4;padding:12px max(4%,calc((100% - 1120px)/2))}nav b{letter-spacing:-.5px;font-size:19px}.menu,button{color:#122d26;background:#ffc454;padding:12px 19px;border-radius:30px}nav a:not(.menu){font-size:14px}main{max-width:1160px;padding:0 20px;margin:26px auto 64px}h1{font-size:clamp(26px,4vw,44px);letter-spacing:-.045em;margin:0 0 16px;line-height:1.15}main>form{gap:8px}main>form a{font-weight:600;text-decoration:none;padding:10px 16px;border:1px solid #cedad4;border-radius:24px}input{border:1px solid #cdd9d3;border-radius:14px;padding:10px}#guests{background:#fff;border-radius:26px;margin:22px 0 32px;overflow:hidden}#guests summary{display:flex;align-items:center;justify-content:space-between;gap:16px;isolation:isolate;position:relative;background:#123e33;overflow:hidden;color:white;padding:clamp(22px,4vw,44px);cursor:pointer;flex-wrap:wrap}#guests summary:after{content:"";position:absolute;inset:0;z-index:-1;background:repeating-radial-gradient(circle at 91% 140%,transparent 0 16px,#9fe4b923 17px 18px,transparent 19px 28px);mask-image:linear-gradient(90deg,transparent 20%,black)}.gnum{font-weight:750;font-size:clamp(76px,10vw,124px);line-height:1;letter-spacing:-.07em;color:#ffce70;display:block}.gdesc{font-size:19px;font-weight:600}.gstatus{display:flex;gap:20px;align-items:center;flex-wrap:wrap}.gstatus b{font-size:32px;display:block;line-height:1.1}.gstatus span{color:#dbefe6}.gopen{display:inline-block;border-radius:28px;background:#ffcb6b;color:#14342a;padding:13px 20px;font-weight:700}#guests[open] .gopen:after{content:" ↑"}#guests:not([open]) .gopen:after{content:" ↓"}article{border-radius:18px;border:1px solid #dde5db;position:relative;display:flex;flex-direction:column;min-height:100%}article h2{letter-spacing:-.04em;line-height:1.2;font-size:26px;margin:14px 0}article p{margin:0 0 8px}article small{display:flex;align-items:center;justify-content:space-between}article footer{margin-top:auto;border-top:1px dashed #c8d6cc;padding-top:14px}article p:last-of-type{margin-bottom:22px}.orderFilter{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.orderFilter input{max-width:100%;flex:0 1 320px}section{align-items:stretch;grid-template-columns:repeat(auto-fill,minmax(min(100%,305px),1fr))}article[hidden]{display:none}a:focus-visible,button:focus-visible,summary:focus-visible{outline:3px solid #f29d22}@media(max-width:560px){main{padding:0 14px}nav{gap:8px}nav b{font-size:16px}.menu,button{font-size:14px;padding:11px 15px}#guests summary{padding:22px}.gstatus{width:100%;justify-content:space-between}.gdesc{font-size:17px}main>form a{font-size:14px}#guests{border-radius:20px}.orderFilter input{flex:1 1 180px;min-width:0}}@media(max-width:560px){main>form{display:grid;grid-template-columns:minmax(118px,1fr) auto auto;gap:6px}main>form input{min-width:0;width:100%;padding:8px;font-size:14px}main>form a{padding:10px 11px}main>form noscript{display:none}.orderFilter input{flex-basis:100%}}</style><?php ds19_style();?><style>body>nav{z-index:4}#guests summary{background:radial-gradient(circle at 68% 150%,transparent 40%,#ffffff0a 40% 52%,transparent 52% 62%,#ffffff08 62% 74%,transparent 74%),#16352c}#guests .gnum{font:800 clamp(44px,6vw,78px) var(--title19)}main h1{font-size:clamp(29px,4vw,45px);margin:8px 0 18px}main>form input,.orderFilter input{border:1px solid #dedcd3;border-radius:30px}article.history19 .menu19:last-of-type{margin-bottom:12px}.orderFilter{margin-top:26px}body>nav a.menu{border-radius:30px;padding:12px 20px}</style>
    <nav><b>1904 Café</b><?php if($wait): ?><a class="menu" href="/?tab=waiter_menu">Open menu</a><?php endif; ?><a href="<?= esc_url(wp_logout_url(home_url('/'))) ?>">Sign out</a></nav>
    <main><small>1904 Café &nbsp; / &nbsp; Table service</small><h1>Welcome, <?=esc_html(explode(' ',trim(wp_get_current_user()->display_name))[0])?></h1>
    <?php if($wait):
    ?>
    <form method="get"><input type="date" aria-label="Order date" onchange="if(this.value&&this.validity.valid)this.form.submit()" name="day" max="<?= $today ?>" value="<?= $day ?>"><noscript><button>View day</button></noscript><a href="/">Today</a><a href="/?day=<?=esc_attr(tx1904_presets()['yesterday'][1])?>">Yesterday</a></form>
    <details id="guests" <?=isset($_GET['served'])?'open':''?>>
    <summary><div class="gdesc"><span class="gnum"><?=$people?></span>Guests served <?=$day===$today?'today':'on '.esc_html(mysql2date('j M Y',$day))?></div><div class="gstatus"><span><b><?=count($served)?></b>Paid orders</span><strong class="gopen">Guest list</strong></div></summary>
    <form method="post" style="display:block;padding:18px"><?php wp_nonce_field('w19_'.$day,'w19_token'); ?>
    <p>Each paid ticket starts at one person. Enter the group size or use zero for an additional order from guests already counted.</p>
    <?php foreach($served as $s): ?><label style="display:flex;align-items:center;justify-content:space-between;border-top:1px solid #deded6;padding:10px 0"><span><b><?=esc_html(trim($s->customer_name??'')?:'Walk-in')?></b><br><small><?=esc_html(c1904_cafe_receipt_no($s).' · '.mysql2date('g:i a',$s->created_at))?></small></span><input style="width:88px;background:#f6f4ee" aria-label="Guests on <?=esc_attr(c1904_cafe_receipt_no($s))?>" type="number" min="0" max="200" required name="w19_size[<?=(int)$s->id?>]" value="<?=(int)($sizes[$s->id]??1)?>"></label><?php endforeach; ?>
    <?php if($served): ?><button>Save guest counts</button><?php else: ?>No paid orders assigned to you.<?php endif; ?></form></details><div class="orderFilter"><h2>Order history</h2><input type="search" aria-label="Find an order" placeholder="Search orders" oninput="for(const a of document.querySelectorAll('main section article'))a.hidden=!a.textContent.toLowerCase().includes(this.value.toLowerCase().trim())"></div>
    <?php else: ?><p>Paid orders · Updates every 30 seconds</p><script>setTimeout(()=>location.reload(),30000)</script><?php endif; ?>
    <section class="photoGrid"><?php cafe1904_tickets($all??c1904_cafe_orders_between($day,$day),$wait?'staff_'.get_current_user_id():''); ?></section><?php st26_css();st26_dock(st26_links(),'home');?></main></html>
    <?php exit;
},-200);
