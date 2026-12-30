<?php
/**
 * The 1904 Cafe app: its own frame (left rail on tablets and computers, tab bar on phones).
 * Same logins, roles and wallet as the car wash app.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$s    = c1904_shell();
$me   = wp_get_current_user();
$nav  = $s['nav'];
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
<body class="ui cafe-app cafe-screen-<?php echo esc_attr( $s['screen'] ); ?>">
<div class="cx">
	<aside class="cx-rail">
		<a class="cx-brand" href="<?php echo esc_url( c1904_staff_link( current_user_can( 'c1904_manage' ) ? 'cafe_dash' : 'cafe' ) ); ?>">
			<img src="<?php echo esc_url( C1904_URL . 'assets/icon-cafe-192.png' ); ?>" alt="" width="40" height="40">
			<span><b>1904 Cafe</b><small>Ifako-Ijaiye</small></span>
		</a>
		<nav class="cx-nav" aria-label="Cafe">
			<?php foreach ( $nav as $k => $n ) : ?>
				<a class="cx-nav__item<?php echo $k === $s['tab'] ? ' is-active' : ''; ?>" href="<?php echo esc_url( c1904_staff_link( $k ) ); ?>" <?php echo $k === $s['tab'] ? 'aria-current="page"' : ''; ?>><?php echo c1904_icon( $n[1] ); // phpcs:ignore ?><span><?php echo esc_html( $n[0] ); ?></span></a>
			<?php endforeach; ?>
		</nav>
		<div class="cx-rail__foot">
			<div class="cx-me"><?php echo c1904_avatar( $me ); // phpcs:ignore ?><span><b><?php echo esc_html( c1904_first_name( $me ) ); ?></b><small><?php echo esc_html( c1904_role_label( $me ) ); ?></small></span></div>
			<?php if ( c1904_multi_unit() ) : ?>
			<a class="cx-foot" href="<?php echo esc_url( c1904_staff_link( 'dashboard' ) ); ?>"><?php echo c1904_icon( 'car' ); // phpcs:ignore ?><span>Go to Car Wash</span></a>
			<?php endif; ?>
			<a class="cx-foot" href="<?php echo esc_url( wp_logout_url( home_url( '/?app=cafe' ) ) ); ?>"><?php echo c1904_icon( 'logout' ); // phpcs:ignore ?><span>Log out</span></a>
		</div>
	</aside>
	<div class="cx-body">
		<header class="cx-top">
			<?php if ( $s['back'] ) : ?><a class="ui-top__back" href="<?php echo esc_url( $s['back'] ); ?>" aria-label="Back"><?php echo c1904_icon( 'back' ); // phpcs:ignore ?></a><?php endif; ?>
			<h1><?php echo esc_html( $s['title'] ); ?></h1>
			<?php if ( function_exists( 'c1904_mb_top_button' ) ) { c1904_mb_top_button(); } // One tap: the member code goes on the customer screen. ?>
			<span class="cx-top__meta"><b data-clock><?php echo esc_html( current_time( 'H:i' ) ); ?></b><small><?php echo esc_html( current_time( 'D j M' ) ); ?></small></span>
			<?php echo c1904_theme_toggle(); // phpcs:ignore ?>
			<?php if ( c1904_multi_unit() ) : ?><a class="cx-top__car" href="<?php echo esc_url( c1904_staff_link( 'hub' ) ); ?>" aria-label="Overview"><?php echo c1904_icon( 'home' ); // phpcs:ignore ?></a><?php endif; ?>
		</header>
		<?php echo c1904_toast(); // phpcs:ignore ?>
		<main class="ui-main cx-main" id="main"><?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- screens escape their own output. ?></main>
	</div>
	<nav class="cx-tabs cx-tabs--n<?php echo (int) count( $nav ); ?>" aria-label="Cafe">
		<?php foreach ( $nav as $k => $n ) : ?>
			<a class="cx-tabs__item<?php echo $k === $s['tab'] ? ' is-active' : ''; ?>" href="<?php echo esc_url( c1904_staff_link( $k ) ); ?>"><?php echo c1904_icon( $n[1] ); // phpcs:ignore ?><span><?php echo esc_html( $n[0] ); ?></span></a>
		<?php endforeach; ?>
	</nav>
</div>
<div class="ui-sheet" data-sheet hidden>
	<div class="ui-sheet__scrim" data-sheet-close></div>
	<div class="ui-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="ui-sheet-title">
		<div class="ui-sheet__head"><b id="ui-sheet-title" data-sheet-title></b><button type="button" class="ui-iconbtn" data-sheet-close aria-label="Close"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button></div>
		<div class="ui-sheet__search"><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><input type="search" data-sheet-search placeholder="Search" autocomplete="off"></div>
		<div class="ui-sheet__list" data-sheet-list></div>
	</div>
</div>
<?php wp_footer(); ?>
</body>
</html>
