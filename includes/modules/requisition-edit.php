<?php
/**
 * Fixing mistakes in the purchase requests of modules/finance-hub.php.
 *
 * - Before money is released: the requester, their department manager, the buyer or an executive can correct a request
 *   ("Fix a mistake"). Corrected requests always go back through Accounts, and earlier approvals are cleared.
 * - A rejected request can be corrected and sent again. The requester can also cancel their own request.
 * - Accounts and approvers can send a request back to be fixed instead of rejecting it.
 * - After money is released: the buyer can take back submitted figures to correct them, until Accounts posts them.
 *
 * Every change is written to the request's Activity with the old and new values. finance-hub.php calls rqe_save() inside its
 * own lock and transaction, and calls the rqe_* form helpers. Nothing here runs by itself. Test: tests/requisition-edit/README.md.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RQE_BEFORE_MONEY = array( 'REQUEST', 'QUOTE', 'VERIFY', 'SIGN', 'LIMIT', 'RELEASE' );
const RQE_AFTER_BUYING = array( 'RECEIVE', 'CHECK', 'POST' );

function rqe_verbs() {
	return array( 'edit', 'withdraw', 'fix', 'pull' );
}

function rqe_is_buyer( $m, $role, $uid ) {
	return 'buyer' === $role && in_array( (int) ( $m['buyer'] ?? 0 ), array( 0, (int) $uid ), true );
}

/** May this person do $verb on this request now? */
function rqe_can( $verb, $r, $m, $role, $uid ) {
	if ( ! $role || ! isset( fh_units()[ $r->side ] ) ) {
		return false;
	}
	$before = in_array( $r->status, RQE_BEFORE_MONEY, true );
	$owner  = (int) $r->created_by === (int) $uid;
	switch ( $verb ) {
		case 'edit':
			return ( $before || ( 'REJECTED' === $r->status && ! ( $r->released > 0 ) ) )
				&& ( $owner || in_array( $role, array( 'manager', 'executive' ), true ) || rqe_is_buyer( $m, $role, $uid ) );
		case 'withdraw':
			return $before && ( $owner || 'executive' === $role );
		case 'fix':
			return in_array( $r->status, array( 'VERIFY', 'SIGN', 'LIMIT', 'RELEASE' ), true ) && fh_can( $r, $m, $role, $uid );
		case 'pull':
			return in_array( $r->status, RQE_AFTER_BUYING, true ) && ! empty( $m['buyer'] ) && rqe_is_buyer( $m, $role, $uid );
	}
	return false;
}

/** Prices belong to the buyer (and executives), and only once a quote exists. */
function rqe_can_price( $r, $m, $role, $uid ) {
	return ! in_array( $r->status, array( 'REQUEST', 'QUOTE' ), true ) && ! empty( $m['buyer'] ) && $r->est_total > 0
		&& ( 'executive' === $role || rqe_is_buyer( $m, $role, $uid ) );
}

function rqe_date( $v, $keep = '' ) {
	fh_need( is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $v ) && gmdate( 'Y-m-d', strtotime( $v ) ) === $v, 'Check the required date.' );
	fh_need( $v === $keep || $v >= c1904_today(), 'Choose today or a later date.' );
	return $v;
}

