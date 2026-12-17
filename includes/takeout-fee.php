<?php
/**
 * Takeout pack fee for the cafe counter.
 *
 * Rule (Promise, 2026-12-14): one flat fee per takeout order, not per item. If any line on the counter order is marked
 * takeout (even one portion), the order carries one "Takeout pack fee" line of the set amount. Eat-in orders pay nothing.
 * The fee is stored as an ordinary order line with id 0, so receipts, finance totals, exports and refunds see it with no
 * special case. Code that loops over order lines and looks items up by id must ignore id 0.
 *
 * Applied in every place that builds a counter order: c1904_cafe_create_order (cafe.php), t14_counter (modules/z-tax.php),
 * oc19_save (modules/offline.php) and oc1904_save (modules/edit-order.php). The browser total comes from assets/cafe.js
 * (window.c1904TakeoutFee). Online website orders have no takeout choice and carry no fee.
 *
 * Options: c1904_takeout_fee (site option, naira, default 700, 0 switches the fee off), c1904_takeout_since (datetime the
 * fee started; orders made before it never gain a fee when edited).
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

/** The fee in naira (0 = off). */
function c1904_takeout_fee() {
	return max( 0, min( 100000, (int) get_site_option( 'c1904_takeout_fee', 700 ) ) );
}

/** When the fee started counting. Set on first use so older orders are never changed by an edit. */
function c1904_takeout_since() {
	$s = (string) get_site_option( 'c1904_takeout_since', '' );
	if ( '' === $s ) {
		$s = c1904_now();
		update_site_option( 'c1904_takeout_since', $s );
	}
	return $s;
}

/** True when this saved order may carry the fee (it was made on or after the fee started). */
function c1904_takeout_applies( $o ) {
	return $o && (string) $o->created_at >= c1904_takeout_since();
}

/**
 * Is any cart line marked takeout? $take is { itemId: portions to go }, $cart is { itemId: qty }.
 */
function c1904_takeout_any( $take, $cart ) {
	if ( ! is_array( $take ) || ! is_array( $cart ) ) {
		return false;
	}
	foreach ( $cart as $id => $qty ) {
		$n = $take[ $id ] ?? 0;
		if ( (int) $qty > 0 && is_scalar( $n ) && (int) $n > 0 ) {
			return true;
		}
	}
	return false;
}

/** Fee for a new counter order: the setting when any line is takeout, otherwise 0. */
function c1904_takeout_fee_for( $take, $cart ) {
	c1904_takeout_since();
	return c1904_takeout_any( $take, $cart ) ? c1904_takeout_fee() : 0;
}

/** The order line that carries the fee. */
function c1904_takeout_line( $fee ) {
	return array( 'id' => 0, 'name' => 'Takeout pack fee', 'price' => (int) $fee, 'qty' => 1, 'line' => (int) $fee );
}

/** Is this order line the fee? */
function c1904_takeout_is_fee( $l ) {
	return is_array( $l ) && 0 === (int) ( $l['id'] ?? -1 ) && 'Takeout pack fee' === ( $l['name'] ?? '' );
}

