<?php
/**
 * Today's purchases: one screen to log everything bought in a day.
 * One side, one date, one proof photo, then as many lines as needed (item, how many, amount).
 * Saves one expense per line (same proof, same batch), sends one email instead of one per line.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Plain categories offered under "Something else" (fuel and electricity need litres or units, so they use Add one expense). */
function c1904_expday_plain_categories() {
	$list = get_site_option( 'c1904_expense_categories' );
	if ( ! is_array( $list ) || ! $list ) {
		$list = array( 'Washing materials', 'Water', 'Electricity' );
	}
	$out = array();
	foreach ( array_filter( array_map( 'sanitize_text_field', $list ) ) as $c ) {
		if ( ! c1904_expense_measure( $c ) ) {
			$out[] = $c;
		}
	}
	return $out;
}

add_action( 'init', 'c1904_expday_handle_post', 9 );

function c1904_expday_handle_post() {
	if ( ! c1904_is_staff_site() || ! c1904_can_expenses() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'log_day' !== sanitize_key( $_POST['c1904_staff_action'] ?? '' ) ) { // phpcs:ignore
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_log_day' ) ) { // phpcs:ignore
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		$_POST['c1904_staff_action'] = '';
		return;
	}
	$fail = function ( $msg ) {
		c1904_flash( $msg, 'error' );
		$_POST['c1904_staff_action'] = '';
	};
	$post  = wp_unslash( $_POST ); // phpcs:ignore
	$unit  = sanitize_key( $post['unit'] ?? '' );
	$day   = sanitize_text_field( $post['spent_on'] ?? '' );
	$sides = c1904_expense_sides();
	if ( ! isset( $sides[ $unit ] ) ) {
		$fail( 'Pick Car Wash, Cafe or Both first.' );
		return;
	}
	$sel = (array) ( $post['l_item'] ?? array() );
	$lines = array();
	foreach ( $sel as $i => $v ) {
		$v    = sanitize_text_field( (string) $v );
		$amt  = c1904_parse_money( $post['l_amt'][ $i ] ?? '' );
		$qty  = sanitize_text_field( (string) ( $post['l_qty'][ $i ] ?? '' ) );
		$name = sanitize_text_field( (string) ( $post['l_name'][ $i ] ?? '' ) );
		if ( '' === $v && $amt <= 0 ) {
			continue; // An empty row is just ignored.
		}
		$n = count( $lines ) + 1;
		if ( '' === $v ) {
			$fail( 'Line ' . ( (int) $i + 1 ) . ': pick what was bought.' );
			return;
		}
		if ( $amt <= 0 ) {
			$fail( 'Line ' . ( (int) $i + 1 ) . ': enter the amount.' );
			return;
		}
		$line = array( 'amount' => $amt, 'quantity' => $qty, 'name' => $name, 'unit' => $unit, 'spent_on' => $day );
		if ( 0 === strpos( $v, 'i:' ) ) {
			$it = c1904_exp_item( (int) substr( $v, 2 ) );
			if ( ! $it ) {
				$fail( 'Line ' . ( (int) $i + 1 ) . ': that item is no longer on the list.' );
				return;
			}
			$line['category'] = $it->grp;
			$line['item_id']  = (int) $it->id;
			$line['qty_num']  = $qty;
			$line['item']     = $it->name;
			$line['unit']     = isset( $sides[ $it->unit ] ) ? $it->unit : $unit;
		} else {
			$cat = substr( $v, 2 );
			if ( 'Other' === $cat ) {
				if ( '' === $name ) {
					$fail( 'Line ' . ( (int) $i + 1 ) . ': type what it was for.' );
					return;
				}
				$line['category']       = 'Other';
				$line['category_other'] = $name;
			} else {
				$line['category'] = $cat;
				$line['item']     = $name;
			}
		}
		$lines[] = $line;
	}
	if ( ! $lines ) {
		$fail( 'Add at least one item with an amount.' );
		return;
	}
	if ( count( $lines ) > 30 ) {
		$fail( 'That is a lot for one go. Save these first, then add the rest.' );
		return;
	}
	$file = $_FILES['proof'] ?? null; // phpcs:ignore
	foreach ( array( 'proof_photo', 'proof_video' ) as $k ) {
		if ( ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] ) && ! empty( $_FILES[ $k ] ) && UPLOAD_ERR_OK === (int) $_FILES[ $k ]['error'] ) { // phpcs:ignore
			$file = $_FILES[ $k ]; // phpcs:ignore
		}
	}
	$me                        = get_current_user_id();
	$GLOBALS['c1904_exp_quiet'] = true; // One email for the whole basket.
	$first                     = 0;
	$ids                       = array();
	$heads                     = array();
	foreach ( $lines as $ln ) {
		if ( $first ) {
			$ln['same'] = $first;
		}
		$GLOBALS['c1904_exp_early'] = '';
		$r                          = c1904_record_expense( $ln, $first ? null : $file, $me );
		if ( is_wp_error( $r ) ) {
			$GLOBALS['c1904_exp_quiet'] = false;
			if ( $ids ) {
				// Part of the basket is already saved: say so, so nothing is entered twice.
				c1904_redirect_with( c1904_staff_link( 'expenses', array( 'range' => 'today' ) ), 'Saved ' . count( $ids ) . ' line(s), then stopped: ' . $r->get_error_message() . ' Add the rest as new lines.', true );
			}
			$fail( $r->get_error_message() );
			return;
		}
		if ( ! $first ) {
			$first = (int) $r;
		}
		$ids[] = (int) $r;
		if ( ! empty( $GLOBALS['c1904_exp_early'] ) ) {
			$heads[] = $GLOBALS['c1904_exp_early'];
		}
	}
	$GLOBALS['c1904_exp_quiet'] = false;
	$total = 0;
	foreach ( $ids as $id ) {
		$e      = c1904_get_expense( $id );
		$total += $e ? (float) $e->amount : 0;
	}
	c1904_expday_digest( $ids, $total, $unit );
	$msg = sprintf( 'Saved %d item%s · %s · %s.', count( $ids ), 1 === count( $ids ) ? '' : 's', c1904_naira( $total ), $sides[ $unit ] );
	if ( $heads ) {
		$msg .= ' ' . implode( ' ', $heads );
	}
	c1904_redirect_with( c1904_staff_link( 'expenses', array( 'range' => 'today' ) ), $msg );
}

