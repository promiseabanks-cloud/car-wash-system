<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Reusable expense items (v0.23): food, cleaning supplies and equipment you buy again and again.
 * - A managed item list (group, side, unit, everyday item or equipment).
 * - Every purchase keeps its quantity so the price per unit can be tracked (up or down).
 * - Equipment (mops, brooms, dustbins) is flagged when bought again before its minimum gap (3 months to begin with).
 * Own migration (site option c1904_exp3_db), so db.php is untouched.
 */

const C1904_EXP_ITEMS_DB = 1;

add_action(
	'init',
	function () {
		if ( (int) get_site_option( 'c1904_exp3_db', 0 ) >= C1904_EXP_ITEMS_DB ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'expense_items' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(120) NOT NULL,
			grp VARCHAR(80) NOT NULL DEFAULT '',
			unit VARCHAR(10) NOT NULL DEFAULT 'both',
			uom VARCHAR(20) NOT NULL DEFAULT '',
			kind VARCHAR(10) NOT NULL DEFAULT 'regular',
			gap_days INT NOT NULL DEFAULT 90,
			active TINYINT(1) NOT NULL DEFAULT 1,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY grp (grp)
		) $cs;"
		);
		$t = c1904_table( 'expenses' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM ' . $t . ' LIKE %s', 'item_id' ) ) ) { // phpcs:ignore
			$wpdb->query( "ALTER TABLE $t ADD COLUMN item_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN qty_num DECIMAL(12,2) NOT NULL DEFAULT 0, ADD COLUMN flag VARCHAR(30) NOT NULL DEFAULT '', ADD KEY item_id (item_id)" ); // phpcs:ignore
		}
		update_site_option( 'c1904_exp3_db', C1904_EXP_ITEMS_DB );
	},
	3
);

/* ---------- Data ---------- */

function c1904_exp_groups() {
	return array( 'Food: Proteins', 'Food: Perishables', 'Food: Storables', 'Cleaning supplies', 'Car wash supplies', 'Equipment and tools', 'Running costs' );
}

function c1904_exp_kinds() {
	return array( 'regular' => 'Everyday', 'durable' => 'Equipment' );
}

function c1904_exp_items( $active_only = true ) {
	global $wpdb;
	return $wpdb->get_results( 'SELECT * FROM ' . c1904_table( 'expense_items' ) . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY grp ASC, name ASC' ); // phpcs:ignore
}

function c1904_exp_item( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'expense_items' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore
}

/** Price per unit of one expense row, or 0 when the quantity is not known. */
function c1904_exp_unit_price( $e ) {
	$q = (float) ( $e->qty_num ?? 0 );
	if ( $q <= 0 && c1904_expense_measure( $e->category ) ) {
		$q = (float) $e->litres;
	}
	return $q > 0 ? (float) $e->amount / $q : 0;
}

/** Purchases of one item, newest first, with their unit price. */
function c1904_exp_item_history( $id, $limit = 12 ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'expenses' ) . " WHERE item_id = %d AND status = 'OK' ORDER BY spent_on DESC, id DESC LIMIT %d", (int) $id, (int) $limit ) ); // phpcs:ignore
	foreach ( $rows as $r ) {
		$r->price = c1904_exp_unit_price( $r );
	}
	return $rows;
}

/** Last price, the one before it and the change between them. */
function c1904_exp_item_stats( $id ) {
	$h      = c1904_exp_item_history( $id, 12 );
	$priced = array_values( array_filter( $h, fn( $r ) => $r->price > 0 ) );
	$out    = array( 'count' => count( $h ), 'last_date' => $h ? $h[0]->spent_on : '', 'last' => 0, 'prev' => 0, 'pct' => null, 'history' => $h );
	if ( $priced ) {
		$out['last'] = $priced[0]->price;
	}
	if ( count( $priced ) > 1 ) {
		$out['prev'] = $priced[1]->price;
		$out['pct']  = $priced[1]->price > 0 ? ( $priced[0]->price - $priced[1]->price ) / $priced[1]->price * 100 : null;
	}
	return $out;
}