/** The item lines of a new or edited request, checked. $had: the saved lines by id. */
function rqe_lines( array $p, array $had = array(), $priced = false ) {
	$out  = array();
	$seen = array();
	foreach ( (array) ( $p['item'] ?? array() ) as $k => $name ) {
		if ( ! is_string( $name ) || '' === trim( $name ) ) {
			continue;
		}
		$name = fh_txt( $name );
		$id   = absint( $p['rid'][ $k ] ?? 0 );
		$old  = $had[ $id ] ?? null;
		fh_need( ! $id || ( $old && ! isset( $seen[ $id ] ) ), 'This request has changed. Refresh before continuing.' );
		$seen[ $id ] = true;
		if ( ! $id ) {
			unset( $seen[0] );
		}
		$cat = $p['category'][ $k ] ?? '';
		fh_need( in_array( $cat, c1904_expense_categories(), true ) || ( $old && $old->category === $cat ), $name . ': choose a category.' );
		$qty = filter_var( $p['qty'][ $k ] ?? '', FILTER_VALIDATE_FLOAT );
		fh_need( false !== $qty && $qty >= .01 && $qty <= 999999 && round( $qty, 2 ) == $qty, $name . ': check the quantity.' );
		$unit = is_string( $p['unit'][ $k ] ?? null ) ? trim( $p['unit'][ $k ] ) : '';
		fh_need( '' !== $unit, $name . ': enter the unit, such as kg, litres or packs.' );
		fh_need( preg_match( '/\p{L}/u', $unit ), $name . ': the unit must be a word, such as kg, litres or packs. Put the number under Quantity.' );
		$unit  = fh_txt( $unit, 20 );
		$price = $old ? (int) $old->est_price : 0;
		if ( $priced ) {
			$price = fh_num( $p['price'][ $k ] ?? '' );
		} elseif ( $old && ( 0 !== strcasecmp( $old->item, $name ) || 0 !== strcasecmp( $old->unit, $unit ) ) ) {
			$price = 0; // A different item or unit needs a new price from the buyer.
		}
		$out[] = array( 'id' => $id, 'category' => $cat, 'item' => $name, 'qty' => $qty, 'unit' => $unit, 'est_price' => $price );
	}
	fh_need( $out, 'Add at least one item.' );
	fh_need( count( $out ) <= 25, 'A request can have up to 25 items.' );
	return $out;
}

function rqe_say( $l ) {
	$l = (object) $l;
	return $l->item . ' ' . (float) $l->qty . ' ' . $l->unit . ( $l->est_price > 0 ? ' at ' . c1904_naira( $l->est_price ) : '' );
}

/** Forget every check and approval given to the old version. */
function rqe_reset( array $m ) {
	return array_diff_key( $m, array_flip( array( 'verify', 'sign', 'authority', 'repeat', 'outside', 'reviewMonth', 'reviewRoom', 'query', 'withdrawn' ) ) );
}

