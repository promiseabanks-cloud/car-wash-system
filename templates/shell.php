<?php
/**
 * Full-screen app shell for the customer app and the staff app.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$s     = c1904_shell();
$staff = $s['staff'];
$bare  = empty( $s['nav'] );
$hub   = ( $staff && ! $bare && function_exists( 'c1904_hub_nav' ) ) ? c1904_hub_nav() : null; // Settings item in the sidebar (settings-hub.php).
if ( $hub ) {
	$ins = array();
	foreach ( $s['nav'] as $nk => $nv ) {
		if ( 'more' === $nk ) {
			$ins['hub_settings'] = $hub;
		}
		$ins[ $nk ] = $nv;
	}
	if ( ! isset( $ins['hub_settings'] ) ) {
		$ins['hub_settings'] = $hub;
	}
	$s['nav'] = $ins;
	if ( $hub[3] ) {
		$s['title'] = 'Settings';
	}
}
$side  = $staff ? '' : ( $s['side'] ?? '' );
ob_start();
call_user_func( $s['render'] );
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
		<nav class="ui-tabbar ui-tabbar--n<?php echo (int) count( $s['nav'] ) - ( $hub ? 1 : 0 ); ?>" aria-label="Main">
			<?php if ( $hub ) : ?><style>@media(max-width:899px){.ui-tabbar__item[href*="view=settings"]{display:none}}</style><?php endif; ?>
			<a class="ui-tabbar__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( C1904_URL . 'assets/icon-192.png' ); ?>" alt="" width="36" height="36"><span><?php echo esc_html( $staff ? '1904 Staff' : c1904_side_name( $side ) ); ?></span></a>
			<?php foreach ( $s['nav'] as $k => $n ) : ?>
				<?php
				$on   = isset( $n[3] ) ? (bool) $n[3] : ( $k === $s['tab'] && ! ( 'expenses' === $k && function_exists( 'c1904_rq_stock_on' ) && c1904_rq_stock_on() ) && ! ( 'more' === $k && $hub && $hub[3] ) );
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
