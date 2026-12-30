<?php
defined('ABSPATH')||exit;
function t14_water($l){return in_array((int)($l['id']??0),[12,64],true)||preg_match('/^\s*bottled\s+water\b/i',$l['name']??'');}
function t14_calc(&$lines,$wash=false,$rates=null){
 $sum=0;$base=0;
 foreach($lines as &$l){unset($l['tax14']);$sum+=$v=(int)$l[$wash?'amount':'line'];if($wash||!t14_water($l))$base+=$v;}
 unset($l);
 [$vr,$cr]=$rates??($wash?get_option('t14_wash',[0,0]):tx16_rates());
 $v=(int)round($base*$vr/10);$c=(int)round($base*$cr/10);$add=(int)round(($v+$c)/100);
 if($lines)$lines[0]['tax14']=['subtotal'=>$sum,'base'=>$base,'vat'=>$v,'cons'=>$c,'round'=>$add*100-$v-$c,'rates'=>[$vr,$cr]];
 return $sum+$add;
}
function t14_read($o){
 $lines=json_decode($o->items,true);$t=$lines[0]['tax14']??null;
 if(!$t)return null;
 $orig=$t['subtotal']*100+$t['vat']+$t['cons']+$t['round'];$paid=$o->status==='OK'?max(0,100*((int)$o->amount-(int)($o->delivery_fee??0))):0;
 if($orig>0&&$paid!==$orig){foreach(['vat','cons','round','base']as $k)$t[$k]=(int)round($t[$k]*$paid/$orig);$t['adjusted']=true;}
 $t['net']=$paid-$t['vat']-$t['cons']-$t['round'];return $t;
}
function t14_cash($n){return '₦'.number_format($n/100,2);}
function t14_text($t){
 if(!$t)return '';
 $s=['Subtotal'=>t14_cash($t['net']),'VAT 7.5%'=>t14_cash($t['vat']),'Consumption 5%'=>t14_cash($t['cons'])];
 if(!$t['rates'][0])unset($s['VAT 7.5%']);if(!$t['rates'][1])unset($s['Consumption 5%']);
 if($t['round'])$s['Rounding']=t14_cash($t['round']);
 $out='';foreach($s as $k=>$v)$out.='<div style="display:flex;justify-content:space-between;gap:4px;font:11px/1.5 monospace"><span>'.$k.'</span><span>'.$v.'</span></div>';
 return $out;
}

add_action('wp_footer',function(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||!in_array(fh_who(),['manager','executive','accounts','cfo','control','viewer'],true))return;
 $tab=$_GET['tab']??c1904_home_screen();
 if(!in_array($tab,['dashboard','combined','cafe_dash','cafe_sales','reports','hub','today','cafe_orders','fin_today'],true))return;
 $units=fh_units();
 if(str_starts_with($tab,'cafe'))unset($units['carwash']);
 if(in_array($tab,['today','dashboard','reports'],true))unset($units['cafe']);
 if(!$units)return;
 $a=tx1904_day($_GET['from']??'')?:c1904_today();$b=tx1904_day($_GET['to']??'')?:c1904_today();
 if($a>$b||strtotime($b)-strtotime($a)>366*86400)return;
 $s=t14_data($a,$b,$units);$link=fh_url('tax',$a===$b?['date'=>$a]:['from'=>$a,'to'=>$b]);
 ?>
 <template id="summary14"><a class="no-print" style="display:flex;align-items:center;gap:12px;justify-content:space-between;flex-wrap:wrap;background:#123b31;color:#fff;padding:16px 20px;border-radius:18px;margin:12px 0;text-decoration:none" href="<?=esc_url($link)?>"><span><small style="display:block;color:#c7e3d6"><?=esc_html(implode(' + ',$units).' · '.($a===$b?$a:$a.' – '.$b))?></small><strong style="font-size:19px">Tax <?=t14_cash($s['vat']+$s['cons'])?></strong></span><small style="color:white">VAT <?=t14_cash($s['vat'])?> · Consumption <?=t14_cash($s['cons'])?> ↗</small></a></template>
 <script>(()=>{const m=document.querySelector('main.ui-main,main');if(m)m.prepend(document.getElementById('summary14').content.cloneNode(true))})()</script>
 <?php
},101);