/** Runs inside fh_process()'s lock and transaction, with $r already locked. Returns the request id. */
function rqe_save( array $p, $r, $role, $uid ) {
	global $wpdb;
	$t    = c1904_table( 'rq' );
	$it   = c1904_table( 'rq_items' );
	$now  = current_time( 'mysql' );
	$verb = $p['go'];
	$m    = fh_meta( $r );
	fh_need( ( $p['state'] ?? '' ) === $r->status && ( $p['revision'] ?? '' ) === ( $m['revision'] ?? 'initial' ), 'This request has changed. Refresh before continuing.' );
	fh_need( rqe_can( $verb, $r, $m, $role, $uid ), 'You cannot change this request at this stage.' );
	$u    = array();
	$next = $r->status;
	$why  = fh_opt( $p['reason'] ?? '' );
	if ( 'withdraw' === $verb ) {
		$m              = rqe_reset( $m );
		$m['withdrawn'] = 1;
		$next           = 'REJECTED';
		$u['closed_at'] = $now;
		$action         = 'Request cancelled';
	} elseif ( 'fix' === $verb ) {
		fh_need( '' !== $why, 'Write in the remark what needs to be fixed.' );
		$m          = rqe_reset( $m );
		$m['query'] = $why;
		$next       = 'QUOTE';
		$action     = 'Sent back to be fixed';
	} elseif ( 'pull' === $verb ) {
		unset( $m['receive'], $m['check'] );
		$m['query'] = 'Procurement is correcting the figures';
		$next       = 'REWORK';
		$action     = 'Figures taken back to correct';
	} else {
		$had = array();
		foreach ( c1904_rq_get( $r->id )->items as $i ) {
			$had[ (int) $i->id ] = $i;
		}
		$priced  = rqe_can_price( $r, $m, $role, $uid );
		$lines   = rqe_lines( $p, $had, $priced );
		$changed = array();
		$side    = $p['side'] ?? $r->side;
		fh_need( is_string( $side ) && isset( fh_units()[ $side ] ), 'Department access required.' );
		$new = array(
			'title'     => fh_txt( $p['title'] ?? '' ),
			'needed_by' => rqe_date( $p['due'] ?? '', $r->needed_by ),
			'side'      => $side,
		);
		foreach ( array( 'title' => 'Title', 'needed_by' => 'Needed by', 'side' => 'Department' ) as $k => $label ) {
			if ( (string) $r->$k !== $new[ $k ] ) {
				$changed[] = $label . ': ' . $r->$k . ' to ' . $new[ $k ];
			}
		}
		$purpose = fh_opt( $p['purpose'] ?? '' );
		$risk    = ! empty( $p['risk'] );
		if ( $purpose !== ( $m['purpose'] ?? '' ) ) {
			$changed[] = 'Reason: ' . ( $purpose ?: 'removed' );
		}
		if ( $risk !== ! empty( $m['risk'] ) ) {
			$changed[] = $risk ? 'Marked for special approval' : 'Special approval mark removed';
		}
		$supplier = $priced ? fh_txt( $p['supplier'] ?? '' ) : ( $m['supplier'] ?? '' );
		if ( $supplier !== ( $m['supplier'] ?? '' ) ) {
			$changed[] = 'Supplier: ' . $supplier;
		}
		$total = 0;
		$open  = false;
		$left  = $had;
		foreach ( $lines as $l ) {
			$id = $l['id'];
			unset( $l['id'], $left[ $id ] );
			$total += $l['qty'] * $l['est_price'];
			$open   = $open || ! $l['est_price'];
			if ( ! $id ) {
				$changed[] = 'Added ' . rqe_say( $l );
				fh_need( $wpdb->insert( $it, $l + array( 'rq_id' => $r->id ) ) );
				continue;
			}
			$old = $had[ $id ];
			if ( rqe_say( $old ) !== rqe_say( $l ) || $old->category !== $l['category'] ) {
				$changed[] = rqe_say( $old ) . ' to ' . rqe_say( $l ) . ( $old->category !== $l['category'] ? ' (' . $l['category'] . ')' : '' );
				fh_need( false !== $wpdb->update( $it, $l, array( 'id' => $id ) ) );
			}
		}
		foreach ( $left as $id => $old ) {
			$changed[] = 'Removed ' . rqe_say( $old );
			fh_need( $wpdb->delete( $it, array( 'id' => $id, 'rq_id' => $r->id ) ) );
		}
		if ( $priced && fh_has( 'proof' ) ) {
			$m['quote'] = fh_upload( 'proof' );
			$changed[]  = 'New price evidence';
		}
		fh_need( $changed || 'REJECTED' === $r->status, 'Nothing was changed.' );
		$total = round( $total );
		fh_need( $total <= 9999999999, 'The total is too large. Check the quantities and prices.' );
		$query = $m['query'] ?? '';
		$m     = rqe_reset( $m );
		if ( 'QUOTE' === $r->status && $query ) {
			$m['query'] = $query; // Still waiting for the buyer to answer it.
		}
		$m['purpose'] = $purpose;
		$m['risk']    = $risk;
		if ( '' !== $supplier ) {
			$m['supplier'] = $supplier;
		}
		if ( ! in_array( $r->status, array( 'REQUEST', 'QUOTE' ), true ) ) {
			$next = empty( $m['buyer'] ) ? 'REQUEST' : ( $open ? 'QUOTE' : 'VERIFY' );
		}
		$u     += $new + array( 'dept' => fh_units()[ $side ], 'est_total' => $open ? 0 : $total, 'closed_at' => null );
		$action = 'REJECTED' === $r->status ? 'Corrected and sent again' : 'Request corrected';
		$why    = trim( implode( ' · ', $changed ) . ( '' !== $why ? ' · ' . $why : '' ), ' ·' );
	}
	$m['revision'] = wp_generate_uuid4();
	$u            += array( 'status' => $next, 'updated_at' => $now, 'note' => wp_json_encode( $m ) );
	fh_need( 1 === $wpdb->update( $t, $u, array( 'id' => $r->id, 'status' => $r->status ) ) );
	$note = $next === $r->status ? $why : trim( fh_states()[ $r->status ] . ' → ' . fh_states()[ $next ] . ' · ' . $why, ' ·' );
	fh_need( $wpdb->insert( c1904_table( 'rq_log' ), array( 'rq_id' => $r->id, 'user_id' => $uid, 'user_name' => wp_get_current_user()->display_name, 'role_label' => $role, 'action' => $action, 'kind' => 'rq', 'note' => $note, 'created_at' => $now ) ) );
	c1904_fin_audit( 'Requisition', c1904_rq_ref( $r->id ) . ' · ' . $action );
	return (int) $r->id;
}

