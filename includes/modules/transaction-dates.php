<?php
if (!defined('ABSPATH')) exit;

function tx1904_day($value){
    if(!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)) return '';
    [$y,$m,$d]=array_map('intval',explode('-',$value));
    return checkdate($m,$d,$y) && $value<=c1904_today() ? $value : '';
}
function tx1904_presets(){
    $ranges=c1904_fin_ranges();
    $y=(new DateTimeImmutable(c1904_today(),wp_timezone()))->modify('-1 day')->format('Y-m-d');
    return ['today'=>$ranges['today'],'yesterday'=>['Yesterday',$y,$y],'week'=>$ranges['week'],'month'=>$ranges['month']];
}
function tx1904_params($tab){
    $args=[];
    $keys=$tab==='expenses'?['side','cat']:($tab==='fin_today'?['u','ch','q']:[]);
    foreach($keys as $k) if(isset($_GET[$k]) && is_string($_GET[$k])) $args[$k]=sanitize_text_field(wp_unslash($_GET[$k]));
    return $args;
}
function tx1904_bar($tab){
    $ranges=tx1904_presets();
    $pair=in_array($tab,['reports','cafe_sales'],true);
    $key=sanitize_key($_GET['range']??($tab==='expenses' && !c1904_hr_only()?'month':'today'));
    if($pair){
        $from=$_GET['from']??($tab==='reports'?$ranges['month'][1]:c1904_today());
        $to=$_GET['to']??c1904_today();
        $key='';
        foreach($ranges as $id=>$r) if($from===$r[1] && $to===$r[2]){$key=$id;break;}
        $hint=sanitize_key($_GET['period']??'');
        if(isset($ranges[$hint]) && $ranges[$hint][1]===$from && $ranges[$hint][2]===$to) $key=$hint;
    }elseif(isset($ranges[$key])){
        [, $from,$to]=$ranges[$key];
    }elseif($key==='custom'){
        $from=$_GET['from']??'';$to=$_GET['to']??'';
    }else{
        $from=$to=tx1904_day($key);
    }
    $date=$from===$to?tx1904_day($from):'';
    if(!$pair && $date && !isset($ranges[$key])) $key=$date===c1904_today()?'today':($date===$ranges['yesterday'][1]?'yesterday':'');
    $args=tx1904_params($tab);
    $html='<div class="ui-hscroll ui-ranges tx1904" aria-label="Transaction dates" style="flex-wrap:wrap;align-items:center;gap:8px">';
    foreach($ranges as $id=>[$label,$start,$end]){
        $params=$pair?['from'=>$start,'to'=>$end,'period'=>$id]:['range'=>$id];
        if(!$pair && $id==='yesterday') $params=$tab==='fin_today'?['range'=>'custom','from'=>$start,'to'=>$start]:['range'=>$start];
        $active=$key===$id;
        $html.='<a class="ui-chip'.($active?' is-on':'').'" '.($active?'aria-current="true"':'').' href="'.esc_url(c1904_staff_link($tab,$args+$params)).'">'.$label.'</a>';
    }
    if($tab==='expenses') $html.='<a class="ui-chip'.($key==='all'?' is-on':'').'" href="'.esc_url(c1904_staff_link($tab,$args+['range'=>'all'])).'">All time</a>';
    if($tab==='fin_today' && empty($args['ch'])) $args['ch']='ALL';
    $form='<form method="get" class="tx-pick" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0">';
    foreach(['tab'=>$tab]+$args as $k=>$v) $form.='<input type="hidden" name="'.$k.'" value="'.esc_attr($v).'">';
    if($tab==='fin_today') $form.='<input type="hidden" name="range" value="custom">';
    if($pair || $tab==='fin_today') $form.='<input type="hidden" name="to" value="'.esc_attr($date).'">';
    return $html.$form.'<label class="ui-chip" style="display:inline-flex;align-items:center;gap:8px;cursor:pointer">Pick a day<input type="date" required name="'.($pair || $tab==='fin_today'?'from':'range').'" value="'.esc_attr($date).'" max="'.esc_attr(c1904_today()).'" style="color:inherit;background:transparent;font:inherit;border:0;max-width:145px;cursor:pointer"></label><button class="ui-btn ui-btn--sm">Show</button></form></div>';
}
function tx1904_html($html,$tab,$body=null){
    if($body!==null) $html=preg_replace_callback('~(<main [^>]*id="main"[^>]*>).*?</main>~s',fn($m)=>$m[1].$body.'</main>',$html,1);
    if($tab!=='daily'){
        $html=preg_replace_callback('~<div class="ui-hscroll ui-ranges"[^>]*>(?:(?!</div>).)*?>Today</a>.*?</div>~s',fn()=>tx1904_bar($tab),$html,1);
    }
    return str_replace('</body>', '<script>
    document.querySelectorAll(".tx-pick, .ui-daterange").forEach(form=>{
        if(!form.classList.contains("tx-pick")&&!form.querySelector("input[name=d]"))return;
        const date=form.querySelector("input[type=date]");
        if(!date)return;
        const sync=()=>{if(form.elements.to)form.elements.to.value=date.value};
        form.addEventListener("submit",sync);
        date.addEventListener("change",()=>{if(date.value && date.validity.valid){sync();form.requestSubmit?form.requestSubmit():form.submit()}});
        if(date.showPicker)date.addEventListener("click",()=>{try{date.showPicker()}catch{}});
        if(form.requestSubmit && form.classList.contains("tx-pick"))form.querySelector("button").hidden=true;
    });
    </script></body>',$html);
}
function tx1904_exp_ranges($day){
    return [$day=>[mysql2date('j M Y',$day),$day,$day]]+c1904_expense_ranges();
}
function tx1904_expenses($day) {
	if ( function_exists( 'c1904_rq_route' ) && c1904_rq_route() ) {
		return; // Requisitions and stock draw their own screens (requisitions.php).
	}
	$ranges = tx1904_exp_ranges($day);
	$def    = function_exists( 'c1904_hr_only' ) && c1904_hr_only() ? 'today' : 'month';
	$key    = sanitize_key( $_GET['range'] ?? $def );
	$key    = isset( $ranges[ $key ] ) ? $key : $def;
	$cat    = sanitize_text_field( wp_unslash( $_GET['cat'] ?? '' ) );
	$range  = $ranges[ $key ];
	$sides  = c1904_expense_sides();
	$side   = sanitize_key( $_GET['side'] ?? '' );
	$side   = isset( $sides[ $side ] ) ? $side : '';
	$rows   = c1904_expenses_between( $range[1], $range[2] );
	$ok_all = array_filter( $rows, fn( $e ) => 'OK' === $e->status );
	if ( $side ) {
		$rows = array_filter( $rows, fn( $e ) => ( $e->unit ?? 'carwash' ) === $side );
	}
	$ok = array_filter( $rows, fn( $e ) => 'OK' === $e->status );

	c1904_expense_head();

	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( $ranges as $k => $r ) {
		echo '<a class="ui-chip ' . ( $k === $key ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $k, 'side' => $side ) ) ) . '">' . esc_html( $r[0] ) . '</a>';
	}
	echo '</div>';

	// By side: Car Wash, Cafe and Both (shared) are kept apart, never split.
	$sum = array( 'carwash' => 0, 'cafe' => 0, 'both' => 0 );
	foreach ( $ok_all as $e ) {
		$u         = $e->unit ?? 'carwash';
		$sum[ $u ] = ( $sum[ $u ] ?? 0 ) + (float) $e->amount;
	}
	echo '<div class="ui-sidekpis">';
	foreach ( $sides as $k => $l ) {
		echo '<a class="ui-sidekpi ui-side--' . esc_attr( $k ) . ( $side === $k ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $side === $k ? '' : $k ) ) ) . '"><span>' . esc_html( $l ) . '</span><b>' . esc_html( c1904_naira( $sum[ $k ] ) ) . '</b></a>';
	}
	echo '</div>';

	if ( function_exists( 'c1904_exp_price_movers' ) ) {
		if ( c1904_can_expenses() ) {
			c1904_exp_price_movers();
		}
	}

	if ( function_exists( 'c1904_exp_fuel_panel' ) ) {
		c1904_exp_fuel_panel( $ok_all, $key, $side, $cat ); // Fuel for Car Wash and Cafe (expense-extras.php).
	}

	// By category.
	$by = array();
	foreach ( $ok as $e ) {
		$by[ $e->category ] = array( ( $by[ $e->category ][0] ?? 0 ) + 1, ( $by[ $e->category ][1] ?? 0 ) + (float) $e->amount, ( $by[ $e->category ][2] ?? 0 ) + (float) $e->litres );
	}
	uasort( $by, fn( $a, $b ) => $b[1] <=> $a[1] );
	$total = array_sum( array_column( $by, 1 ) );
	$max   = $by ? max( array_column( $by, 1 ) ) : 1;
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( $range[0] ) . ': ' . esc_html( c1904_naira( $total ) ) . '</h3></div><div class="ui-card ui-bars ui-bars--spend">';
	if ( ! $by ) {
		echo '<p class="ui-fine">No expenses in this period.</p>';
	}
	foreach ( $by as $name => $t ) {
		$extra = c1904_expense_qty_text( (object) array( 'category' => $name, 'litres' => $t[2] ) );
		$extra = $extra ? ' · ' . $extra : '';
		$on    = strtolower( $cat ) === strtolower( $name );
		echo '<a class="ui-bar' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $side, 'cat' => $on ? '' : $name ) ) . '#list' ) . '"><span>' . esc_html( $name ) . ' <small>× ' . (int) $t[0] . esc_html( $extra ) . '</small></span><b>' . esc_html( c1904_naira( $t[1] ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $t[1] / max( 1, $max ) * 100 ) ) ) . '%"></i></a>';
	}
	echo '</div></section>';

	if ( $cat ) {
		$rows = array_filter( $rows, fn( $e ) => strtolower( $e->category ) === strtolower( $cat ) );
	}
	echo '<section class="ui-sec" id="list"><div class="ui-sec__head"><h3>' . esc_html( $cat ? $cat : 'All expenses' ) . '</h3>';
	if ( $cat ) {
		echo '<a class="ui-link" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $side ) ) . '#list' ) . '">Show all</a>';
	}
	echo '</div>';
	c1904_expense_cards( $rows );
	echo '</section>';
	if ( $rows ) {
		echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( add_query_arg( array( 'c1904_exp_csv' => 1, 'range' => $key, 'side' => $side, '_c1904' => wp_create_nonce( 'c1904_exp_csv' ) ), home_url( '/' ) ) ) . '">' . c1904_icon( 'download' ) . 'Download for Excel (CSV)</a>'; // phpcs:ignore
	}
}