/** For equipment: days since the last purchase when that is inside the minimum gap, else null. */
function c1904_exp_early_rebuy( $item, $day = '', $exclude = 0 ) {
	global $wpdb;
	if ( ! $item || 'durable' !== $item->kind ) {
		return null;
	}
	$day  = $day ? $day : c1904_today();
	$last = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(spent_on) FROM ' . c1904_table( 'expenses' ) . " WHERE item_id = %d AND status = 'OK' AND id <> %d AND spent_on <= %s", (int) $item->id, (int) $exclude, $day ) ); // phpcs:ignore
	if ( ! $last ) {
		return null;
	}
	$ago = (int) floor( ( strtotime( $day ) - strtotime( $last ) ) / DAY_IN_SECONDS );
	return $ago < (int) $item->gap_days ? array( 'ago' => $ago, 'last' => $last, 'gap' => (int) $item->gap_days ) : null;
}

function c1904_exp_money( $n ) {
	$n = (float) $n;
	return '₦' . number_format( $n, $n < 100 && $n != floor( $n ) ? 2 : 0 ); // phpcs:ignore
}

function c1904_exp_trend_html( $pct ) {
	if ( null === $pct ) {
		return '<span class="ui-trend is-flat">New</span>';
	}
	if ( abs( $pct ) < 0.5 ) {
		return '<span class="ui-trend is-flat">No change</span>';
	}
	return '<span class="ui-trend ' . ( $pct > 0 ? 'is-up' : 'is-down' ) . '">' . ( $pct > 0 ? '▲ ' : '▼ ' ) . esc_html( number_format( abs( $pct ), 1 ) ) . '%</span>';
}

/* ---------- Actions ---------- */

add_action( 'init', 'c1904_exp_items_post', 9 );

function c1904_exp_items_post() {
	if ( ! c1904_is_staff_site() || ! c1904_can_expenses() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_staff_action'] ) ) { // phpcs:ignore
		return;
	}
	$action = sanitize_key( $_POST['c1904_staff_action'] ); // phpcs:ignore
	if ( ! in_array( $action, array( 'save_exp_item', 'toggle_exp_item' ), true ) ) {
		return;
	}
	$back = c1904_staff_link( 'exp_items' );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) { // phpcs:ignore
		c1904_redirect_with( $back, 'Your session expired. Please try again.', true );
	}
	global $wpdb;
	$t    = c1904_table( 'expense_items' );
	$post = wp_unslash( $_POST ); // phpcs:ignore
	if ( 'toggle_exp_item' === $action ) {
		$it = c1904_exp_item( (int) ( $post['id'] ?? 0 ) );
		if ( $it ) {
			$wpdb->update( $t, array( 'active' => $it->active ? 0 : 1 ), array( 'id' => (int) $it->id ) );
			c1904_redirect_with( $back, $it->name . ( $it->active ? ' is hidden from the expense form.' : ' is back on the list.' ) );
		}
		c1904_redirect_with( $back, 'That item was not found.', true );
	}
	$name = trim( mb_substr( sanitize_text_field( $post['name'] ?? '' ), 0, 120 ) );
	$grp  = trim( mb_substr( sanitize_text_field( $post['grp'] ?? '' ), 0, 80 ) );
	if ( 'other' === strtolower( $grp ) ) {
		$grp = trim( mb_substr( sanitize_text_field( $post['grp_other'] ?? '' ), 0, 80 ) );
	}
	if ( '' === $name || '' === $grp ) {
		c1904_redirect_with( $back, 'Give the item a name and pick its group.', true );
	}
	$unit = sanitize_key( $post['unit'] ?? 'both' );
	$unit = isset( c1904_expense_sides()[ $unit ] ) ? $unit : 'both';
	$kind = 'durable' === ( $post['kind'] ?? '' ) ? 'durable' : 'regular';
	$gap  = max( 7, min( 1095, (int) round( (float) ( $post['gap_months'] ?? 3 ) * 30 ) ) );
	$data = array(
		'name'     => $name,
		'grp'      => $grp,
		'unit'     => $unit,
		'uom'      => mb_substr( sanitize_text_field( $post['uom'] ?? '' ), 0, 20 ),
		'kind'     => $kind,
		'gap_days' => $gap,
	);
	$id = (int) ( $post['id'] ?? 0 );
	if ( $id && c1904_exp_item( $id ) ) {
		$wpdb->update( $t, $data, array( 'id' => $id ) );
		c1904_redirect_with( $back, $name . ' updated.' );
	}
	$dupe = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE LOWER(name) = %s AND LOWER(grp) = %s", strtolower( $name ), strtolower( $grp ) ) ); // phpcs:ignore
	if ( $dupe ) {
		c1904_redirect_with( $back, $name . ' is already on the list under ' . $grp . '.', true );
	}
	$data['created_by'] = get_current_user_id();
	$data['created_at'] = c1904_now();
	$wpdb->insert( $t, $data );
	c1904_redirect_with( $back, $name . ' added. You can pick it when you log an expense.' );
}