/* ---------- Forms ---------- */

/** What was typed, when the last save was refused, so nobody has to type it again. */
function rqe_typed( $id, $verbs ) {
	if ( empty( $GLOBALS['fh_error'] ) || ! isset( $_POST['fh_action'] ) || absint( $_POST['id'] ?? 0 ) !== (int) $id || ! in_array( $_POST['go'] ?? '', (array) $verbs, true ) ) {
		return array();
	}
	return wp_unslash( $_POST );
}

function rqe_str( $v ) {
	return is_scalar( $v ) ? (string) $v : '';
}

function rqe_row( $l, $priced ) {
	$cats = c1904_expense_categories();
	if ( $l['category'] && ! in_array( $l['category'], $cats, true ) ) {
		$cats[] = $l['category'];
	}
	echo '<div class="row line"><input type="hidden" name="rid[]" value="' . (int) $l['id'] . '"><label>Item<input name="item[]" required maxlength="150" value="' . esc_attr( $l['item'] ) . '"></label>'
		. '<label>Category<select name="category[]" required><option value="">Choose</option>';
	foreach ( $cats as $c ) {
		echo '<option' . ( $c === $l['category'] ? ' selected' : '' ) . '>' . esc_html( $c ) . '</option>';
	}
	echo '</select></label><label>Quantity<input type="number" inputmode="decimal" min=".01" step=".01" name="qty[]" required placeholder="25" value="' . esc_attr( $l['qty'] ) . '"></label>'
		. '<label>Unit<input name="unit[]" maxlength="20" placeholder="kg, litres, packs" required value="' . esc_attr( $l['unit'] ) . '"></label>';
	if ( $priced ) {
		echo '<label>Price for one (₦)<input type="number" inputmode="numeric" min="1" name="price[]" required value="' . esc_attr( $l['est_price'] ?: '' ) . '"></label>';
	}
	echo '<button type="button" class="minor" data-rqe="drop">Remove</button></div>';
}