function tx1904_exp_csv( $key ) {
	$ranges = tx1904_exp_ranges($key);
	$r      = $ranges[ $key ] ?? $ranges['month'];
	$rows   = c1904_expenses_between( $r[1], $r[2] );
	$sd     = sanitize_key( $_GET['side'] ?? '' );
	if ( isset( c1904_expense_sides()[ $sd ] ) ) {
		$rows = array_filter( $rows, fn( $e ) => ( $e->unit ?? 'carwash' ) === $sd );
	}
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="1904-expenses-' . sanitize_title( $r[0] ) . '-' . c1904_today() . '.csv"' );
	$f = fopen( 'php://output', 'w' );
	fwrite( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'Date', 'Side', 'Category', 'What was bought', 'Quantity', 'Litres', 'Units', 'Amount (NGN)', 'Note', 'Logged by', 'Logged at', 'Proof', 'Status', 'Void reason', 'Receipt group' ) );
	foreach ( $rows as $e ) {
		$by = get_userdata( $e->recorded_by );
		fputcsv( $f, c1904_csv_safe( array( $e->spent_on, c1904_expense_side_label( $e ), $e->category, $e->item, $e->quantity, (float) $e->litres > 0 && c1904_is_fuel( $e->category ) ? (float) $e->litres : '', (float) $e->litres > 0 && 'electricity' === strtolower( $e->category ) ? (float) $e->litres : '', $e->amount, $e->note, $by ? $by->display_name : '', $e->created_at, $e->proof_file ? c1904_private_file_url( 'expense', $e->id ) : '', $e->status, $e->void_reason, $e->batch ?? '' ) ) );
	}
	fclose( $f );
	exit;
}