function t14_on(){return (bool)array_sum(tx16_rates());}
function t14_data($a,$b,$units,$pg=0){
 global $wpdb;
 $sum=['vat'=>0,'cons'=>0,'round'=>0,'net'=>0];$n=0;$rows=[];$old=0;$by=[];
 foreach($units as $k=>$label){
 $wash=$k==='carwash';$table=c1904_table($wash?'washes':'cafe_orders');
 $extra=$wash?'0 as delivery_fee':'delivery_fee';
 $by[$k]=$sum0=array_fill_keys(array_keys($sum),0);
 $last=PHP_INT_MAX;
 do{
 $batch=$wpdb->get_results($wpdb->prepare("SELECT id,created_at,status,amount,items,$extra FROM $table WHERE created_at >=%s AND created_at <=%s AND id<%d AND status='OK' ORDER BY id DESC LIMIT 400",$a.' 00:00:00',$b.' 23:59:59',$last));
 if($wpdb->last_error)wp_die('Unable to load tax records. Please retry.');
 foreach($batch as $o){
 $last=(int)$o->id;$t=t14_read($o);
 if(!$t){$old++;continue;}
 $n++;foreach($sum as $key=>$val){$sum[$key]+=$t[$key];$by[$k][$key]+=$t[$key];}
 if($pg)$rows[]=[$o->created_at,$wash?'Wash #'.$o->id:c1904_cafe_receipt_no($o),$t,$label,$o->amount];
 }
 }while(count($batch)===400);
 }
 if($pg)rsort($rows);
 return $sum+['n'=>$n,'old'=>$old,'by'=>$by,'rows'=>array_slice($rows,max(0,$pg-1)*40,40)];
}
function t14_dashboard(){
 [$a,$b,$k]=fv_period();$pg=max(1,absint($_GET['pg']??1));$units=fh_units();$from=tx1904_day($_GET['from']??'');$to=tx1904_day($_GET['to']??'');
 if($from&&$to&&$from<=$to&&strtotime($to)-strtotime($from)<=366*86400){$a=$from;$b=$to;$k='range';}
 $s=t14_data($a,$b,$units,$pg);
 if(isset($units['cafe'])){
 $rates=tx16_rates();$can=is_super_admin()&&!isset($_GET['pv19']);
 ?>
 <style>
 #taxChoices{padding:clamp(16px,2vw,26px);border-radius:20px;background:#fff;border:1px solid #e3e6e1;margin:18px 0}
 #taxChoices h2{margin:0 0 4px;font-size:21px;letter-spacing:-.03em}
 #taxChoices p{font-size:14px;color:#52645f;margin:0 0 18px}
 #taxChoices .choices{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:12px}
 #taxChoices form{margin:0;padding:0;display:block}
 #taxChoices button{width:100%;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px;text-align:left;white-space:normal;min-height:82px;border:1px solid #dfe4e5;border-radius:15px;background:#f7f8fa;color:#142343;font-size:16px;line-height:1.35;opacity:1}
 #taxChoices small{display:block;color:#536275;margin-top:4px;font-weight:500;font-size:13px}
 #taxChoices button[aria-checked=true]{background:#eef8f1;border-color:#9dc9b0;color:#124937}
 #taxChoices button:focus-visible{outline:3px solid #daa235;outline-offset:3px}
 #taxChoices .state{display:flex;align-items:center;gap:8px;font-size:13px;flex-shrink:0}
 #taxChoices i{display:block;width:46px;height:26px;background:#7a8494;border-radius:20px;box-sizing:border-box;padding:3px}
 #taxChoices i:before{content:"";display:block;width:20px;height:20px;border-radius:50%;background:white;box-shadow:0 1px 3px #0002}
 #taxChoices [aria-checked=true] i{background:#11644a}
 #taxChoices [aria-checked=true] i:before{transform:translateX(20px)}
 </style>
 <section id="taxChoices"><h2>Café taxes</h2><p>Applies to new sales only. Bottled water stays exempt.<?=$can?' Each switch saves immediately.':''?></p><div class="choices">
 <?php foreach(['VAT','Consumption tax']as $i=>$name){$on=(bool)$rates[$i]; ?>
 <form method="post" action="<?=esc_url(fh_url('tax'))?>"><?php if($can){wp_nonce_field('tx16_'.implode('_',$rates),'tx16_nonce_'.$i,false);?><input type="hidden" name="tx16_index" value="<?=$i?>"><?php }?>
 <button type="submit" role="switch" aria-checked="<?=$on?'true':'false'?>" aria-label="<?=$name?>" <?=$can?'':'disabled'?>><span><?=$name?><small><?=$i?'5% of taxable sales':'7.5% of taxable sales'?></small></span><span class="state"><?=$on?'On':'Off'?><i aria-hidden="true"></i></span></button>
 </form><?php }?></div></section><?php
 }
 fv_range('tax');
 echo '<details><summary>Custom date range</summary><form class="row" method="get"><input type="hidden" name="finance" value="tax"><input type="hidden" name="tab" value="expenses"><label>From<input name="from" type="date" required value="'.$a.'" max="'.c1904_today().'"></label><label>Through<input name="to" type="date" required value="'.$b.'" max="'.c1904_today().'"></label><button>Apply</button></form></details>';
 if(($from||$to)&&$k!=='range')echo '<p>Choose a valid range within one year. Showing the preset instead.</p>';
 echo '<p>'.esc_html($a.($a===$b?'':' — '.$b)).' · Lagos · '.$s['n'].' sales with a tax breakdown</p><div class="fvNumbers">';
 foreach(['Total tax'=>$s['vat']+$s['cons'],'VAT · 7.5%'=>$s['vat'],'Consumption · 5%'=>$s['cons'],'Sales before tax'=>$s['net']] as $name=>$v)echo '<div class="fvMetric"><small>'.$name.'</small><b>'.t14_cash($v).'</b></div>';
 echo '</div><div class="fvGrid">';
 foreach($units as $key=>$label){$d=$s['by'][$key];echo '<section><h2>'.esc_html($label).'</h2>';fv_line('VAT',$d['vat']/100);fv_line('Consumption tax',$d['cons']/100);fv_line('Rounding',$d['round']/100);echo '</section>';}
 echo '</div><section><h2>Tax by transaction</h2><small>Paid sales only. Bottled water is excluded. Partial refunds reduce both taxes proportionally. '.$s['old'].' sales without a tax breakdown are excluded.</small>';
 foreach($s['rows']as [$when,$ref,$t,$label,$amount]){
 echo '<details class="line"><summary class="pair"><span>'.esc_html($ref).' · '.esc_html($label).'<br><small>'.esc_html($when).(!empty($t['adjusted'])?' · Adjusted':'').'</small></span><b>'.t14_cash($t['vat']+$t['cons']).' tax</b></summary>';
 fv_line('Taxable sales',$t['base']);fv_line('VAT',$t['vat']/100);fv_line('Consumption tax',$t['cons']/100);fv_line('Rounding',$t['round']/100);fv_line('Received',$amount);echo '</details>';
 }
 if(!$s['n'])echo '<p>No tax recorded for this period.</p>';
 foreach([-1=>'Previous',1=>'Next']as $i=>$name)if($pg+$i>0&&($pg+$i-1)*40<$s['n'])echo '<a class="chip" href="'.esc_url(fh_url('tax',['pg'=>$pg+$i]+($k==='range'?['from'=>$a,'to'=>$b]:($k==='date'?['date'=>$a]:['period'=>$k])))).'">'.$name.'</a>';
 echo '</section>';
 if(isset($units['carwash'])){
 $rates=get_option('t14_wash',[0,0]);echo '<section><h2>Car Wash taxes</h2><p>VAT '.($rates[0]?'on':'off').' · Consumption tax '.($rates[1]?'on':'off').'</p>';
 if(is_super_admin()&&!isset($_GET['pv19'])){
 echo '<form method="post" class="fields" action="'.esc_url(fh_url('tax')).'">';
 wp_nonce_field('t14_rates','t14_rates');
 echo '<label><input type="checkbox" name="vat" '.checked(!!$rates[0],true,false).'> VAT 7.5%</label><label><input type="checkbox" name="cons" '.checked(!!$rates[1],true,false).'> Consumption tax 5%</label><small>Only future washes change. Confirm applicability with your tax adviser before enabling.</small><button>Save Car Wash taxes</button></form>';
 }
 echo '</section>';
 }
}
add_action('init',function(){
 if(get_current_blog_id()===3&&isset($_POST['tx16_index'])){
 $i=$_POST['tx16_index'];$rates=tx16_rates();
 if(!is_super_admin()||isset($_GET['pv19'])||!in_array($i,['0','1'],true)||!wp_verify_nonce($_POST['tx16_nonce_'.$i]??'','tx16_'.implode('_',$rates)))wp_die('Refresh Tax before changing these settings.');
 $rates[$i]=$rates[$i]?0:($i==='0'?75:50);
 update_site_option('tx16_cafe',$rates);
 if(tx16_rates()!==$rates)wp_die('Unable to save Café taxes.');
 add_option('t14_cafe_'.wp_generate_uuid4(),[c1904_now(),get_current_user_id(),$rates],'',false);
 wp_safe_redirect(fh_url('tax').'#taxChoices');exit;
 }
 if(get_current_blog_id()!==3||!isset($_POST['t14_rates']))return;
 if(!is_super_admin()||isset($_GET['pv19'])||!wp_verify_nonce($_POST['t14_rates'],'t14_rates'))wp_die('Access denied.');
 $rates=[isset($_POST['vat'])?75:0,isset($_POST['cons'])?50:0];
 update_option('t14_wash',$rates,false);
 add_option('t14_rates_'.wp_generate_uuid4(),[c1904_now(),get_current_user_id(),$rates],'',false);
 wp_safe_redirect(fh_url('tax'));exit;
},7);
function t14_counter( array $in, $actor ) {
	global $wpdb;
	$t       = c1904_table( 'cafe_orders' );
	$methods = function_exists( 'c1904_cafe_methods' ) ? c1904_cafe_methods() : c1904_payment_methods();
	$cart    = json_decode( (string) ( $in['cart'] ?? '' ), true );
	if ( ! is_array( $cart ) || ! $cart ) {
		return new WP_Error( 'c1904_cafe', 'Tap some items to start the order first.' );
	}
	$key = substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $in['order_key'] ?? '' ) ), 0, 40 );
	if ( '' === $key ) {
		$key = wp_generate_password( 24, false );
	}
	$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s", $key ) ); // phpcs:ignore
	if ( $dup ) {
		return (int) $dup;
	}
	$method = strtoupper( sanitize_key( $in['payment_method'] ?? '' ) );
	if ( ! isset( $methods[ $method ] ) ) {
		return new WP_Error( 'c1904_cafe', 'Choose how the customer paid.' );
	}

	$lines = array();
	$total = 0;
	$count = 0;
	foreach ( $cart as $id => $qty ) {
		$qty = max( 0, min( 99, (int) $qty ) );
		if ( ! $qty ) {
			continue;
		}
		$it = c1904_cafe_item( (int) $id );
		if ( ! $it || ! (int) $it->active ) {
			return new WP_Error( 'c1904_cafe', 'An item on this order is no longer on the menu. Start the order again.' );
		}
		if ( (int) $it->sold_out ) {
			return new WP_Error( 'c1904_cafe', $it->name . ' is sold out. Remove it to continue.' );
		}
		$line    = (int) $it->price * $qty;
		$lines[] = array( 'id' => (int) $it->id, 'name' => $it->name, 'price' => (int) $it->price, 'qty' => $qty, 'line' => $line );
		$total  += $line;
		$count  += $qty;
	}
	if ( ! $lines ) {
		return new WP_Error( 'c1904_cafe', 'Tap some items to start the order first.' );
	}

	$total=t14_calc($lines);
 $fee=function_exists('c1904_takeout_fee_for')?c1904_takeout_fee_for($in['takeout']??[],$cart):0;
 if($fee){$lines[]=c1904_takeout_line($fee);$total+=$fee;}
 if((string)$total!==($in['t14_due']??''))return new WP_Error('tax14','Prices or tax changed. Reopen the counter and confirm the total.');
 $customer_id = (int) ( $in['customer_id'] ?? 0 );
	$cust        = $customer_id ? get_userdata( $customer_id ) : null;
	if ( 'WALLET' === $method && ! $cust ) {
		return new WP_Error( 'c1904_cafe', 'Wallet payment needs a registered customer. Search for them first.' );
	}
	$cashier = get_userdata( (int) $actor );
	$order   = array(
		'order_key'      => $key,
		'items'          => wp_json_encode( $lines ),
		'item_count'     => $count,
		'amount'         => $total,
		'payment_method' => $method,
		'customer_id'    => $cust ? (int) $cust->ID : 0,
		'customer_name'  => $cust ? $cust->display_name : sanitize_text_field( $in['customer_name'] ?? '' ),
		'wallet_tx_id'   => 0,
		'note'           => sanitize_text_field( $in['note'] ?? '' ),
		'cashier_id'     => (int) $actor,
		'cashier_name'   => $cashier ? $cashier->display_name : '',
		'status'         => 'OK',
		'created_at'     => c1904_now(),
	);

	if ( 'WEBSITE' === $method ) {
		$web = c1904_cafe_web_ref( $in['web_ref'] ?? '' );
		if ( is_wp_error( $web ) ) {
			return $web;
		}
		$order['pay_ref'] = $web;
	}

	if ( 'WALLET' === $method ) {
		$tx = c1904_wallet_apply( $cust->ID, -$total, 'CHARGE', 'CAFE-' . strtoupper( wp_generate_password( 10, false ) ), '1904 Cafe · ' . $count . ( 1 === $count ? ' item' : ' items' ), $actor );
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$order['wallet_tx_id'] = $tx;
	}

	if ( ! $wpdb->insert( $t, $order ) ) {
		// Same key saved a moment ago (double tap): hand back that order and undo this charge.
		$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s", $key ) ); // phpcs:ignore
		if ( 'WALLET' === $method ) {
			c1904_wallet_apply( $cust->ID, $total, 'REFUND', 'CAFEFAIL-' . $order['wallet_tx_id'], 'Refund: cafe order not saved', $actor );
		}
		return $dup ? (int) $dup : new WP_Error( 'c1904_db', 'Could not save the order. Nothing was charged. Please try again.' );
	}
	return (int) $wpdb->insert_id;
}
function t14_place( $uid, array $post ) {
	global $wpdb;
	$t = c1904_table( 'cafe_orders' );
	if ( ! c1904_co_on() ) {
		return new WP_Error( 'c1904_co', 'The cafe is not taking online orders right now. You can still order at the counter.' );
	}
	$key = substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $post['order_key'] ?? '' ) ), 0, 40 );
	if ( '' === $key ) {
		$key = wp_generate_password( 24, false );
	}
	$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s AND customer_id = %d", $key, $uid ) ); // phpcs:ignore
	if ( $dup ) {
		return (int) $dup; // A double tap or refresh: the same order.
	}
	$cart = c1904_co_cart( $post['cart'] ?? '' );
	if ( is_wp_error( $cart ) ) {
		return $cart;
	}
	$method = strtoupper( sanitize_key( $post['pay'] ?? '' ) );
	if ( ! in_array( $method, array( 'WALLET', 'CARD' ), true ) ) {
		return new WP_Error( 'c1904_co', 'Choose how you want to pay: wallet or card.' );
	}
	if ( 'CARD' === $method && ! c1904_card_enabled() ) {
		return new WP_Error( 'c1904_co', 'Card payment is not available yet. Please pay from your wallet.' );
	}
	$u     = get_userdata( $uid );
	$name  = trim( sanitize_text_field( $post['name'] ?? '' ) );
	$phone = preg_replace( '/[^0-9+ ]/', '', (string) ( $post['phone'] ?? '' ) );
	if ( '' === $name ) {
		$name = $u->display_name;
	}
	if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 7 ) {
		return new WP_Error( 'c1904_co', 'Add a phone number so the cafe can reach you about your order.' );
	}
	update_user_meta( $uid, 'c1904_phone', $phone );
	$who    = 'DISPATCH' === strtoupper( sanitize_key( $post['collector'] ?? '' ) ) ? 'DISPATCH' : 'SELF';
	$rname  = trim( sanitize_text_field( mb_substr( (string) ( $post['rider_name'] ?? '' ), 0, 80 ) ) );
	$rphone = preg_replace( '/[^0-9+ ]/', '', (string) ( $post['rider_phone'] ?? '' ) );
	if ( 'DISPATCH' === $who && '' === $rname && strlen( preg_replace( '/\D/', '', $rphone ) ) < 7 ) {
		return new WP_Error( 'c1904_co', 'Add the dispatch rider\'s name or phone number so the counter hands your order to the right person.' );
	}
	if ( 'SELF' === $who ) {
		$rname  = '';
		$rphone = '';
	}
	// Pickup, or delivery to one of the areas the cafe serves. The fee comes from the area list, never from the browser.
	$fulfil = 'PICKUP';
	$zone   = array( 'name' => '', 'fee' => 0, 'mins' => 0 );
	$gk     = array();
	$addr   = '';
	if ( 'DELIVERY' === strtoupper( sanitize_key( $post['fulfil'] ?? '' ) ) ) {
		if ( ! c1904_co_delivery_on() ) {
			return new WP_Error( 'c1904_co', 'Delivery is not available right now. You can pick your order up at the cafe.' );
		}
		$zs = c1904_co_zones();
		if ( function_exists( 'c1904_gk_on' ) && c1904_gk_on() ) { // Gokada: priced by the pinned address, not an area (cafe-delivery.php).
			$zs           = array( 'gk' => array( 'id' => 'gk', 'name' => 'Gokada rider', 'fee' => 0, 'mins' => 35 ) );
			$post['zone'] = 'gk';
		}
		$zid = sanitize_key( $post['zone'] ?? '' );
		if ( ! isset( $zs[ $zid ] ) ) {
			return new WP_Error( 'c1904_co', 'Choose your delivery area so we can work out the delivery fee.' );
		}
		$addr = trim( sanitize_text_field( mb_substr( (string) ( $post['address'] ?? '' ), 0, 240 ) ) );
		if ( mb_strlen( $addr ) < 8 ) {
			return new WP_Error( 'c1904_co', 'Add your full delivery address, with a landmark if you can.' );
		}
		$fulfil = 'DELIVERY';
		$zone   = $zs[ $zid ];
		if ( function_exists( 'c1904_gk_on' ) && c1904_gk_on() ) { // Gokada: the fee is Gokada's live price for the pinned spot (see cafe-gokada.php).
			$gk = c1904_gk_place( $post, $addr, $phone );
			if ( is_wp_error( $gk ) ) {
				return $gk;
			}
			$zone['fee'] = $gk['fee'];
		}
		$who    = 'SELF';
		$rname  = '';
		$rphone = '';
	}

	$cart['total']=t14_calc($cart['lines']);
 if((string)$cart['total']!==($post['t14_due']??''))return new WP_Error('tax14','Reopen checkout and review the tax-inclusive total.');
 $mins  = min( 30, c1904_co_round( $cart['prep'] + c1904_co_wait() ) ); // Never promise more than 30 minutes.
	$order = array(
		'order_key'      => $key,
		'items'          => wp_json_encode( $cart['lines'] ),
		'item_count'     => $cart['count'],
		'amount'         => $cart['total'] + (int) $zone['fee'],
		'payment_method' => $method,
		'customer_id'    => $uid,
		'customer_name'  => $name,
		'wallet_tx_id'   => 0,
		'note'           => sanitize_text_field( $post['note'] ?? '' ),
		'cashier_id'     => 0,
		'cashier_name'   => 'Online',
		'status'         => 'CARD' === $method ? 'PENDING' : 'OK',
		'created_at'     => c1904_now(),
		'source'         => 'ONLINE',
		'stage'          => 'CARD' === $method ? '' : 'NEW',
		'eta_at'         => c1904_co_after( $mins ),
		'phone'          => $phone,
		'collector'      => $who,
		'collector_name' => $rname,
		'collector_phone' => $rphone,
		'fulfil'         => $fulfil,
		'delivery_zone'  => $zone['name'],
		'delivery_fee'   => (int) $zone['fee'],
		'delivery_mins'  => (int) $zone['mins'],
		'delivery_address' => $addr,
		'handover_code'  => ( 'DELIVERY' === $fulfil || 'DISPATCH' === $who ) ? sprintf( '%04d', wp_rand( 0, 9999 ) ) : '',
	);

	if ( ! empty( $gk['cols'] ) ) {
		$order = array_merge( $order, $gk['cols'] );
	}
	if ( 'WALLET' === $method ) {
		if ( c1904_wallet_balance( $uid ) < $order['amount'] ) {
			return new WP_Error( 'c1904_co', 'Your wallet balance is too low for this order. Top up, or pay by card.' );
		}
		$tx = c1904_wallet_apply( $uid, -$order['amount'], 'CHARGE', 'CAFE-' . strtoupper( wp_generate_password( 10, false ) ), '1904 Cafe online order · ' . $cart['count'] . ( 1 === $cart['count'] ? ' item' : ' items' ) );
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$order['wallet_tx_id'] = $tx;
	}
	if ( ! $wpdb->insert( $t, $order ) ) {
		$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s AND customer_id = %d", $key, $uid ) ); // phpcs:ignore
		if ( 'WALLET' === $method ) {
			c1904_wallet_apply( $uid, $order['amount'], 'REFUND', 'CAFEFAIL-' . $order['wallet_tx_id'], 'Refund: cafe order not saved' );
		}
		return $dup ? (int) $dup : new WP_Error( 'c1904_db', 'Could not save your order. Nothing was charged. Please try again.' );
	}
	$id = (int) $wpdb->insert_id;
	if ( 'DELIVERY' === $fulfil && ( ! empty( $post['save_addr'] ) || ! c1904_addr_list( $uid ) ) ) {
		c1904_addr_add( $uid, array( 'label' => 'Delivery address', 'area' => 'Gokada rider' === $zone['name'] ? '' : $zone['name'], 'address' => $addr, 'lat' => $post['gk_lat'] ?? '', 'lng' => $post['gk_lng'] ?? '' ) );
	}
	if ( 'WALLET' === $method ) {
		c1904_co_announce( c1904_cafe_get_order( $id ) );
	}
	return $id;
}
add_action('init',function(){
 if(!t14_on()||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!function_exists('c1904_co_place'))return;
 if(!in_array(get_current_blog_id(),[1,2,3],true))return;
 $ac=$_POST['c1904_customer_action']??'';
 if(in_array($ac,['cafe_order_guest','cafe_order'],true)){
 unset($_POST['c1904_customer_action']);
 if(!wp_verify_nonce($_POST['_c1904']??'','c1904_'.$ac))wp_die('Reload checkout to continue.');
 if($ac==='cafe_order_guest'){
 		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'cafe_order_guest' !== $ac || is_user_logged_in() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_cafe_order_guest' ) ) {
			return;
		}
		$post = wp_unslash( $_POST );
		if ( ! c1904_co_on() ) {
			c1904_flash( 'The cafe is not taking online orders right now.', 'error' );
			return;
		}
		if ( c1904_too_many( 'guestorder', 8 ) ) {
			c1904_flash( 'Too many tries from this connection. Please wait a little and try again.', 'error' );
			return;
		}
		$cart = c1904_co_cart( $post['cart'] ?? '' );
		if ( is_wp_error( $cart ) ) {
			c1904_flash( $cart->get_error_message(), 'error' );
			return;
		}
		if ( ! c1904_card_enabled() ) { // Checked first so no account is made for an order that cannot be paid yet.
			c1904_flash( 'Card payment opens very soon. You can still look around, and we will be ready when it does.', 'error' );
			return;
		}
		$uid = c1904_register_customer( array( 'name' => $post['name'] ?? '', 'email' => $post['email'] ?? '', 'phone' => $post['phone'] ?? '', 'password' => $post['password'] ?? '', 'service' => 'cafe' ) );
		if ( is_wp_error( $uid ) ) {
			c1904_flash( $uid->get_error_message(), 'error' );
			return;
		}
		wp_set_current_user( $uid );
		wp_set_auth_cookie( $uid, true );
		c1904_set_side_cookie( 'cafe' );
		$post['pay'] = 'CARD';
		$id          = t14_place( $uid, $post );
		if ( is_wp_error( $id ) ) {
			c1904_redirect_with( c1904_app_link( 'checkout' ), 'Your account is ready. ' . $id->get_error_message(), true );
		}
		c1904_co_after_place( $id );
 return;
 }
 if(!is_user_logged_in())return;
 $id=t14_place(get_current_user_id(),wp_unslash($_POST));
 if(is_wp_error($id)){c1904_flash($id->get_error_message(),'error');return;}
 c1904_co_after_place($id);exit;
 }
},9);
add_action('init',function(){
 if(!t14_on()||get_current_blog_id()!==3||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!c1904_is_staff_site()||!c1904_is_staff()||isset($_GET['pv19']))return;
 $ac=$_POST['c1904_staff_action']??'';
 if($ac==='cafe_sale'&&c1904_in_unit('cafe')&&wp_verify_nonce($_POST['_c1904']??'','c1904s_cafe_sale')){
 $post=wp_unslash($_POST);$me=get_current_user_id();
 		$r = t14_counter( $post, $me );
		if ( is_wp_error( $r ) ) {
			c1904_redirect_with( c1904_staff_link( 'cafe' ), $r->get_error_message(), true );
		}
		if ( ! empty( $post['screen_code'] ) ) {
			c1904_cafe_screen_thanks( $post['screen_code'], c1904_cafe_get_order( $r ) ); // Customer screen says thank you.
		}
		wp_safe_redirect( c1904_staff_link( 'cafe_receipt', array( 'id' => $r, 'new' => 1 ) ) );
		exit;
 }
},9);
add_filter('script_loader_tag',function($tag,$handle,$src){
 if(!t14_on()||!defined('C1904_DIR'))return $tag;
 if($handle==='c1904-cafe'&&get_current_blog_id()===3&&(c1904_shell()['render']??'')==='c1904_staff_screen_cafe'){
 if(!str_contains($tag,'function sum()'))return $tag;
 $sum=<<<'SUM14'
var tx=Object.keys(cart).reduce((a,id)=>a+([12,64].includes(+id)||/^bottled\s+water\b/i.test(meta[id].name)?0:cart[id]*meta[id].price),0);
var extra=tx16(tx).add;
return {n:n,t:t+extra,base:tx,sub:t,add:extra};
SUM14;
 $tag=str_replace('return { n: n, t: t };',$sum,$tag);
 $tag=str_replace('const total=Object.keys(t.cart).reduce((s,id)=>s+t.cart[id]*(meta[id]?.price||0),0);','const total=Object.keys(t.cart).reduce((s,id)=>s+t.cart[id]*(meta[id]?.price||0),0)+tx16(Object.keys(t.cart).reduce((s,id)=>s+([12,64].includes(+id)||/^bottled\s+water\b/i.test(meta[id]?.name)?0:t.cart[id]*(meta[id]?.price||0)),0)).add;',$tag);
 $extra=<<<'SHOW14'
var due=form.elements.t14_due;if(!due){due=document.createElement('input');due.type='hidden';due.name='t14_due';form.append(due)}due.value=s.t;
var txbox=form.querySelector('#tax14');if(!txbox){txbox=document.createElement('div');txbox.id='tax14';txbox.style.cssText='font-size:13px;line-height:1.5;margin:6px 0';total2.parentNode.before(txbox)}
txbox.textContent='Subtotal '+naira(s.sub)+' · '+tx16(s.base).text;
SHOW14;
 $tag=str_replace('function sum() {',tx16_js().' function sum() {',$tag);
 return str_replace('total2.textContent = naira(s.t);','total2.textContent = naira(s.t);'.$extra,$tag);
 }
 if(str_contains($src,'/cafe-online.js')){
 $js=file_get_contents(C1904_DIR.'assets/cafe-online.js');
 $js=str_replace('return { n: n, t: t, made: made,','var base=Object.keys(c).reduce((s,id)=>s+([12,64].includes(+id)||/^bottled\s+water\b/i.test(D.items[id].n)?0:c[id]*D.items[id].p),0);return {n:n,base:base,t:t+tx16(base).add,made:made,',$js);
 $js=str_replace('var grand = t.t + fee;', 'var grand=t.t+fee;var due=form.elements.t14_due;if(!due){due=document.createElement("input");due.type="hidden";due.name="t14_due";form.append(due)}due.value=t.t;list.append(el("small","",tx16(t.base).text));',$js);
 $js=str_replace("function totals(c) {",tx16_js()." function totals(c) {",$js);
 if(!stripos($js,'</script'))return '<script>'.$js.'</script>';
 }
 return $tag;
},9999,3);
add_filter('rest_request_before_callbacks',function($res,$handler,$r){
 if(t14_on()&&$r->get_route()==='/c1904/v1/cafe-screen/push'&&defined('C1904_CAFE_SCREEN_PREFIX')){
 add_filter('pre_update_site_option_'.C1904_CAFE_SCREEN_PREFIX.c1904_cafe_clean_code((string)$r['code']),function($v){
 if(($v['state']??'')==='order'&&!empty($v['order']['lines'])){
 $o=&$v['order'];$ls=$o['lines'];$o['total']=t14_calc($ls);$t=$ls[0]['tax14'];
 if($t['base'])$o['lines'][]=['name'=>implode(' + ',array_filter([$t['rates'][0]?'VAT 7.5%':'',$t['rates'][1]?'Consumption 5%':''])),'qty'=>1,'price'=>$o['total']-$t['subtotal'],'line'=>$o['total']-$t['subtotal'],'photo'=>''];
 }return $v;
 },20);}
 return $res;
},20,3);
add_action('template_redirect',function(){
 if(get_current_blog_id()!==3||($_GET['tab']??'')!=='cafe_receipt'||!c1904_is_staff())return;
 $o=c1904_cafe_get_order(absint($_GET['id']??0));if(!$o||!($t=t14_read($o)))return;
 ob_start(function($h)use($t){
 $tag='<div class="cafe-receipt__total">';
 $h=str_replace($tag,t14_text($t).$tag,$h);
 return str_replace('TOTAL%20',rawurlencode(t14_plain($t)).'TOTAL%20',$h);
 });
},-175);
function t14_plain($t){return 'Subtotal '.t14_cash($t['net'])."\n".($t['rates'][0]?'VAT 7.5% '.t14_cash($t['vat'])."\n":'').($t['rates'][1]?'Consumption 5% '.t14_cash($t['cons'])."\n":'').($t['round']?'Rounding '.t14_cash($t['round'])."\n":'');}
add_filter('wp_mail',function($m){
 if(($_POST['c1904_staff_action']??'')==='cafe_email_receipt'&&get_current_blog_id()===3){
 $o=c1904_cafe_get_order(absint($_POST['order_id']??0));if($o&&($t=t14_read($o)))$m['message']=preg_replace_callback('~>Total<~',fn()=>'>'.nl2br(esc_html(t14_plain($t))).'Total<',$m['message'],1);
 }return $m;
});
function t14_wash( array $in, $actor, $at = '' ) {
	global $wpdb;
	$methods = c1904_payment_methods();
	$times   = c1904_times_of_day();

	$d = array(
		'client_name'    => sanitize_text_field( $in['client_name'] ?? '' ),
		'client_phone'   => sanitize_text_field( $in['client_phone'] ?? '' ),
		'customer_id'    => (int) ( $in['customer_id'] ?? 0 ),
		'make'           => sanitize_text_field( $in['make'] ?? '' ),
		'model'          => sanitize_text_field( $in['model'] ?? '' ),
		'year'           => preg_replace( '/\D/', '', (string) ( $in['year'] ?? '' ) ),
		'color'          => sanitize_text_field( $in['color'] ?? '' ),
		'plate'          => c1904_normalize_plate( $in['plate'] ?? '' ),
		'time_of_day'    => sanitize_key( strtolower( $in['time_of_day'] ?? '' ) ),
		'payment_method' => strtoupper( sanitize_key( $in['payment_method'] ?? '' ) ),
		'booking_id'     => (int) ( $in['booking_id'] ?? 0 ),
	);
	$d['time_of_day'] = strtoupper( $d['time_of_day'] );
	$d['year']        = substr( $d['year'], 0, 4 );

	if ( '' === $d['client_name'] ) {
		return new WP_Error( 'c1904_field', 'Client name is required.' );
	}
	if ( '' === $d['make'] ) {
		return new WP_Error( 'c1904_field', 'Car make is required.' );
	}
	if ( '' === $d['color'] ) {
		return new WP_Error( 'c1904_field', 'Car colour is required.' );
	}
	if ( '' === $d['plate'] ) {
		return new WP_Error( 'c1904_field', 'Number plate is required.' );
	}
	if ( ! isset( $times[ $d['time_of_day'] ] ) ) {
		return new WP_Error( 'c1904_field', 'Choose morning, afternoon or evening.' );
	}
	if ( ! isset( $methods[ $d['payment_method'] ] ) && ( 'MEMBER' !== $d['payment_method'] || empty( $in['member_wash'] ) ) ) {
		return new WP_Error( 'c1904_field', 'Choose how the customer paid.' );
	}
	if ( $d['customer_id'] && ! get_userdata( $d['customer_id'] ) ) {
		$d['customer_id'] = 0;
	}
	$dup = c1904_duplicate_wash_error( $d['plate'], substr( $at, 0, 10 ) );
	if ( $dup ) {
		return $dup;
	}
	if ( 'WALLET' === $d['payment_method'] && ! $d['customer_id'] ) {
		return new WP_Error( 'c1904_field', 'Wallet payment needs a registered customer. Search for the customer first.' );
	}
	$d['vehicle_type'] = c1904_clean_vehicle( $in['vehicle_type'] ?? '' );
	if ( ! $d['vehicle_type'] ) {
		$d['vehicle_type'] = c1904_guess_vehicle( $d['make'], $d['model'] );
	}
	$r = c1904_pick_items( $in, $d['vehicle_type'], (array) ( $in['amounts'] ?? array() ), true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	list( $items, $total ) = $r;
	$free = function_exists( 'c1904_mb_free_wash' ) ? c1904_mb_free_wash( $in, $items, $d['vehicle_type'], $d['customer_id'], $at ) : null; // A member's free wash.
	if ( is_wp_error( $free ) ) {
		return $free;
	}
	if ( $free ) {
		list( $items, $total ) = $free;
		$d['payment_method']   = $total ? $d['payment_method'] : 'MEMBER';
	}
	$total = t14_calc( $items, true );
	if ( 'MEMBER' === $d['payment_method'] && ( ! $free || $total ) ) {
		return new WP_Error( 'c1904_field', 'Choose how the customer paid for the other services.' );
	}

 if((string)$total!==($in['t14_due']??''))return new WP_Error('tax14','Please reload the wash form to confirm tax and total.');
	$d['wash_type_id'] = $items[0]['id'];
	$d['items']        = wp_json_encode( $items );
	$d['wash_name']    = c1904_items_label( $items );
	$d['amount']       = $total;
	$d['recorded_by'] = (int) $actor;
	$d['created_at']  = $at ? $at : c1904_now();
	$d['remark']      = sanitize_textarea_field( $in['remark'] ?? '' ); // Clerk's note on the wash (0.11.0).

	// Washer: who physically washed the car. Required once washers are on the list (0.10.0).
	$d['washer_id']   = (int) ( $in['washer_id'] ?? 0 );
	$d['washer_name'] = '';
	if ( c1904_has_washers() ) {
		$washer = $d['washer_id'] ? c1904_get_washer( $d['washer_id'] ) : null;
		if ( ! $washer || ! (int) $washer->active ) {
			return new WP_Error( 'c1904_field', 'Choose who washed the car.' );
		}
		$d['washer_name'] = $washer->name;
	} elseif ( $d['washer_id'] ) {
		$washer           = c1904_get_washer( $d['washer_id'] );
		$d['washer_name'] = $washer ? $washer->name : '';
	}

	if ( 'WALLET' === $d['payment_method'] ) {
		$tx = c1904_wallet_apply(
			$d['customer_id'],
			-$d['amount'],
			'CHARGE',
			'WASH-' . strtoupper( wp_generate_password( 10, false ) ),
			$d['wash_name'] . ' · ' . trim( $d['make'] . ' ' . $d['model'] ) . ' · ' . $d['plate'],
			$actor
		);
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$d['wallet_tx_id'] = $tx;
	}

	if ( ! $wpdb->insert( c1904_table( 'washes' ), $d ) ) {
		return new WP_Error( 'c1904_db', 'Could not save the wash.' );
	}
	$id = (int) $wpdb->insert_id;
	if ( $free ) {
		c1904_mb_keep_wash( $id, $d['customer_id'], $free[2] );
	}

	if ( $d['booking_id'] ) {
		$wpdb->update( c1904_table( 'bookings' ), array( 'status' => 'COMPLETED' ), array( 'id' => $d['booking_id'] ) );
	}

	// A registered customer's new car goes into their garage, so next time it is one tap.
	if ( $d['customer_id'] && ! empty( $in['save_car'] ) ) {
		$known = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . c1904_table( 'cars' ) . " WHERE user_id = %d AND REPLACE(plate,' ','') = %s", $d['customer_id'], str_replace( ' ', '', $d['plate'] ) ) );
		if ( ! $known ) {
			c1904_save_car( $d['customer_id'], $d );
		}
	}

	c1904_notify_wash( $id );
	return $id;
}
add_action('init',function(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||!c1904_is_staff()||!c1904_in_unit('carwash')||isset($_GET['pv19']))return;
 $a=$_POST['c1904_staff_action']??'';
 if($a==='edit_wash'&&($w=c1904_get_wash(absint($_POST['wash_id']??0)))&&t14_read($w))wp_die('This wash has a tax record. Void and re-enter it to correct the amount.');
 if($a!=='log_wash'||!array_sum(get_option('t14_wash',[0,0]))||!wp_verify_nonce($_POST['_c1904']??'','c1904s_log_wash')||c1904_finance_only()||c1904_hr_only())return;
 $r=t14_wash(wp_unslash($_POST),get_current_user_id());unset($_POST['c1904_staff_action']);
 if(is_wp_error($r)){c1904_flash($r->get_error_message(),'error');return;}
 c1904_redirect_with(c1904_staff_link('today'),'Saved wash #'.$r.' including tax.');
},8);
add_action('wp_head',function(){
 if(get_current_blog_id()!==3||!c1904_is_staff_site()||isset($_GET['edit'])||!array_sum($rates=get_option('t14_wash',[0,0])))return;
 ?><script>document.addEventListener('c1904:total',e=>{
 const f=e.target.closest('form[data-log]');if(!f||f.elements.m14?.checked)return;
 const [v,c]=<?=wp_json_encode($rates)?>,s=e.detail.sum,add=Math.round(s*(v+c)/1000);
 let box=f.querySelector('#w14');if(!box){box=document.createElement('p');box.id='w14';box.innerHTML='<input type="hidden" name="t14_due"><b></b>';f.querySelector('[type=submit]').before(box)}
 box.querySelector('b').textContent='Tax ₦'+add+' · Total ₦'+(s+add);
 f.elements.t14_due.value=s+add;e.detail.sum=s+add;
 const sum=f.querySelector('[data-sum]');if(sum)sum.textContent='₦'+(s+add).toLocaleString();
},true)</script><?php
});