/** The request form, for a new request ($r = null) and for corrections. */
function rqe_form( $r = null ) {
	$m      = $r ? fh_meta( $r ) : array();
	$typed  = rqe_typed( $r->id ?? 0, $r ? 'edit' : 'new' );
	$priced = $r && rqe_can_price( $r, $m, fh_who(), get_current_user_id() );
	$rows   = array();
	if ( $typed ) {
		foreach ( (array) ( $typed['item'] ?? array() ) as $k => $name ) {
			$rows[] = array( 'id' => absint( $typed['rid'][ $k ] ?? 0 ), 'item' => rqe_str( $name ), 'category' => rqe_str( $typed['category'][ $k ] ?? '' ), 'qty' => rqe_str( $typed['qty'][ $k ] ?? '' ), 'unit' => rqe_str( $typed['unit'][ $k ] ?? '' ), 'est_price' => rqe_str( $typed['price'][ $k ] ?? '' ) );
		}
	} elseif ( $r ) {
		foreach ( $r->items as $i ) {
			$rows[] = array( 'id' => (int) $i->id, 'item' => $i->item, 'category' => $i->category, 'qty' => (float) $i->qty, 'unit' => $i->unit, 'est_price' => (int) $i->est_price );
		}
	}
	$rows = $rows ?: array( array( 'id' => 0, 'item' => '', 'category' => '', 'qty' => '', 'unit' => '', 'est_price' => '' ) );
	$val  = fn( $k, $saved ) => esc_attr( $typed ? rqe_str( $typed[ $k ] ?? '' ) : $saved );
	$side = $typed ? rqe_str( $typed['side'] ?? '' ) : ( $r->side ?? '' );
	$risk = $typed ? ! empty( $typed['risk'] ) : ! empty( $m['risk'] );
	$why  = $r ? 'purpose' : 'reason';
	fh_begin( 'step', $r );
	echo '<h2' . ( $r ? ' id="fix"' : '' ) . '>' . ( $r ? 'Fix this request' : 'Request a purchase' ) . '</h2>';
	if ( $r && ! in_array( $r->status, array( 'REQUEST', 'QUOTE' ), true ) ) {
		echo '<p>After you save, this goes back to ' . ( empty( $m['buyer'] ) ? 'Procurement' : 'Accounts' ) . ' to be checked again.' . ( $priced || empty( $m['buyer'] ) ? '' : ' If you add an item, or change an item or its unit, Procurement prices it first.' ) . '</p>';
	}
	echo '<div class="row"><label>Department<select name="side">';
	foreach ( fh_units() as $k => $v ) {
		echo '<option value="' . esc_attr( $k ) . '"' . ( $k === $side ? ' selected' : '' ) . '>' . esc_html( $v ) . '</option>';
	}
	echo '</select></label><label>Needed by<input type="date" min="' . esc_attr( $r ? min( $r->needed_by, c1904_today() ) : c1904_today() ) . '" name="due" required value="' . $val( 'due', $r->needed_by ?? '' ) . '"></label></div>'
		. '<label>Request title<input name="title" maxlength="150" required value="' . $val( 'title', $r->title ?? '' ) . '"></label>'
		. '<p>Quantity is how many you need. Unit is the measure. For 25 litres of fuel, enter 25 and litres.' . ( $r ? '' : ' Procurement adds the price later.' ) . '</p><div id="lines">';
	foreach ( $rows as $l ) {
		rqe_row( $l, $priced );
	}
	echo '</div><button type="button" class="minor" data-rqe="add">+ Add item</button>';
	if ( $priced ) {
		echo '<div class="pair">Total<b data-rqe="total"></b></div><label>Supplier<input name="supplier" required maxlength="150" value="' . $val( 'supplier', $m['supplier'] ?? '' ) . '"></label>'
			. '<label>New price evidence · photo or video (optional)<input name="proof" type="file" accept="image/*,video/*"></label>';
	}
	echo '<label>Why it’s needed and stock on hand <small>optional</small><textarea name="' . $why . '" maxlength="400">' . esc_textarea( $typed ? rqe_str( $typed[ $why ] ?? '' ) : ( $m['purpose'] ?? '' ) ) . '</textarea></label>'
		. '<label><input type="checkbox" name="risk"' . ( $risk ? ' checked' : '' ) . '> Emergency, capital purchase or related supplier</label>';
	if ( $r ) {
		echo '<div class="row"><button name="go" value="edit">' . ( 'REJECTED' === $r->status ? 'Save and send again' : 'Save changes' ) . '</button><a class="chip" style="text-align:center" href="' . esc_url( fh_url( 'detail', array( 'id' => $r->id ) ) ) . '">Leave without saving</a></div></form>';
	} else {
		echo '<button name="go" value="new">Send to Procurement</button></form>';
	}
	rqe_js();
}

/** Buyer's price rows, filled in when they were priced before, with a running total. */
function rqe_quote_rows( $r ) {
	$typed = rqe_typed( $r->id, 'advance' );
	$m     = fh_meta( $r );
	echo '<label>Supplier<input name="supplier" required maxlength="150" value="' . esc_attr( rqe_str( $typed['supplier'] ?? $m['supplier'] ?? '' ) ) . '"></label>'
		. '<p>Enter the price for one unit, not the price for everything. Check the total before you submit.</p>';
	foreach ( $r->items as $i ) {
		$v = rqe_str( $typed['cost'][ $i->id ] ?? ( $i->est_price > 0 ? (int) $i->est_price : '' ) );
		echo '<div class="row"><label>' . esc_html( $i->item . ' · ' . (float) $i->qty . ' ' . $i->unit ) . ' · price for one (₦)<input name="cost[' . (int) $i->id . ']" data-qty="' . (float) $i->qty . '" required type="number" inputmode="numeric" min="1" value="' . esc_attr( $v ) . '"></label><b data-rqe="line"></b></div>';
	}
	echo '<div class="pair">Total<b data-rqe="total"></b></div>';
	rqe_js();
}