/* ---------- Form block (used inside the expense form) ---------- */

/** Item picker, quantity and the live price / early re-buy note. Shown when the chosen category has items. */
function c1904_exp_form_items( $selected = 0, $qty = '' ) {
	$items = c1904_exp_items();
	if ( ! $items ) {
		return;
	}
	$data = array();
	foreach ( $items as $it ) {
		$st     = c1904_exp_item_stats( $it->id );
		$data[] = array(
			'id'    => (int) $it->id,
			'name'  => $it->name,
			'grp'   => $it->grp,
			'unit'  => $it->unit,
			'uom'   => $it->uom,
			'kind'  => $it->kind,
			'gap'   => (int) $it->gap_days,
			'last'  => $st['last'],
			'date'  => $st['last_date'],
			'ago'   => $st['last_date'] ? (int) floor( ( strtotime( c1904_today() ) - strtotime( $st['last_date'] ) ) / DAY_IN_SECONDS ) : null,
		);
	}
	?>
	<div class="ui-itemblock" data-exp-itemblock hidden>
		<script type="application/json" data-exp-itemdata><?php echo wp_json_encode( $data ); ?></script>
		<label class="ui-field"><span>Item from your list <small>optional</small></span>
			<select name="item_id" data-exp-item-id>
				<option value="">Not on the list</option>
				<?php foreach ( $items as $it ) : ?>
					<option value="<?php echo (int) $it->id; ?>" data-grp="<?php echo esc_attr( $it->grp ); ?>" <?php selected( (int) $selected, (int) $it->id ); ?>><?php echo esc_html( $it->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label class="ui-field" data-exp-itemqty hidden><span data-exp-itemqty-label>How many</span><input type="text" name="qty_num" inputmode="decimal" value="<?php echo esc_attr( $qty ); ?>" placeholder="0" data-exp-qtynum></label>
		<p class="ui-fine ui-itemnote" data-exp-itemnote hidden></p>
		<p class="ui-fine"><a class="ui-link" href="<?php echo esc_url( c1904_staff_link( 'exp_items' ) ); ?>">Add or edit items</a></p>
	</div>
	<script>
	(function () {
		var blk = document.querySelector('[data-exp-itemblock]'); if (!blk) return;
		var form = blk.closest('form'), data = []; try { data = JSON.parse(blk.querySelector('[data-exp-itemdata]').textContent) || []; } catch (e) {}
		var sel = blk.querySelector('[data-exp-item-id]'), qtyBox = blk.querySelector('[data-exp-itemqty]'), qty = blk.querySelector('[data-exp-qtynum]'), note = blk.querySelector('[data-exp-itemnote]');
		var catIn = form.querySelector('[data-exp-cat]'), amount = null;
		var byId = {}; data.forEach(function (d) { byId[d.id] = d; });
		function naira(n) { n = Number(n) || 0; return '₦' + n.toLocaleString('en-NG', { maximumFractionDigits: n < 100 ? 2 : 0 }); }
		function months(d) { return Math.round(d / 30); }
		function refresh() {
			amount = amount || form.querySelector('[data-exp-amount]');
			var cat = (catIn.value || '').toLowerCase(), any = false;
			Array.prototype.forEach.call(sel.options, function (o) {
				if (!o.value) return;
				var on = (o.getAttribute('data-grp') || '').toLowerCase() === cat;
				o.hidden = !on; o.disabled = !on; if (on) any = true;
			});
			var cur = byId[sel.value];
			if (cur && cur.grp.toLowerCase() !== cat) { sel.value = ''; cur = null; }
			blk.hidden = !any && !cur;
			qtyBox.hidden = !cur;
			qty.required = !!cur;
			var lines = [];
			if (cur) {
				blk.querySelector('[data-exp-itemqty-label]').textContent = 'How many' + (cur.uom ? ' (' + cur.uom + ')' : '');
				var form_side = form.querySelector('input[name="unit"][value="' + cur.unit + '"]'); if (form_side && !form.querySelector('input[name="unit"]:checked')) form_side.checked = true;
				if (cur.last > 0) lines.push('Last price: ' + naira(cur.last) + (cur.uom ? ' per ' + cur.uom : '') + (cur.date ? ' (bought ' + cur.date + ')' : '') + '.');
				var a = parseFloat(String(amount ? amount.value : '').replace(/[^0-9.]/g, '')) || 0, q = parseFloat(String(qty.value).replace(/[^0-9.]/g, '')) || 0;
				if (a && q) lines.push('This purchase: ' + naira(a / q) + (cur.uom ? ' per ' + cur.uom : ' each') + (cur.last > 0 ? (a / q > cur.last * 1.005 ? ' (higher than last time)' : (a / q < cur.last * 0.995 ? ' (lower than last time)' : ' (same as last time)')) : '') + '.');
				if (cur.kind === 'durable' && cur.ago !== null && cur.ago < cur.gap) lines.push('Heads up: this equipment was bought ' + cur.ago + ' days ago. It should last at least ' + months(cur.gap) + ' months, so this will be flagged as an early re-buy.');
			}
			note.hidden = !lines.length; note.textContent = lines.join(' ');
			note.className = 'ui-fine ui-itemnote' + (cur && cur.kind === 'durable' && cur.ago !== null && cur.ago < cur.gap ? ' is-warn' : '');
		}
		sel.addEventListener('change', function () {
			var cur = byId[sel.value], t = form.querySelector('[data-exp-item]');
			if (cur && t && !t.value) t.value = cur.name;
			refresh();
		});
		qty.addEventListener('input', refresh);
		form.addEventListener('input', function (e) { if (e.target && e.target.hasAttribute('data-exp-amount')) refresh(); });
		var lbl = form.querySelector('[data-exp-cat-label]');
		if (lbl && window.MutationObserver) new MutationObserver(refresh).observe(lbl, { childList: true, characterData: true, subtree: true });
		form.addEventListener('click', function () { setTimeout(refresh, 80); });
		refresh();
	})();
	</script>
	<?php
}

/* ---------- Price movers (Expenses screen) ---------- */

function c1904_exp_price_movers() {
	$rows = array();
	foreach ( c1904_exp_items() as $it ) {
		$st = c1904_exp_item_stats( $it->id );
		if ( null === $st['pct'] || abs( $st['pct'] ) < 0.5 ) {
			continue;
		}
		$rows[] = array( $it, $st );
	}
	if ( ! $rows ) {
		return;
	}
	usort( $rows, fn( $a, $b ) => abs( $b[1]['pct'] ) <=> abs( $a[1]['pct'] ) );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Price movers</h3><a class="ui-link" href="' . esc_url( c1904_staff_link( 'exp_items' ) ) . '">All items</a></div><div class="ui-card ui-movers">';
	foreach ( array_slice( $rows, 0, 6 ) as $r ) {
		list( $it, $st ) = $r;
		echo '<div class="ui-mover"><span><b>' . esc_html( $it->name ) . '</b><small>' . esc_html( c1904_exp_money( $st['prev'] ) . ' → ' . c1904_exp_money( $st['last'] ) . ( $it->uom ? ' per ' . $it->uom : '' ) ) . '</small></span>' . c1904_exp_trend_html( $st['pct'] ) . '</div>'; // phpcs:ignore
	}
	echo '</div></section>';
}

/* ---------- Items screen ---------- */

function c1904_staff_screen_exp_items() {
	$groups = c1904_exp_groups();
	$items  = c1904_exp_items( false );
	$by     = array();
	foreach ( $items as $it ) {
		$by[ $it->grp ][] = $it;
	}
	foreach ( $groups as $g ) {
		$by[ $g ] = $by[ $g ] ?? array();
	}
	echo '<p class="ui-fine">Add the things you buy again and again. Pick them when you log an expense, and the app keeps their price over time.</p>';
	foreach ( $by as $g => $list ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( $g ) . '</h3></div><div class="ui-list">';
		if ( ! $list ) {
			echo '<p class="ui-fine">Nothing here yet.</p>';
		}
		foreach ( $list as $it ) {
			$st = c1904_exp_item_stats( $it->id );
			?>
			<details class="ui-wash ui-exp <?php echo $it->active ? '' : 'is-void'; ?>">
				<summary>
					<span class="ui-item__body"><b><?php echo esc_html( $it->name ); ?> <em class="ui-side-tag ui-side--<?php echo esc_attr( $it->unit ); ?>"><?php echo esc_html( c1904_expense_side_label( $it->unit ) ); ?></em></b>
						<small><?php echo esc_html( ( 'durable' === $it->kind ? 'Equipment, re-buy after ' . round( $it->gap_days / 30 ) . ' months' : 'Everyday item' ) . ( $it->uom ? ' · per ' . $it->uom : '' ) . ( $it->active ? '' : ' · Hidden' ) ); ?></small></span>
					<span class="ui-item__end"><b><?php echo $st['last'] > 0 ? esc_html( c1904_exp_money( $st['last'] ) ) : '—'; ?></b><small><?php echo c1904_exp_trend_html( $st['pct'] ); // phpcs:ignore ?></small></span>
				</summary>
				<?php if ( $st['history'] ) : ?>
					<dl>
						<?php foreach ( array_slice( $st['history'], 0, 8 ) as $h ) : ?>
							<dt><?php echo esc_html( mysql2date( 'j M Y', $h->spent_on . ' 12:00:00' ) ); ?><?php echo $h->flag ? ' · early re-buy' : ''; ?></dt>
							<dd><?php echo esc_html( c1904_naira( $h->amount ) . ( (float) $h->qty_num > 0 ? ' for ' . rtrim( rtrim( number_format( (float) $h->qty_num, 2 ), '0' ), '.' ) . ( $it->uom ? ' ' . $it->uom : '' ) : '' ) . ( $h->price > 0 ? ' · ' . c1904_exp_money( $h->price ) . ' each' : '' ) ); ?></dd>
						<?php endforeach; ?>
					</dl>
				<?php else : ?>
					<p class="ui-fine" style="padding:0 14px">No purchases logged yet.</p>
				<?php endif; ?>
				<?php c1904_exp_item_form( $it ); ?>
				<form method="post" class="ui-voidform">
					<?php echo c1904_s_nonce( 'toggle_exp_item' ); // phpcs:ignore ?>
					<input type="hidden" name="id" value="<?php echo (int) $it->id; ?>">
					<button class="ui-btn ui-btn--sm ui-btn--ghost"><?php echo $it->active ? 'Hide from the expense form' : 'Show on the expense form again'; ?></button>
				</form>
			</details>
			<?php
		}
		echo '</div></section>';
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Add an item</h3></div>';
	c1904_exp_item_form( null );
	echo '</section>';
}

function c1904_exp_item_form( $it ) {
	$groups = c1904_exp_groups();
	$g      = $it ? $it->grp : '';
	$known  = in_array( $g, $groups, true );
	?>
	<form method="post" class="ui-step ui-itemform">
		<?php echo c1904_s_nonce( 'save_exp_item' ); // phpcs:ignore ?>
		<?php if ( $it ) : ?><input type="hidden" name="id" value="<?php echo (int) $it->id; ?>"><?php endif; ?>
		<label class="ui-field"><span>Item name</span><input type="text" name="name" required maxlength="120" value="<?php echo esc_attr( $it ? $it->name : '' ); ?>" placeholder="e.g. Rice, Car shampoo, Mop"></label>
		<label class="ui-field"><span>Group</span>
			<select name="grp" data-itemgrp>
				<?php foreach ( $groups as $x ) : ?><option value="<?php echo esc_attr( $x ); ?>" <?php selected( $it ? $g : $groups[0], $x ); ?>><?php echo esc_html( $x ); ?></option><?php endforeach; ?>
				<?php if ( $it && ! $known ) : ?><option value="<?php echo esc_attr( $g ); ?>" selected><?php echo esc_html( $g ); ?></option><?php endif; ?>
				<option value="Other">Another group…</option>
			</select>
		</label>
		<label class="ui-field" data-itemgrp-other hidden><span>New group name</span><input type="text" name="grp_other" maxlength="80" placeholder="e.g. Packaging"></label>
		<div class="ui-sidepick" role="radiogroup" aria-label="Side of the business">
			<?php foreach ( c1904_expense_sides() as $k => $l ) : ?>
				<label class="ui-sidepick__opt ui-side--<?php echo esc_attr( $k ); ?>"><input type="radio" name="unit" value="<?php echo esc_attr( $k ); ?>" <?php checked( $it ? $it->unit : 'both', $k ); ?>><span><b><?php echo esc_html( $l ); ?></b></span></label>
			<?php endforeach; ?>
		</div>
		<div class="ui-row2">
			<label class="ui-field"><span>Sold or counted per</span><input type="text" name="uom" maxlength="20" value="<?php echo esc_attr( $it ? $it->uom : '' ); ?>" placeholder="kg, litre, pack, piece"></label>
			<label class="ui-field"><span>Kind</span>
				<select name="kind" data-itemkind>
					<?php foreach ( c1904_exp_kinds() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $it ? $it->kind : 'regular', $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
				</select>
			</label>
		</div>
		<label class="ui-field" data-itemgap <?php echo $it && 'durable' === $it->kind ? '' : 'hidden'; ?>><span>Do not buy again within (months)</span><input type="number" name="gap_months" min="1" max="36" value="<?php echo (int) round( ( $it ? $it->gap_days : 90 ) / 30 ); ?>"></label>
		<button class="ui-btn ui-btn--block" type="submit"><?php echo $it ? 'Save changes' : 'Add item'; ?></button>
	</form>
	<script>
	(function () {
		var f = document.currentScript.previousElementSibling; if (!f) return;
		var g = f.querySelector('[data-itemgrp]'), go = f.querySelector('[data-itemgrp-other]'), k = f.querySelector('[data-itemkind]'), gap = f.querySelector('[data-itemgap]');
		function r() { go.hidden = g.value !== 'Other'; gap.hidden = k.value !== 'durable'; }
		g.addEventListener('change', r); k.addEventListener('change', r); r();
	})();
	</script>
	<?php
}
