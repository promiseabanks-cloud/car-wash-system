<?php
/**
 * Send an order to the kitchen before it is paid.
 *
 * Why (Promise, 2026-12-17): guests sit down, order, and add more when friends arrive; payment comes at the end. The
 * kitchen used to see an order only after payment. Now the counter can press "Send to kitchen" at any time. Each press
 * sends only what was not sent yet (a new "round"), the kitchen gets a ticket and a notification, and the sale is still
 * created and paid exactly as before.
 *
 * How it hangs together
 *  - A kitchen ticket is an option `kq19_pre_<uuid>` (lines, name, note, waiter, time, per-station done flags).
 *  - `kq19sent_<order_key>` remembers what quantity of each item was already sent for that counter order.
 *  - When the order is paid (same order_key), kitchen.php subtracts what was already sent, so nothing is cooked twice:
 *    only items added after the last send still appear as a ticket.
 *  - "Recall from kitchen" voids the unfinished tickets of an order that was cancelled.
 *  - Ticket ids in the kitchen queue are 900000000 + option_id so they never clash with order ids.
 * Pastries and ready drinks are not kitchen items, so they never create tickets (same rule as paid orders).
 *
 * Hooks into kitchen.php: kq19_pre_merge (queue), kq19_pre_subtract (paid order), kq19_pre_finish, kq19_pre_ids.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

const KQ_PRE_BASE = 900000000;

/** Today's tickets: [ option_id => ticket array ]. */
function kq19_pre_all( $day = null ) {
	global $wpdb;
	$day  = $day ? $day : c1904_today();
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id", $wpdb->esc_like( 'kq19_pre_' ) . '%' ) ); // phpcs:ignore
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$t = maybe_unserialize( $r->option_value );
		if ( is_array( $t ) && empty( $t['void'] ) && 0 === strpos( (string) ( $t['at'] ?? '' ), $day ) ) {
			$out[ (int) $r->option_id ] = $t;
		}
	}
	return $out;
}

function kq19_pre_ids() {
	return array_map( fn( $id ) => KQ_PRE_BASE + (int) $id, array_keys( kq19_pre_all() ) );
}

/** Lines of a paid order minus what was already sent to the kitchen for the same order key. */
function kq19_pre_subtract( $lines, $key ) {
	$key = (string) $key;
	if ( '' === $key || ! $lines ) {
		return $lines;
	}
	$sent = get_option( 'kq19sent_' . $key, array() );
	if ( empty( $sent['q'] ) ) {
		return $lines;
	}
	$out = array();
	foreach ( $lines as $l ) {
		$l['qty'] -= (int) ( $sent['q'][ $l['id'] ] ?? 0 );
		if ( $l['qty'] > 0 ) {
			$l['service'] = '';
			$out[]        = $l;
		}
	}
	return $out;
}

/** Adds unpaid / pre-sent tickets to the station queue and done list. Called at the end of kq19_decorate. */
function kq19_pre_merge( &$out, $items, $day, $bar ) {
	global $wpdb;
	$tickets = kq19_pre_all( $day );
	if ( ! $tickets ) {
		return;
	}
	$st    = $bar ? 'kb' : 'kq';
	$keys  = array_values( array_unique( array_filter( array_map( fn( $t ) => (string) ( $t['key'] ?? '' ), $tickets ) ) ) );
	$paid  = array();
	if ( $keys ) {
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$paid = array_flip( (array) $wpdb->get_col( $wpdb->prepare( "SELECT order_key FROM " . c1904_table( 'cafe_orders' ) . " WHERE status='OK' AND order_key IN ($in)", $keys ) ) ); // phpcs:ignore
	}
	foreach ( $tickets as $oid => $t ) {
		$lines = array();
		foreach ( (array) ( $t['lines'] ?? array() ) as $l ) {
			if ( ( $items[ (int) $l['id'] ] ?? '' ) === 'fresh' ) {
				$lines[] = array( 'id' => (int) $l['id'], 'name' => (string) $l['name'], 'qty' => (int) $l['qty'], 'service' => (string) ( $l['service'] ?? '' ) );
			}
		}
		if ( ! $lines ) {
			continue;
		}
		$ref = ( isset( $paid[ $t['key'] ?? '' ] ) ? 'Paid' : 'Not paid yet' ) . ' · round ' . (int) ( $t['round'] ?? 1 );
		$sig = hash( 'sha256', wp_json_encode( array( 'pre', $oid, $lines, $st ) ) );
		if ( ! empty( $t['done'][ $st ] ) ) {
			$d = $t['done'][ $st ];
			if ( 0 === strpos( (string) ( $d['at'] ?? '' ), $day ) ) {
				$out['done'][] = $d;
			}
			continue;
		}
		$out['queue'][] = array(
			'id'     => KQ_PRE_BASE + $oid,
			'pre'    => true,
			'sig'    => $sig,
			'ref'    => $ref,
			'name'   => trim( (string) ( $t['name'] ?? '' ) ) ? $t['name'] : 'Walk-in',
			'epoch'  => (int) ( $t['epoch'] ?? 0 ),
			'server' => (string) ( $t['server'] ?? '' ),
			'at'     => mysql2date( 'j M · g:i a', $t['at'] ),
			'note'   => (string) ( $t['note'] ?? '' ),
			'lines'  => $lines,
		);
	}
	usort( $out['queue'], fn( $a, $b ) => (int) ( $a['epoch'] ?? 0 ) <=> (int) ( $b['epoch'] ?? 0 ) );
}