/** Last figures for the purchase form, so a correction starts from them. */
function rqe_bought( $r, $key, $i = null ) {
	$typed = rqe_typed( $r->id, 'advance' );
	if ( $typed ) {
		return esc_attr( rqe_str( $i ? ( $typed[ $key ][ $i->id ] ?? '' ) : ( $typed[ $key ] ?? '' ) ) );
	}
	if ( 'REWORK' !== $r->status ) {
		return 'returned' === $key ? '0' : '';
	}
	$m = fh_meta( $r );
	return esc_attr( match ( $key ) {
		'cost'       => null === $i->act_amount ? '' : (int) $i->act_amount,
		'actual'     => null === $i->act_qty ? '' : (float) $i->act_qty,
		'returned'   => (int) ( $m['returned'] ?? 0 ),
		'return_ref' => $m['returnRef'] ?? '',
		default      => '',
	} );
}

/** The correction box on a request: shows only what this person may do now. */
function rqe_box( $r ) {
	$m    = fh_meta( $r );
	$role = fh_who();
	$uid  = get_current_user_id();
	if ( 'QUOTE' === $r->status && ! empty( $m['query'] ) ) {
		echo '<p class="flag">Needs fixing: ' . esc_html( $m['query'] ) . '</p>';
	}
	$edit = rqe_can( 'edit', $r, $m, $role, $uid );
	$pull = rqe_can( 'pull', $r, $m, $role, $uid );
	if ( ! $edit && ! $pull ) {
		return;
	}
	echo '<section><h2>Made a mistake?</h2>';
	if ( $edit ) {
		echo '<p>' . ( 'REJECTED' === $r->status ? 'Correct this request and send it again. You don’t need to start a new one.' : 'You can change the items, quantities, units and date until the money is released.' ) . '</p>'
			. '<a class="chip" href="' . esc_url( fh_url( 'detail', array( 'id' => $r->id, 'edit' => 1 ) ) ) . '#fix">' . ( 'REJECTED' === $r->status ? 'Fix and send again' : 'Edit this request' ) . '</a>';
	}
	if ( $pull || rqe_can( 'withdraw', $r, $m, $role, $uid ) ) {
		echo '<form method="post" style="display:inline">';
		wp_nonce_field( 'fh19_step_' . $r->id . '_' . $r->status, 'fh_nonce', false );
		foreach ( array( 'fh_action' => 'step', 'id' => $r->id, 'state' => $r->status, 'once' => wp_generate_uuid4(), 'revision' => $m['revision'] ?? 'initial' ) as $k => $v ) {
			echo '<input type="hidden" name="' . $k . '" value="' . esc_attr( $v ) . '">';
		}
		echo $pull ? '<p>You can take your purchase figures back and correct them until Accounts closes the request.</p><button class="minor" name="go" value="pull">Correct my figures</button>'
			: '<button class="minor" name="go" value="withdraw">Cancel this request</button>';
		echo '</form>';
	}
	echo '</section>';
}

function rqe_editing( $r ) {
	return ( isset( $_GET['edit'] ) || rqe_typed( $r->id, 'edit' ) ) && rqe_can( 'edit', $r, fh_meta( $r ), fh_who(), get_current_user_id() );
}

function rqe_js() {
	?>
<script>(()=>{
const form=document.currentScript.closest('form')||document.currentScript.previousElementSibling,box=form.querySelector('#lines');
const naira=n=>'₦'+(Math.round(n*100)/100).toLocaleString('en-NG');
const sum=()=>{
 let t=0;
 form.querySelectorAll('[data-qty]').forEach(i=>{const v=i.dataset.qty*(i.value||0);t+=v;i.closest('.row').querySelector('[data-rqe=line]').textContent=v?naira(v):''});
 form.querySelectorAll('[name="price[]"]').forEach(i=>t+=(i.closest('.line').querySelector('[name="qty[]"]').value||0)*(i.value||0));
 const o=form.querySelector('[data-rqe=total]');if(o)o.textContent=naira(t);
};
form.addEventListener('input',sum);
form.addEventListener('click',e=>{
 const what=e.target.dataset?.rqe;
 if(what==='drop'&&box.children.length>1){e.target.closest('.line').remove();sum()}
 if(what==='add'&&box.children.length<25){
  const row=box.lastElementChild.cloneNode(true);
  row.querySelectorAll('input').forEach(i=>i.value=i.name==='rid[]'?0:'');row.querySelector('select').value='';
  box.append(row);row.querySelector('[name="item[]"]').focus();
 }
});
sum();
})()</script>
	<?php
}