/** Browser side: cafe.js adds this to the order total. Reads the dining selects the counter shows on each line. */
function c1904_takeout_script() {
	if ( ! function_exists( 'c1904_shell' ) || ( c1904_shell()['render'] ?? '' ) !== 'c1904_staff_screen_cafe' ) {
		return;
	}
	$fee = c1904_takeout_fee();
	?>
<script>
(function(){
 /* Do not send the customer screen the same order twice. A takeout choice changes the total here but not the items,
    so the screen already has it; skipping the repeat saves a slow server call. Repeats inside 20 s only. */
 var of=window.fetch,lastBody='',lastJson='';
 if(of&&window.Response){
  var lastAt=0;
  window.fetch=function(u,o){
   var url=typeof u==='string'?u:(u&&u.url)||'';
   if(url.indexOf('cafe-screen/push')===-1||!o||typeof o.body!=='string')return of.apply(this,arguments);
   if(o.body===lastBody&&lastJson&&Date.now()-lastAt<20000)return Promise.resolve(new Response(lastJson,{status:200,headers:{'Content-Type':'application/json'}}));
   var body=o.body;
   return of.apply(this,arguments).then(function(r){
    if(r.ok){r.clone().text().then(function(t){lastBody=body;lastJson=t;lastAt=Date.now();});}else{lastBody='';}
    return r;
   });
  };
 }
 var FEE=<?php echo (int) $fee; ?>;
 /* Returns the takeout state of the order, or null while the dining selects are being rebuilt (cart lines are redrawn
    first, the selects are added a moment later). Reacting to that half-built state caused a redraw loop that froze
    the counter when a line was switched to Takeout. */
 function calc(form){
  var rows=form.querySelectorAll('.cafe-line[data-id]'),sels=form.querySelectorAll('select[data-dine]');
  if(rows.length!==sels.length)return null;
  var on=false;sels.forEach(function(s){if(Number(s.value)>0)on=true;});return on?FEE:0;
 }
 window.c1904TakeoutFee=function(form){
  if(!FEE||!form)return 0;
  var fee=calc(form);if(fee===null)fee=form.__tf||0;
  form.__tf=fee;
  var q=form.querySelector('[data-cafe-total2]'),note=form.querySelector('[data-takeout-note]');
  if(q&&!note){note=document.createElement('small');note.setAttribute('data-takeout-note','1');note.style.cssText='display:block;opacity:.75;margin-top:2px';q.parentNode.after(note);}
  if(note)note.textContent=fee?('Includes \u20a6'+fee.toLocaleString('en-NG')+' takeout pack fee (once per order)'):'';
  return fee;
 };
 var timer=0,burst=0,burstAt=0;
 function poke(form){
  if(!form||timer)return;
  timer=setTimeout(function(){
   timer=0;
   var now=Date.now();if(now-burstAt>1000){burstAt=now;burst=0;}
   var c=calc(form);
   if(c===null||c===(form.__tf||0))return;
   if(++burst>4)return; /* hard stop: never redraw more than 4 times a second from here */
   form.dispatchEvent(new Event('c1904-takeout'));
  },30);
 }
 document.addEventListener('change',function(e){var t=e.target;if(t&&t.matches&&t.matches('select[data-dine]'))poke(t.closest('form'));});
 document.addEventListener('DOMContentLoaded',function(){
  var form=document.querySelector('form[data-cafe]'),lines=form&&form.querySelector('[data-cafe-lines]');
  if(form&&lines&&FEE)new MutationObserver(function(){poke(form);}).observe(lines,{childList:true,subtree:true});
 });
})();
</script>
	<?php
}
add_action( 'wp_footer', 'c1904_takeout_script', 5 );

/** Small settings form shown on the Settings page (super admin and managers). */
function c1904_takeout_form() {
	if ( ! current_user_can( 'c1904_manage' ) && ! current_user_can( 'manage_network_options' ) ) {
		return;
	}
	echo '<section class="sh-group"><h3>Cafe counter</h3><form method="post" class="ui-card" style="padding:16px;display:grid;gap:10px;max-width:420px">';
	wp_nonce_field( 'c1904_tf_save', '_c1904_tf' );
	echo '<label class="ui-field"><span>Takeout pack fee (naira)<small> Charged once per takeout order, not per item. 0 turns it off.</small></span><input type="number" min="0" max="100000" name="c1904_takeout_fee" value="' . (int) c1904_takeout_fee() . '"></label>';
	echo '<button class="ui-btn" type="submit" name="c1904_tf_do" value="1">Save fee</button></form></section>';
}

/** Saves the fee. */
function c1904_takeout_save() {
	if ( empty( $_POST['c1904_tf_do'] ) || ! is_user_logged_in() ) {
		return;
	}
	if ( ! ( current_user_can( 'c1904_manage' ) || current_user_can( 'manage_network_options' ) ) || ! wp_verify_nonce( $_POST['_c1904_tf'] ?? '', 'c1904_tf_save' ) ) {
		return;
	}
	c1904_takeout_since();
	update_site_option( 'c1904_takeout_fee', max( 0, min( 100000, (int) ( $_POST['c1904_takeout_fee'] ?? 0 ) ) ) );
	wp_safe_redirect( add_query_arg( 'saved', 1, wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) );
	exit;
}
add_action( 'init', 'c1904_takeout_save', 8 );