/** The kitchen presses Fulfilled on an unpaid / pre-sent ticket. */
function kq19_pre_finish( $ticket ) {
	$oid = (int) $ticket['id'] - KQ_PRE_BASE;
	$o   = $oid > 0 ? $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT option_name FROM {$GLOBALS['wpdb']->options} WHERE option_id=%d AND option_name LIKE %s", $oid, $GLOBALS['wpdb']->esc_like( 'kq19_pre_' ) . '%' ) ) : ''; // phpcs:ignore
	if ( ! $o ) {
		return false;
	}
	$t = get_option( $o );
	if ( ! is_array( $t ) ) {
		return false;
	}
	$st = kb19_bar() ? 'kb' : 'kq';
	if ( ! empty( $t['done'][ $st ] ) ) {
		return false;
	}
	$t['done'][ $st ] = array( 'at' => current_time( 'mysql' ), 'actor' => get_current_user_id(), 'by' => wp_get_current_user()->display_name, 'ref' => (string) $ticket['ref'], 'sig' => $ticket['sig'], 'items' => $ticket['lines'] );
	return update_option( $o, $t, false );
}

/** Tells signed-in kitchen / bar screens about a new ticket (same channel as paid orders). */
function kq19_pre_push( $t ) {
	if ( 3 !== get_current_blog_id() || ! function_exists( 'kb19_auth' ) ) {
		return;
	}
	global $wpdb;
	$subs = $wpdb->get_results( $wpdb->prepare( "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'kb19_sub_' ) . '%' ) ); // phpcs:ignore
	if ( ! $subs ) {
		return;
	}
	$auth = array();
	foreach ( array( false, true ) as $bar ) {
		$map = kb19_items( $bar );
		$has = false;
		foreach ( $t['lines'] as $l ) {
			if ( ( $map[ (int) $l['id'] ] ?? '' ) === 'fresh' ) {
				$has = true;
			}
		}
		if ( ! $has ) {
			continue;
		}
		foreach ( $subs as $row ) {
			$a = maybe_unserialize( $row->option_value );
			if ( ! is_array( $a ) || $bar !== $a['bar'] ) {
				continue;
			}
			$user     = get_userdata( $a['user'] );
			$sessions = get_user_meta( $a['user'], 'session_tokens', true );
			if ( ! $user || empty( $sessions[ $a['session'] ] ) || $sessions[ $a['session'] ]['expiration'] < time() || ! array_intersect( $user->roles, $bar ? array( 'c1904_barista' ) : array( 'c1904_chef', 'c1904_linechef', 'c1904_assistant', 'c1904_kitchen' ) ) ) {
				delete_option( $row->option_name );
				continue;
			}
			$host = kb19_host( $a['endpoint'] );
			if ( ! $host ) {
				continue;
			}
			$auth[ $host ] = $auth[ $host ] ?? kb19_auth( $host );
			if ( ! $auth[ $host ] ) {
				continue;
			}
			$code = st26_notify( $a['endpoint'], $auth[ $host ], 'Not paid yet' );
			if ( in_array( $code, array( 404, 410 ), true ) ) {
				delete_option( $row->option_name );
			}
		}
	}
}

/* ---------- The counter's request ---------- */

add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_kitchen_send'] ) || 3 !== get_current_blog_id() || ! is_user_logged_in() || ! function_exists( 'cafe1904_waiter_access' ) || ! cafe1904_waiter_access() ) {
			return;
		}
		nocache_headers();
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! wp_verify_nonce( $_POST['_c1904'] ?? '', 'c1904s_cafe_sale' ) ) {
			wp_send_json( array( 'ok' => false, 'message' => 'This page has expired. Reload the counter and try again.' ), 403 );
		}
		$key = (string) ( $_POST['order_key'] ?? '' );
		if ( ! preg_match( '/^[A-Za-z0-9]{1,40}$/D', $key ) ) {
			wp_send_json( array( 'ok' => false, 'message' => 'Order not recognised. Reload the counter.' ) );
		}
		$sentKey = 'kq19sent_' . $key;
		if ( 'recall' === ( $_POST['do'] ?? '' ) ) {
			global $wpdb;
			$n    = 0;
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'kq19_pre_' ) . '%' ) ); // phpcs:ignore
			foreach ( (array) $rows as $r ) {
				$t = get_option( $r->option_name );
				if ( is_array( $t ) && ( $t['key'] ?? '' ) === $key && empty( $t['void'] ) && empty( $t['done']['kq'] ) && empty( $t['done']['kb'] ) ) {
					$t['void'] = 1;
					update_option( $r->option_name, $t, false );
					$n++;
				}
			}
			delete_option( $sentKey );
			update_option( 'kq19_revision', wp_generate_uuid4(), false );
			wp_send_json( array( 'ok' => true, 'message' => $n ? 'Recalled. The kitchen tickets for this order were removed.' : 'Nothing to recall.' ) );
		}
		$cart = json_decode( wp_unslash( (string) ( $_POST['cart'] ?? '' ) ), true );
		$take = json_decode( wp_unslash( (string) ( $_POST['take'] ?? '{}' ) ), true );
		if ( ! is_array( $cart ) || ! $cart || count( $cart ) > 60 ) {
			wp_send_json( array( 'ok' => false, 'message' => 'Add items to the order first.' ) );
		}
		$take = is_array( $take ) ? $take : array();
		$sent = get_option( $sentKey, array() );
		$sq   = (array) ( $sent['q'] ?? array() );
		$st   = (array) ( $sent['t'] ?? array() );
		$lines = array();
		$nq    = $sq;
		$nt    = $st;
		foreach ( $cart as $id => $qty ) {
			$id  = (int) $id;
			$qty = (int) $qty;
			$it  = $id ? c1904_cafe_item( $id ) : null;
			if ( ! $it || ! $it->active || $qty < 1 || $qty > 99 ) {
				wp_send_json( array( 'ok' => false, 'message' => 'An item on this order is no longer available. Reload the counter.' ) );
			}
			$new = $qty - (int) ( $sq[ $id ] ?? 0 );
			if ( $new < 1 ) {
				continue;
			}
			if ( (int) $it->sold_out ) {
				wp_send_json( array( 'ok' => false, 'message' => $it->name . ' is sold out. Remove it first.' ) );
			}
			$out_total = max( 0, min( $qty, (int) ( $take[ $id ] ?? 0 ) ) );
			$out_new   = max( 0, min( $new, $out_total - (int) ( $st[ $id ] ?? 0 ) ) );
			$lines[]   = array( 'id' => $id, 'name' => $it->name, 'qty' => $new, 'service' => function_exists( 'dining1904_label' ) ? dining1904_label( $new, $out_new ) : '' );
			$nq[ $id ] = $qty;
			$nt[ $id ] = (int) ( $st[ $id ] ?? 0 ) + $out_new;
		}
		if ( ! $lines ) {
			wp_send_json( array( 'ok' => true, 'sent' => 0, 'message' => 'Everything on this order was already sent to the kitchen.' ) );
		}
		$name   = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['customer_name'] ?? '' ) ) ), 0, 40 );
		$note   = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['note'] ?? '' ) ) ), 0, 200 );
		$wid    = sanitize_text_field( wp_unslash( (string) ( $_POST['waiter_id'] ?? '' ) ) );
		$picker = function_exists( 'cafe1904_picker' ) ? (array) cafe1904_picker() : array();
		$round  = 1 + (int) ( $sent['rounds'] ?? 0 );
		$ticket = array(
			'key'    => $key,
			'name'   => $name,
			'note'   => $note,
			'server' => (string) ( $picker[ $wid ] ?? wp_get_current_user()->display_name ),
			'at'     => current_time( 'mysql' ),
			'epoch'  => time(),
			'by'     => wp_get_current_user()->display_name,
			'round'  => $round,
			'lines'  => $lines,
		);
		$optName = 'kq19_pre_' . wp_generate_uuid4();
		if ( ! add_option( $optName, $ticket, '', false ) ) {
			wp_send_json( array( 'ok' => false, 'message' => 'Could not send. Try again.' ) );
		}
		update_option( $sentKey, array( 'q' => $nq, 't' => $nt, 'rounds' => $round, 'at' => current_time( 'mysql' ) ), false );
		update_option( 'kq19_revision', wp_generate_uuid4(), false );
		add_action(
			'shutdown',
			function () use ( $ticket ) {
				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				}
				try {
					kq19_pre_push( $ticket );
				} catch ( \Throwable $e ) {
					error_log( '1904 kitchen notification failed' );
				}
			},
			100
		);
		wp_send_json( array( 'ok' => true, 'sent' => count( $lines ), 'round' => $round, 'message' => 'Sent to the kitchen (' . count( $lines ) . ( 1 === count( $lines ) ? ' item' : ' items' ) . ', round ' . $round . '). Payment can wait.' ) );
	},
	8
);