function c1904_expday_digest( $ids, $total, $unit ) {
	$first = c1904_get_expense( $ids[0] );
	if ( ! $first ) {
		return;
	}
	$to = c1904_expense_watchers( $first->recorded_by );
	if ( ! $to ) {
		return;
	}
	$by   = get_userdata( $first->recorded_by );
	$rows = array();
	foreach ( $ids as $id ) {
		$e = c1904_get_expense( $id );
		if ( $e ) {
			$rows[ ( $e->item ? $e->item : $e->category ) . ( $e->flag ? ' (early re-buy)' : '' ) ] = c1904_naira( $e->amount );
		}
	}
	$rows['Total']     = c1904_naira( $total );
	$rows['Date']      = mysql2date( 'D j M Y', $first->spent_on . ' 12:00:00' );
	$rows['Logged by'] = $by ? $by->display_name : '';
	$proof             = '<p style="margin:0 0 24px"><a href="' . esc_url( c1904_private_file_url( 'expense', $first->id ) ) . '" style="color:#1F4FD8;font-weight:700">' . ( 'image' === $first->proof_kind ? 'See the proof photo' : 'Watch the proof video' ) . '</a></p>';
	c1904_send_email(
		$to,
		sprintf( 'Purchases: %d items · %s', count( $ids ), c1904_naira( $total ) ),
		array(
			'title'     => esc_html( c1904_naira( $total ) ) . ' spent on ' . count( $ids ) . ' item' . ( 1 === count( $ids ) ? '' : 's' ) . '.',
			'eyebrow'   => '1904 Expenses',
			'tone'      => 'coral',
			'preheader' => ( $by ? $by->display_name : 'A staff member' ) . ' logged ' . count( $ids ) . ' purchases.',
			'intro'     => '<p style="margin:0">' . esc_html( $by ? $by->display_name : 'A staff member' ) . ' logged today\'s purchases with one proof.</p>',
			'body'      => c1904_email_rows( $rows ) . $proof,
			'cta'       => array( 'See all expenses', c1904_staff_url( '/?tab=expenses' ) ),
		)
	);
}