function tx1904_pnl($day) {
	
	list( $k, $l, $f, $t ) = [$day,mysql2date('j M Y',$day),$day,$day];
	$p                  = c1904_fin_pnl( $f, $t );
	$m                  = $p['money'];
	echo c1904_fin_range_chips( 'fin_pnl', $k ); // phpcs:ignore
	$neg = $p['net'] < 0;
	echo '<div class="ui-stats fin-stats"><div class="ui-stat ui-stat--hero"><span>Net profit, ' . esc_html( strtolower( $l ) ) . '</span><b>' . esc_html( ( $neg ? '-' : '' ) . c1904_naira( abs( $p['net'] ) ) ) . '</b><small>' . esc_html( $f === $t ? mysql2date( 'j M Y', $f ) : mysql2date( 'j M', $f ) . ' to ' . mysql2date( 'j M Y', $t ) ) . '</small></div>'; // phpcs:ignore
	echo c1904_stat_tile( 'Money in', $m['total'], 'Both businesses' ); // phpcs:ignore
	echo c1904_stat_tile( 'Money out', $p['washer'] + $p['expenses'], 'Washer pay and expenses' ); // phpcs:ignore
	echo '</div><div class="fin-grid">';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Car Wash</h3></div><div class="ui-card fin-pnl">';
	echo c1904_fin_row( 'Takings', $m['carwash']['total'], $m['carwash']['count'] . ' cars' ); // phpcs:ignore
	echo c1904_fin_row( 'Washer pay (40%)', -$p['washer'], 'Washes with a washer named' ); // phpcs:ignore
	echo c1904_fin_row( 'After washers', $p['cw_after'], '', 'is-total' ); // phpcs:ignore
	echo '</div></section>';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Cafe</h3></div><div class="ui-card fin-pnl">';
	echo c1904_fin_row( 'Takings', $m['cafe']['total'], $m['cafe']['count'] . ' orders' ); // phpcs:ignore
	echo '<div class="fin-note">Ingredient costs are not recorded yet, so cafe profit shows takings only.</div>';
	echo '</div></section></div>';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Expenses</h3></div><div class="ui-card fin-pnl">';
	if ( ! $p['exp_by'] ) {
		echo '<div class="fin-note">No expenses in this period.</div>';
	}
	foreach ( $p['exp_by'] as $cat => $a ) {
		echo c1904_fin_row( $cat, -$a ); // phpcs:ignore
	}
	echo c1904_fin_row( 'Total expenses', -$p['expenses'], '', 'is-total' ); // phpcs:ignore
	echo '</div></section>';
	echo '<section class="ui-sec"><div class="ui-card fin-pnl">' . c1904_fin_row( 'Net profit', $p['net'], 'After washer pay and all expenses', 'is-total is-net' ) . '</div></section>'; // phpcs:ignore
	echo '<p class="ui-fine">Expenses are not split by business yet, so they are taken off the total. Washer pay follows the weekly 40% rule.</p>';
}