/* ---------- The counter's buttons ---------- */

add_action(
	'wp_footer',
	function () {
		if ( ! function_exists( 'cafe1904_waiter_access' ) || ! cafe1904_waiter_access() || ( c1904_shell()['render'] ?? '' ) !== 'c1904_staff_screen_cafe' ) {
			return;
		}
		?>
<script>
(()=>{
 const form=document.querySelector('form[data-cafe]');if(!form)return;
 const go=form.querySelector('.cafe-sheet__go');if(!go||go.querySelector('[data-kq-send]'))return;
 const send=document.createElement('button');send.type='button';send.className='ui-btn ui-btn--ghost';send.setAttribute('data-kq-send','');send.textContent='Send to kitchen';
 const recall=document.createElement('button');recall.type='button';recall.className='ui-btn ui-btn--ghost';recall.textContent='Recall from kitchen';recall.hidden=true;
 const msg=document.createElement('p');msg.className='ui-fine';msg.setAttribute('role','status');msg.style.cssText='margin:6px 0 0';
 go.insertBefore(send,go.querySelector('[data-cafe-charge]'));go.insertBefore(recall,go.querySelector('[data-cafe-charge]'));go.after(msg);
 const sentKeys=new Set(JSON.parse(sessionStorage.getItem('kq-sent')||'[]'));
 const key=()=>form.elements.order_key.value;
 function refresh(){recall.hidden=!sentKeys.has(key());send.textContent=sentKeys.has(key())?'Send new items to kitchen':'Send to kitchen'}
 function take(){const t={};form.querySelectorAll('select[data-dine]').forEach(s=>{const id=s.closest('[data-id]')?.dataset.id;if(id)t[id]=Number(s.value)||0});return t}
 async function post(extra){
  const fd=new FormData();fd.append('_c1904',form.elements._c1904.value);fd.append('order_key',key());
  for(const [k,v] of Object.entries(extra))fd.append(k,v);
  const r=await fetch(location.pathname+'?c1904_kitchen_send=1',{method:'POST',body:fd,credentials:'same-origin'});
  return r.json();
 }
 send.onclick=async()=>{
  send.disabled=true;msg.textContent='Sending…';
  try{
   const j=await post({cart:form.querySelector('[data-cafe-cart]').value,take:JSON.stringify(take()),customer_name:form.elements.customer_name?.value||'',note:form.elements.note?.value||'',waiter_id:form.elements.waiter_id?.value||''});
   msg.textContent=j.message||'Not sent.';
   if(j.ok){sentKeys.add(key());sessionStorage.setItem('kq-sent',JSON.stringify([...sentKeys]))}
  }catch(e){msg.textContent='Not sent. Check the connection and try again.'}
  send.disabled=false;refresh();
 };
 recall.onclick=async()=>{
  recall.disabled=true;msg.textContent='Recalling…';
  try{const j=await post({do:'recall'});msg.textContent=j.message||'';if(j.ok){sentKeys.delete(key());sessionStorage.setItem('kq-sent',JSON.stringify([...sentKeys]))}}catch(e){msg.textContent='Not recalled. Try again.'}
  recall.disabled=false;refresh();
 };
 form.addEventListener('click',()=>setTimeout(refresh,50));refresh();
})();
</script>
		<?php
	},
	99
);