function c1904_staff_screen_exp_day() {
	$sides = c1904_expense_sides();
	$items = function_exists( 'c1904_exp_items' ) && get_site_option( 'c1904_exp3_db' ) ? c1904_exp_items() : array();
	$data  = array();
	$by    = array();
	foreach ( $items as $it ) {
		$st                 = c1904_exp_item_stats( $it->id );
		$by[ $it->grp ][]   = $it;
		$data[ $it->id ]    = array(
			'n'    => $it->name,
			'u'    => $it->unit,
			'uom'  => $it->uom,
			'k'    => $it->kind,
			'gap'  => (int) $it->gap_days,
			'last' => $st['last'],
			'ago'  => $st['last_date'] ? (int) floor( ( strtotime( c1904_today() ) - strtotime( $st['last_date'] ) ) / DAY_IN_SECONDS ) : null,
		);
	}
	$plain = c1904_expday_plain_categories();
	$sel   = '<select name="l_item[]" data-l-item><option value="">What did you buy?</option>';
	foreach ( $by as $g => $list ) {
		$sel .= '<optgroup label="' . esc_attr( $g ) . '">';
		foreach ( $list as $it ) {
			$sel .= '<option value="i:' . (int) $it->id . '">' . esc_html( $it->name ) . '</option>';
		}
		$sel .= '</optgroup>';
	}
	$sel .= '<optgroup label="Something else">';
	foreach ( $plain as $c ) {
		$sel .= '<option value="c:' . esc_attr( $c ) . '">' . esc_html( $c ) . '</option>';
	}
	$sel .= '<option value="c:Other">Other (type it)</option></optgroup></select>';
	?>
	<form method="post" enctype="multipart/form-data" class="ui-form ui-log ui-expform ui-basket" autocomplete="off" data-day data-busy>
		<?php echo c1904_s_nonce( 'log_day' ); // phpcs:ignore ?>
		<script type="application/json" data-day-items><?php echo wp_json_encode( $data ); ?></script>
		<template data-day-row>
			<div class="ui-dayline" data-line>
				<div class="ui-dayline__top">
					<?php echo $sel; // phpcs:ignore ?>
					<button type="button" class="ui-dayline__x" data-l-del aria-label="Remove this line"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button>
				</div>
				<input type="text" name="l_name[]" data-l-name placeholder="What was it for?" autocapitalize="sentences" hidden>
				<div class="ui-dayline__nums">
					<label class="ui-field"><span data-l-qlabel>How many</span><input type="text" name="l_qty[]" inputmode="decimal" placeholder="0" data-l-qty></label>
					<label class="ui-field"><span>Amount</span><span class="ui-money"><i>₦</i><input type="text" name="l_amt[]" inputmode="numeric" placeholder="0" data-l-amt></span></label>
				</div>
				<p class="ui-fine ui-dayline__note" data-l-note hidden></p>
			</div>
		</template>

		<section class="ui-step">
			<h3><span>1</span>Which side, and which day?</h3>
			<div class="ui-sidepick" role="radiogroup" aria-label="Side of the business">
				<?php foreach ( $sides as $k => $l ) : ?>
					<label class="ui-sidepick__opt ui-side--<?php echo esc_attr( $k ); ?>"><input type="radio" name="unit" value="<?php echo esc_attr( $k ); ?>" required><span><b><?php echo esc_html( $l ); ?></b></span></label>
				<?php endforeach; ?>
			</div>
			<label class="ui-field"><span>Date</span><input type="date" name="spent_on" value="<?php echo esc_attr( c1904_today() ); ?>" max="<?php echo esc_attr( c1904_today() ); ?>" required></label>
		</section>

		<section class="ui-step">
			<h3><span>2</span>What was bought?</h3>
			<div data-day-lines></div>
			<button type="button" class="ui-btn ui-btn--ghost ui-btn--block" data-day-add><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?>Add another item</button>
			<p class="ui-fine">Pick from your list so prices are tracked. Fuel is an item under Running costs. Electricity: use <a class="ui-link" href="<?php echo esc_url( c1904_staff_link( 'expense' ) ); ?>">Add one expense</a>.</p>
		</section>

		<section class="ui-step">
			<h3><span>3</span>Proof for these items</h3>
			<p class="ui-fine">One photo of the receipt, or of everything bought. A short video works too.</p>
			<div class="ui-row2 ui-exp-cams">
				<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" name="proof_photo" accept="image/*" capture="environment" data-day-cam><?php echo c1904_icon( 'camera' ); // phpcs:ignore ?>Take photo</label>
				<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" name="proof_video" accept="video/*" capture="environment" data-day-cam><?php echo c1904_icon( 'video' ); // phpcs:ignore ?>Record video</label>
			</div>
			<label class="ui-upload" data-day-drop>
				<input type="file" name="proof" accept="image/*,video/*" data-day-file>
				<span class="ui-upload__empty"><?php echo c1904_icon( 'image' ); // phpcs:ignore ?><b>Choose from your phone</b><small>A photo or video you already have.</small></span>
				<span class="ui-upload__full" hidden><span class="ui-upload__media" data-day-preview></span><span class="ui-upload__meta"><b data-day-name></b><small data-day-size></small><em>Tap to change</em></span></span>
			</label>
		</section>

		<p class="ui-fine ui-basket-err" role="alert" data-day-err hidden></p>
		<div class="ui-dock" data-dock>
			<div class="ui-dock__sum"><small data-day-count>0 items</small><b data-day-total>₦0</b></div>
			<button class="ui-btn" type="submit">Save purchases</button>
		</div>
	</form>
	<script>
	(function () {
		var form = document.querySelector('[data-day]'); if (!form) return;
		var items = {}; try { items = JSON.parse(form.querySelector('[data-day-items]').textContent) || {}; } catch (e) {}
		var tpl = form.querySelector('[data-day-row]'), box = form.querySelector('[data-day-lines]');
		var sides = <?php echo wp_json_encode( $sides ); ?>;
		function say(m) { var e = form.querySelector('[data-day-err]'); e.textContent = m; e.hidden = false; e.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
		function num(v) { return parseFloat(String(v || '').replace(/[^0-9.]/g, '')) || 0; }
		function naira(n) { n = Number(n) || 0; return '₦' + n.toLocaleString('en-NG', { maximumFractionDigits: n < 100 ? 2 : 0 }); }
		function totals() {
			var t = 0, c = 0;
			box.querySelectorAll('[data-line]').forEach(function (l) { var a = num(l.querySelector('[data-l-amt]').value); if (a) { t += a; c++; } });
			form.querySelector('[data-day-count]').textContent = c + (c === 1 ? ' item' : ' items'); form.querySelector('[data-day-total]').textContent = naira(t);
		}
		function refresh(l) {
			var v = l.querySelector('[data-l-item]').value, it = v.indexOf('i:') === 0 ? items[v.slice(2)] : null;
			var nm = l.querySelector('[data-l-name]'), note = l.querySelector('[data-l-note]'), ql = l.querySelector('[data-l-qlabel]'), qty = l.querySelector('[data-l-qty]');
			var other = v === 'c:Other', plain = v.indexOf('c:') === 0;
			nm.hidden = !(other || plain); nm.placeholder = other ? 'What was it for?' : 'Details (optional)';
			l.querySelector('.ui-dayline__nums .ui-field').hidden = !it;
			ql.textContent = 'How many' + (it && it.uom ? ' (' + it.uom + ')' : '');
			var lines = [];
			if (it) {
				if (sides[it.u]) lines.push('For ' + sides[it.u] + '.');
				if (it.last > 0) lines.push('Last price ' + naira(it.last) + (it.uom ? ' per ' + it.uom : '') + '.');
				var a = num(l.querySelector('[data-l-amt]').value), q = num(qty.value);
				if (a && q) { var p = a / q; lines.push('This time ' + naira(p) + (it.uom ? ' per ' + it.uom : ' each') + (it.last > 0 ? (p > it.last * 1.005 ? ' (higher)' : (p < it.last * 0.995 ? ' (lower)' : ' (same)')) : '') + '.'); }
				if (it.k === 'durable' && it.ago !== null && it.ago < it.gap) lines.push('Heads up: bought ' + it.ago + ' days ago, so this is flagged as an early re-buy.');
			}
			note.hidden = !lines.length; note.textContent = lines.join(' ');
			note.classList.toggle('is-warn', !!(it && it.k === 'durable' && it.ago !== null && it.ago < it.gap));
			qty.required = !!it;
		}
		function add(focus) {
			var l = tpl.content.firstElementChild.cloneNode(true); box.appendChild(l);
			l.querySelector('[data-l-item]').addEventListener('change', function () { refresh(l); if (this.value && this.value.indexOf('i:') === 0) l.querySelector('[data-l-qty]').focus(); });
			l.querySelector('[data-l-qty]').addEventListener('input', function () { refresh(l); });
			var amt = l.querySelector('[data-l-amt]');
			amt.addEventListener('input', function () { var d = amt.value.replace(/[^0-9]/g, ''); amt.value = d ? Number(d).toLocaleString('en-NG') : ''; refresh(l); totals(); });
			l.querySelector('[data-l-del]').addEventListener('click', function () { if (box.children.length > 1) { l.remove(); } else { l.querySelectorAll('input').forEach(function (i) { i.value = ''; }); l.querySelector('select').value = ''; refresh(l); } totals(); });
			refresh(l);
			if (focus) l.scrollIntoView({ block: 'center', behavior: 'smooth' });
		}
		for (var i = 0; i < 3; i++) add(false);
		form.querySelector('[data-day-add]').addEventListener('click', function () { add(true); });
		/* Proof */
		var fileIn = form.querySelector('[data-day-file]'), cams = [].slice.call(form.querySelectorAll('[data-day-cam]')), drop = form.querySelector('[data-day-drop]'), prev = form.querySelector('[data-day-preview]');
		function mb(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
		function show(f) {
			var url = URL.createObjectURL(f), vid = /^video\//.test(f.type);
			prev.innerHTML = vid ? '<video muted playsinline preload="metadata" src="' + url + '#t=0.1"></video>' : '<img alt="" src="' + url + '">';
			form.querySelector('[data-day-name]').textContent = vid ? 'Video added' : 'Photo added'; form.querySelector('[data-day-size]').textContent = mb(f.size);
			drop.querySelector('.ui-upload__empty').hidden = true; drop.querySelector('.ui-upload__full').hidden = false; drop.classList.add('is-full');
		}
		function shrink(f) {
			return new Promise(function (ok) {
				if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 1200000 || !window.DataTransfer) return ok(f);
				var img = new Image(), url = URL.createObjectURL(f);
				img.onload = function () {
					var k = Math.min(1, 2000 / Math.max(img.naturalWidth, img.naturalHeight)), cv = document.createElement('canvas');
					cv.width = Math.round(img.naturalWidth * k); cv.height = Math.round(img.naturalHeight * k);
					cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(url);
					cv.toBlob(function (b) { ok(b && b.size < f.size ? new File([b], 'proof.jpg', { type: 'image/jpeg' }) : f); }, 'image/jpeg', 0.82);
				};
				img.onerror = function () { ok(f); }; img.src = url;
			});
		}
		function put(f) { try { var dt = new DataTransfer(); dt.items.add(f); fileIn.files = dt.files; return true; } catch (x) { return false; } }
		function big(f, input) { var vid = /^video\//.test(f.type); if (f.size <= (vid ? 100 : 20) * 1048576) return false; say(vid ? 'That video is over 100 MB. Record a shorter clip or take a photo.' : 'That photo is over 20 MB.'); input.value = ''; return true; }
		fileIn.addEventListener('change', function () { var f = fileIn.files && fileIn.files[0]; if (!f || big(f, fileIn)) return; cams.forEach(function (c) { c.value = ''; }); shrink(f).then(function (g) { if (g !== f && !put(g)) g = f; show(g); }); });
		cams.forEach(function (cam) { cam.addEventListener('change', function () {
			var f = cam.files && cam.files[0]; if (!f || big(f, cam)) return;
			cams.forEach(function (c) { if (c !== cam) c.value = ''; });
			shrink(f).then(function (g) { if (put(g)) { cam.value = ''; } else { fileIn.value = ''; g = f; } show(g); });
		}); });
		form.addEventListener('submit', function (e) {
			var has = function (i) { return i.files && i.files.length; };
			var n = 0; box.querySelectorAll('[data-line]').forEach(function (l) { if (num(l.querySelector('[data-l-amt]').value)) n++; });
			if (!n) { e.preventDefault(); say('Add at least one item with an amount.'); return; }
			if (!has(fileIn) && !cams.some(has)) { e.preventDefault(); say('Add a photo or video as proof.'); drop.scrollIntoView({ block: 'center' }); }
		});
	})();
	</script>
	<?php
}