add_action('init',function(){
    if(!function_exists("c1904_is_staff_site") || !isset($_GET['c1904_exp_csv']) || !c1904_is_staff_site() || !c1904_can_expenses()) return;
    $day=tx1904_day($_GET['range']??'');
    if($day && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_c1904']??'')),'c1904_exp_csv')) tx1904_exp_csv($day);
},8);
add_filter('template_include',function($file){
    if(!function_exists('c1904_is_staff_site') || !c1904_is_staff_site() || !c1904_is_staff()) return $file;
    $render=c1904_shell()['render']??'';
    foreach(['reports','cafe_sales','fin_today','fin_pnl','expenses','daily'] as $tab){
        if($render!=='c1904_staff_screen_'.$tab || ($tab==='expenses' && !empty($_GET['rq']))) continue;
        $day=tx1904_day($_GET['range']??'');
        $body=null;
        if($day && in_array($tab,['expenses','fin_pnl'],true)){
            // Use the matching staff layout once. Fall back to the core layout on any plugin layout update.
            if($file===C1904_DIR.'templates/shell.php' && hash_file('sha256',$file)==='fa3caa010e881c9098d6be54cdeb1bc955e204f1388f870ebd17c87618062774'){
                if($tab==='fin_pnl')c1904_fin_audit_view('fin_pnl');
                ob_start(fn($html)=>tx1904_html($html,$tab));
                tx1904_day_layout($tab,$day);
                exit;
            }
            ob_start();
            if($tab==='expenses') tx1904_expenses($day); else tx1904_pnl($day);
            $body=ob_get_clean();
        }
        ob_start(fn($html)=>tx1904_html($html,$tab,$body));
        break;
    }
    return $file;
},999);

function tx1904_day_layout($tab,$day){
$s     = c1904_shell();
$staff = $s['staff'];
$bare  = empty( $s['nav'] );
$side  = $staff ? '' : ( $s['side'] ?? '' );
ob_start();
if($tab==='expenses') tx1904_expenses($day); else tx1904_pnl($day);
$body = ob_get_clean();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php wp_head(); ?>
</head>
<body class="ui <?php echo $staff ? 'ui--staff' : 'ui--app'; ?> <?php echo $bare ? 'ui--bare' : ''; ?> ui-screen-<?php echo esc_attr( $s['screen'] ); ?><?php echo $side ? ' ui-side-' . esc_attr( $side ) : ''; ?>">
<div class="ui-app">
	<?php if ( ! $bare ) : ?>
		<?php
		if ( $staff ) {
			$today_ok = array_filter( c1904_washes_between( c1904_today(), c1904_today() ), fn( $w ) => 'OK' === $w->status );
			$facts    = array(
				array( count( $today_ok ), 'washes today' ),
				array( c1904_naira( array_sum( array_map( fn( $w ) => (int) $w->amount, $today_ok ) ) ), 'taken today' ),
			);
			$line     = 'Premium Car <em>Care.</em>';
		} else {
			if ( 'cafe' === $side && ! is_user_logged_in() ) {
				$facts = array(
					array( 'Open daily', c1904_cafe_hours() ),
					array( 'Pickup', 'or delivery' ),
				);
				$line  = 'Order. Sit. <em>Sip.</em>';
			} elseif ( 'cafe' === $side ) {
				$facts = array(
					array( c1904_naira( c1904_wallet_balance( get_current_user_id() ) ), 'in your wallet' ),
					array( c1904_customer_code( get_current_user_id() ), 'your customer ID' ),
				);
				$line  = 'Order. Sit. <em>Sip.</em>';
			} else {
				$next  = c1904_upcoming_bookings( get_current_user_id() );
				$next  = $next ? reset( $next ) : null;
				$facts = array(
					array( c1904_naira( c1904_wallet_balance( get_current_user_id() ) ), 'in your wallet' ),
					array( $next ? ( c1904_today() === $next->booking_date ? 'Today' : mysql2date( 'D j M', $next->booking_date ) ) : 'None yet', 'next wash' ),
				);
				$line  = 'Book. Drive in. <em>Shine.</em>';
			}
		}
		?>
		<?php if ( ! $staff && 'cafe' === $side && function_exists( 'c1904_cafe_hero' ) ) : ?>
			<?php c1904_cafe_hero( $s, $facts ); // Desktop: the warm cafe banner replaces the car wash scene (app-sides.php). ?>
		<?php else : ?>
		<aside class="ui-scene <?php echo $staff ? '' : 'ui-scene--app'; ?>" aria-hidden="true">
			<i class="ui-scene__glow ui-scene__glow--a"></i><i class="ui-scene__glow ui-scene__glow--b"></i>
			<div class="ui-scene__grid"></div>
			<div class="ui-scene__drops"><?php echo str_repeat( '<i></i>', 7 ); // phpcs:ignore ?></div>
			<div class="ui-scene__bubbles" data-scene-bubbles></div>
			<div class="ui-scene__inner">
				<p class="ui-scene__kicker"><?php echo esc_html( ( $staff ? '1904 Car Wash' : c1904_side_name( $side ) ) . ' · Ifako-Ijaiye' ); ?></p>
				<div class="ui-scene__mid">
					<b class="ui-scene__clock" data-clock><?php echo esc_html( current_time( 'H:i' ) ); ?></b>
					<p class="ui-scene__date"><?php echo esc_html( current_time( 'l j F' ) ); ?></p>
				</div>
				<div class="ui-scene__foot">
					<p class="ui-scene__line"><?php echo $line; // phpcs:ignore -- fixed markup above. ?></p>
					<div class="ui-scene__today">
						<?php foreach ( $facts as $f ) : ?>
							<span><b><?php echo esc_html( $f[0] ); ?></b><small><?php echo esc_html( $f[1] ); ?></small></span>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</aside>
		<?php endif; ?>
	<?php else : ?>
		<aside class="ui-scene ui-scene--backdrop<?php echo $staff ? '' : ' ui-scene--app'; ?>" aria-hidden="true">
			<i class="ui-scene__glow ui-scene__glow--a"></i><i class="ui-scene__glow ui-scene__glow--b"></i>
			<div class="ui-scene__grid"></div>
			<div class="ui-scene__drops"><?php echo str_repeat( '<i></i>', 7 ); // phpcs:ignore ?></div>
			<div class="ui-scene__bubbles" data-scene-bubbles></div>
		</aside>
	<?php endif; ?>
	<?php if ( ! $bare ) : ?>
		<nav class="ui-tabbar ui-tabbar--n<?php echo (int) count( $s['nav'] ); ?>" aria-label="Main">
			<a class="ui-tabbar__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( C1904_URL . 'assets/icon-192.png' ); ?>" alt="" width="36" height="36"><span><?php echo esc_html( $staff ? '1904 Staff' : c1904_side_name( $side ) ); ?></span></a>
			<?php foreach ( $s['nav'] as $k => $n ) : ?>
				<?php
				$on   = isset( $n[3] ) ? (bool) $n[3] : ( $k === $s['tab'] && ! ( 'expenses' === $k && function_exists( 'c1904_rq_stock_on' ) && c1904_rq_stock_on() ) );
				$href = ! empty( $n[2] ) ? $n[2] : ( $staff ? c1904_staff_link( $k ) : c1904_app_link( $k ) );
				?>
				<a class="ui-tabbar__item <?php echo $on ? 'is-active' : ''; ?> <?php echo ( $staff && 'log' === $k ) ? 'is-primary' : ''; ?>" href="<?php echo esc_url( $href ); ?>" <?php echo $on ? 'aria-current="page"' : ''; ?>>
					<?php echo c1904_icon( $n[1] ); // phpcs:ignore ?><span><?php echo esc_html( $n[0] ); ?></span>
				</a>
			<?php endforeach; ?>
			<?php if ( ! $staff && 'cafe' === $side ) : ?>
				<button type="button" class="ui-themebtn cf-theme cf-theme--bar" data-theme-toggle role="switch" aria-checked="false" aria-label="Dark mode" title="Light or dark (follows your device until you choose)"><?php echo c1904_icon( 'sun' ) . c1904_icon( 'moon' ); // phpcs:ignore ?></button>
			<?php endif; ?>
			<?php if ( ! $staff ) : ?>
				<a class="ui-tabbar__site" href="<?php echo esc_url( c1904_main_url() ); ?>"><?php echo c1904_icon( 'globe' ); // phpcs:ignore ?><span>Main website</span></a>
			<?php endif; ?>
		</nav>
		<header class="ui-top">
			<?php if ( $s['back'] ) : ?>
				<a class="ui-top__back" href="<?php echo esc_url( $s['back'] ); ?>" aria-label="Back"><?php echo c1904_icon( 'back' ); // phpcs:ignore ?></a>
			<?php elseif ( $staff ) : ?>
				<a class="ui-top__back" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="Back" onclick="if(history.length>1){history.back();return false;}"><?php echo c1904_icon( 'back' ); // phpcs:ignore ?></a>
			<?php endif; ?>
			<h1 class="ui-top__title"><?php echo esc_html( $s['title'] ); ?></h1>
			<?php if ( ! $staff && 'cafe' === $side ) : ?>
				<button type="button" class="ui-themebtn cf-theme cf-theme--top" data-theme-toggle role="switch" aria-checked="false" aria-label="Dark mode" title="Light or dark (follows your device until you choose)"><?php echo c1904_icon( 'sun' ) . c1904_icon( 'moon' ); // phpcs:ignore ?></button>
			<?php endif; ?>
			<?php if ( ! $staff ) : ?>
				<a class="ui-top__site" href="<?php echo esc_url( c1904_main_url() ); ?>"><?php echo c1904_icon( 'globe' ); // phpcs:ignore ?><span>1904solutions.com</span></a>
			<?php endif; ?>
		</header>
	<?php endif; ?>
	<?php echo c1904_toast(); // phpcs:ignore ?>
	<main class="ui-main" id="main">
		<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- screens escape their own output. ?>
	</main>
</div>
<div class="ui-sheet" data-sheet hidden>
	<div class="ui-sheet__scrim" data-sheet-close></div>
	<div class="ui-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="ui-sheet-title">
		<div class="ui-sheet__head"><b id="ui-sheet-title" data-sheet-title></b><button type="button" class="ui-iconbtn" data-sheet-close aria-label="Close"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button></div>
		<div class="ui-sheet__search"><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><input type="search" data-sheet-search placeholder="Search" autocomplete="off"></div>
		<div class="ui-sheet__list" data-sheet-list></div>
	</div>
</div>
<?php
if ( $staff && ! $bare && c1904_is_staff() ) {
	c1904_install_gate();
}
wp_footer();
?>
</body>
</html>
<?php
}
