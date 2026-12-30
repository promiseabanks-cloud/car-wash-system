<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The app and staff sites are full-screen web apps rendered by the plugin, not by the theme:
 * one shell (top bar, screen, bottom tab bar), installable to the home screen.
 */

function c1904_is_shell_site() {
	return c1904_is_app_site() || c1904_is_staff_site();
}

add_filter(
	'template_include',
	function ( $template ) {
		if ( c1904_is_shell_site() && ! is_feed() && ! is_robots() ) {
			status_header( 200 );
			return C1904_DIR . ( c1904_is_staff_site() && ! empty( c1904_shell()['cafe'] ) ? 'templates/cafe-shell.php' : 'templates/shell.php' );
		}
		return $template;
	},
	99
);

// Manifest and service worker are served from the site root so the app's scope is the whole site.
add_action(
	'init',
	function () {
		if ( ! c1904_is_shell_site() ) {
			return;
		}
		if ( isset( $_GET['c1904_manifest'] ) ) {
			$staff = c1904_is_staff_site();
			$cafe  = $staff && 'cafe' === sanitize_key( $_GET['c1904_manifest'] ); // The cafe installs as its own app.
			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			echo wp_json_encode(
				$cafe ? array(
					'id'               => '/?app=cafe',
					'name'             => '1904 Cafe',
					'short_name'       => '1904 Cafe',
					'description'      => 'Counter, menu and sales for 1904 Cafe.',
					'start_url'        => home_url( '/?app=cafe&source=pwa' ),
					'scope'            => home_url( '/' ),
					'display'          => 'standalone',
					'orientation'      => 'any',
					'background_color' => '#F6F3EC',
					'theme_color'      => '#16302A',
					'icons'            => array(
						array( 'src' => C1904_URL . 'assets/icon-cafe-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
						array( 'src' => C1904_URL . 'assets/icon-cafe-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
						array( 'src' => C1904_URL . 'assets/icon-cafe-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
					),
				) : array(
					'name'             => $staff ? '1904 Staff' : '1904 Car Wash',
					'short_name'       => $staff ? '1904 Staff' : '1904',
					'description'      => $staff ? 'Log washes, bookings and wallet top-ups.' : 'Book washes, keep your cars on file and pay from your wallet.',
					'start_url'        => home_url( '/?source=pwa' ),
					'scope'            => home_url( '/' ),
					'display'          => 'standalone',
					'orientation'      => 'portrait',
					'background_color' => $staff ? '#0E1B3D' : '#F5F3EE',
					'theme_color'      => $staff ? '#0E1B3D' : '#1F4FD8',
					'icons'            => array(
						array( 'src' => C1904_URL . 'assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
						array( 'src' => C1904_URL . 'assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
						array( 'src' => C1904_URL . 'assets/icon-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
					),
				),
				JSON_UNESCAPED_SLASHES
			);
			exit;
		}
		if ( isset( $_GET['c1904_sw'] ) ) {
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: /' );
			header( 'Cache-Control: no-cache' );
			readfile( C1904_DIR . 'assets/sw.js' ); // phpcs:ignore
			exit;
		}
	},
	1
);

// The theme's public-site styles and scripts stay off the app screens.
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! c1904_is_shell_site() ) {
			return;
		}
		foreach ( array( wp_styles(), wp_scripts() ) as $deps ) {
			foreach ( $deps->queue as $h ) {
				$src = (string) ( $deps->registered[ $h ]->src ?? '' );
				if ( false !== strpos( $src, '/themes/' ) || 0 === strpos( $h, 't1904' ) || false !== strpos( $h, 'elementor' ) ) {
					$deps->dequeue( $h );
				}
			}
		}
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
		wp_enqueue_style( 'c1904-fonts', C1904_URL . 'assets/fonts/fonts.css', array(), c1904_asset_ver( 'assets/fonts/fonts.css' ) ); // Same two fonts, served from here: no wait on another site.
		wp_enqueue_style( 'c1904-app', C1904_URL . 'assets/app.css', array(), c1904_asset_ver( 'assets/app.css' ) );
		wp_enqueue_script( 'c1904-app', C1904_URL . 'assets/app.js', array(), c1904_asset_ver( 'assets/app.js' ), true );
		wp_add_inline_script( 'c1904-app', c1904_back_js() );
		if ( c1904_is_staff_site() && ! empty( c1904_shell()['cafe'] ) ) {
			wp_enqueue_style( 'c1904-cafe', C1904_URL . 'assets/cafe.css', array( 'c1904-app' ), c1904_asset_ver( 'assets/cafe.css' ) );
			wp_enqueue_style( 'c1904-cafe-app', C1904_URL . 'assets/cafe-app.css', array( 'c1904-cafe' ), c1904_asset_ver( 'assets/cafe-app.css' ) );
			wp_enqueue_script( 'c1904-cafe', C1904_URL . 'assets/cafe.js', array( 'c1904-app' ), c1904_asset_ver( 'assets/cafe.js' ), true );
		}
		wp_localize_script(
			'c1904-app',
			'C1904',
			array(
				'cars'  => c1904_cars_data(),
				'rest'  => esc_url_raw( rest_url( 'c1904/v1/' ) ),
				'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'sw'    => home_url( '/?c1904_sw=1' ),
				'staff' => c1904_is_staff_site() && c1904_is_staff(),
			)
		);
	},
	100
);

add_action(
	'wp_head',
	function () {
		if ( ! c1904_is_shell_site() ) {
			return;
		}
		$staff = c1904_is_staff_site();
		$cafe  = $staff && ! empty( c1904_shell()['cafe'] );
		echo '<meta name="theme-color" content="' . ( $cafe ? '#16302A' : ( $staff ? '#0E1B3D' : '#F5F3EE' ) ) . '">' . "\n";
		// Set the theme before first paint so dark mode never flashes white.
		echo '<script>(function(){var d=document.documentElement,m=window.matchMedia&&matchMedia("(prefers-color-scheme: dark)"),s=' . ( $staff ? 1 : 0 ) . ';function p(){try{return localStorage.getItem("c1904-theme")||"auto"}catch(e){return"auto"}}window.c1904Theme=function(v){if(v){try{v==="auto"?localStorage.removeItem("c1904-theme"):localStorage.setItem("c1904-theme",v)}catch(e){}}var q=p(),t=q==="auto"?(m&&m.matches?"dark":"light"):q;d.setAttribute("data-theme",t);d.setAttribute("data-theme-pref",q);var c=document.querySelector("meta[name=theme-color]");if(c)c.content=t==="dark"?"#0B1220":(s?"' . ( $cafe ? '#16302A' : '#0E1B3D' ) . '":"#F5F3EE");return t};c1904Theme();if(m&&m.addEventListener)m.addEventListener("change",function(){c1904Theme()})})();</script>' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="' . ( $staff ? 'black-translucent' : 'default' ) . '">' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . ( $cafe ? '1904 Cafe' : ( $staff ? '1904 Staff' : '1904' ) ) . '">' . "\n";
		echo '<link rel="manifest" href="' . esc_url( home_url( $cafe ? '/?c1904_manifest=cafe' : '/?c1904_manifest=1' ) ) . '">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( C1904_URL . ( $cafe ? 'assets/icon-cafe-180.png' : 'assets/icon-180.png' ) ) . '">' . "\n";
		echo '<link rel="icon" href="' . esc_url( C1904_URL . ( $cafe ? 'assets/icon-cafe-192.png' : 'assets/icon-192.png' ) ) . '">' . "\n";
	},
	1
);

// The tab bar replaces the admin bar on these screens.
add_filter( 'show_admin_bar', fn( $show ) => c1904_is_shell_site() ? false : $show, 20 );

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( c1904_is_shell_site() ) {
			$s     = c1904_shell();
			$parts = array( 'title' => $s['title'], 'site' => ! empty( $s['cafe'] ) ? '1904 Cafe' : ( c1904_is_staff_site() ? '1904 Staff' : '1904 Car Wash' ) );
		}
		return $parts;
	}
);

/** Works out which screen to show, its title and the tab bar for this request. */
function c1904_shell() {
	static $s = null;
	if ( null !== $s ) {
		return $s;
	}
	$staff  = c1904_is_staff_site();
	$path   = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ), '/' );
	$screen = sanitize_key( $_GET['tab'] ?? '' );
	if ( $staff && '' === $screen && 'cafe' === sanitize_key( $_GET['app'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$screen = 'cafe_front'; // The cafe app's own front door (sorted out below).
	}
	$s      = array( 'staff' => $staff, 'back' => '', 'nav' => array(), 'cafe' => false );

	if ( $staff ) {
		$screens = array(
			'log'       => 'Log a wash',
			'today'     => 'Today',
			'daily'     => 'Daily remark',
			'bookings'  => 'Bookings',
			'customers' => 'Customers',
			'more'      => 'More',
			'reports'   => 'Reports',
			'team'      => 'Staff',
			'washers'   => 'Washers',
			'pay'       => 'Washer pay',
			'settings'  => 'Prices and settings',
				'dashboard' => 'Dashboard',
			'expenses'  => 'Expenses',
			'expense'   => 'Add an expense',
			'exp_items' => 'Items and prices',
			'exp_day'   => 'Log purchases',
			'profile'   => 'Edit profile',
			'report'    => 'Report a concern',
			'concerns'  => 'Staff reports',
			'hub'          => 'Overview',
			'combined'     => 'Calendar',
			'cafe_dash'    => 'Cafe dashboard',
			'cafe_front'   => 'Cafe',
			'cafe'         => 'Cafe counter',
			'cafe_receipt' => 'Receipt',
			'cafe_menu'    => 'Cafe menu',
			'cafe_pay'     => 'Cafe payments',
			'cafe_item'    => 'Menu item',
			'cafe_sales'   => 'Cafe sales',
			'cafe_items'   => 'Items sold',
			'cafe_orders'  => 'Orders today',
			'cafe_members' => 'Members',
			'cafe_chowdeck' => 'Chowdeck orders',
			'cafe_screen'  => 'Customer screen',
			'fin_today'    => 'Finance desk',
			'fin_pnl'      => 'Profit and loss',
			'fin_audit'    => 'Audit trail',
			'fin_payroll'  => 'Payroll',
			'fin_run'      => 'Salary run',
			'fin_profile'  => 'Pay profile',
			'fin_payslip'  => 'Payslip',
			'hr_home'      => 'HR desk',
			'hr_people'    => 'People',
			'hr_review'    => 'Review selfies',
			'hr_spots'     => 'Work hours',
			'hr_log'       => 'Attendance log',
		);
		if ( 'reset' === $screen || ( ! is_user_logged_in() && 'forgot' === $screen ) ) {
			// Password screens work for anyone holding a link, logged in or not.
		} elseif ( ! is_user_logged_in() ) {
			$screen = 'login';
		} elseif ( ! c1904_is_staff() ) {
			$screen = 'denied';
		} else {
			if ( '' === $screen ) {
				$screen = c1904_home_screen(); // Each person starts on their own side (see units.php).
			}
			if ( 'cafe_front' === $screen ) {
				$screen = c1904_in_unit( 'cafe' ) ? ( current_user_can( 'c1904_manage' ) ? 'cafe_dash' : 'cafe' ) : c1904_home_screen();
			}
			$screen = isset( $screens[ $screen ] ) ? $screen : c1904_home_screen();
			$screen = c1904_unit_gate( $screen );

				if ( 'settings' === $screen && ! current_user_can( 'manage_network_options' ) ) {
					$screen = 'more';
				}
			if ( in_array( $screen, array( 'reports', 'team', 'dashboard', 'washers', 'pay', 'combined', 'cafe_dash' ), true ) && ! current_user_can( 'c1904_manage' ) ) {
				$screen = c1904_home_screen();
			}
			if ( in_array( $screen, array( 'expenses', 'expense', 'exp_items', 'exp_day' ), true ) && ! current_user_can( 'c1904_expenses' ) ) {
				$screen = 'more';
			}
			if ( 'concerns' === $screen && ! current_user_can( 'c1904_ceo' ) ) {
				$screen = 'more';
			}
			$screen = c1904_unit_gate( $screen );
			if ( 'cafe_items' === $screen && ! current_user_can( 'c1904_manage' ) && ! current_user_can( 'c1904_finance' ) ) {
				$screen = 'cafe';
			}
			if ( in_array( $screen, array( 'cafe_menu', 'cafe_item', 'cafe_sales', 'cafe_pay' ), true ) && ! current_user_can( 'c1904_manage' ) ) {
				$screen = 'cafe';
			}
			if ( 'cafe_pay' === $screen && ! current_user_can( 'manage_network_options' ) ) {
				$screen = 'cafe_dash';
			}
			if ( 0 === strpos( $screen, 'hr_' ) || c1904_hr_only() ) {
				$s['nav'] = c1904_hr_nav();
			} elseif ( ( 0 === strpos( $screen, 'fin_' ) && ! c1904_is_cashier_only() ) || c1904_finance_only() ) {
				$s['nav'] = c1904_fin_nav();
			} elseif ( c1904_multi_unit() && current_user_can( 'c1904_manage' ) && in_array( $screen, array( 'hub', 'combined', 'more', 'profile', 'team', 'settings', 'report', 'concerns', 'expenses', 'expense', 'exp_items', 'exp_day' ), true ) ) {
				// Screens about the whole business: neither side comes first.
				$s['nav'] = array(
					'hub'       => array( 'Overview', 'home' ),
					'dashboard' => array( 'Car Wash', 'car' ),
					'cafe_dash' => array( 'Cafe', 'cup' ),
					'combined'  => array( 'Calendar', 'calendar', c1904_cal_link( 'both' ) ),
					'expenses'  => array( 'Expenses', 'receipt' ),
					'more'      => array( 'More', 'more' ),
				);
				if ( ! current_user_can( 'c1904_expenses' ) ) {
					unset( $s['nav']['expenses'] );
				}
			} elseif ( 0 === strpos( $screen, 'cafe' ) || ( 'profile' === $screen && ! c1904_in_unit( 'carwash' ) ) ) {
				// The cafe is its own app: its own tabs, no car wash tab bar.
				$s['cafe'] = true;
				$s['nav']  = array();
				foreach ( c1904_cafe_nav() as $k => $n ) {
					$s['nav'][ $k ] = array( $n[0], $n[1] );
				}
			} else {
				$s['nav'] = array(
					'log'       => array( 'Log', 'plus' ),
					'today'     => array( 'Today', 'list' ),
					'dashboard' => array( 'Stats', 'chart' ),
					'bookings'  => array( 'Bookings', 'calendar' ),
					'customers' => array( 'Customers', 'users' ),
					'expenses'  => array( 'Expenses', 'receipt' ),
					'more'      => array( 'More', 'more' ),
				);
				if ( ! current_user_can( 'c1904_manage' ) ) {
					unset( $s['nav']['dashboard'] );
				} else {
					// Managers and up start with how things are going, not with the log.
					$first = array( 'dashboard' => c1904_multi_unit() ? $s['nav']['dashboard'] : array( 'Overview', 'home' ) );
					if ( c1904_multi_unit() ) {
						$first = array( 'hub' => array( 'Overview', 'home' ) ) + $first;
					}
					$s['nav'] = $first + $s['nav'];
				}
				if ( ! c1904_on_floor( 'carwash' ) ) {
					unset( $s['nav']['log'] );
				}
				if ( ! current_user_can( 'c1904_expenses' ) ) {
					unset( $s['nav']['expenses'] );
				}
				if ( c1904_is_cashier_only() ) {
					// Cashier: Cashflow tab (car wash money, view only) in place of Stats.
					$s['nav'] = array_slice( $s['nav'], 0, 2, true ) + array( 'fin_today' => array( 'Cashflow', 'wallet' ) ) + array_slice( $s['nav'], 2, null, true );
				}
			}
			$s['nav'] = apply_filters( 'c1904_staff_nav', $s['nav'], $screen, ! empty( $s['cafe'] ) ); // Modules add their own sidebar button (modules/inventory.php).
			if ( in_array( $screen, array( 'fin_run', 'fin_profile' ), true ) ) {
				$s['back'] = c1904_staff_link( 'fin_payroll' );
			}
			if ( 'fin_payslip' === $screen ) {
				$s['back'] = c1904_staff_link( 'fin_run', array( 'run' => (int) ( $_GET['run'] ?? 0 ) ) ); // phpcs:ignore
			}
			if ( in_array( $screen, array( 'expense', 'exp_items', 'exp_day' ), true ) ) {
				$s['back'] = c1904_staff_link( 'expenses' );
			}
			if ( 'daily' === $screen ) {
				$s['back'] = c1904_staff_link( 'today' );
			}
			if ( 'cafe_receipt' === $screen ) {
				$s['back'] = c1904_staff_link( c1904_on_floor( 'cafe' ) ? 'cafe' : 'cafe_orders' );
			}
			if ( 'cafe_item' === $screen ) {
				$s['back'] = c1904_staff_link( 'cafe_menu' );
			}
			if ( 'cafe_pay' === $screen ) {
				$s['back'] = c1904_staff_link( 'cafe_dash' );
			}
			if ( in_array( $screen, array( 'reports', 'team', 'washers', 'pay', 'settings', 'profile', 'report', 'concerns' ), true ) && ! ( $s['cafe'] && 'profile' === $screen ) ) {
				$s['back'] = add_query_arg( 'tab', 'more', home_url( '/' ) );
			}
		}
		// Every screen gets a Back button (0.28.1): to the page it was opened from, else up to the side's home screen.
		if ( '' === $s['back'] && is_user_logged_in() && c1904_is_staff() && ! in_array( $screen, array( 'login', 'denied', 'forgot', 'reset' ), true ) ) {
			$root = $s['cafe'] ? ( current_user_can( 'c1904_manage' ) ? 'cafe_dash' : 'cafe' ) : ( ( 0 === strpos( $screen, 'fin_' ) && ! c1904_is_cashier_only() ) || c1904_finance_only() ? 'fin_today' : c1904_home_screen() );
			if ( $screen !== $root ) {
				$s['back'] = c1904_staff_link( $root );
			}
		}
		$s['title']  = array( 'login' => 'Staff log in', 'denied' => 'Staff only', 'forgot' => 'Forgot password', 'reset' => 'New password' )[ $screen ] ?? $screens[ $screen ];
		if ( 'log' === $screen && c1904_log_repair() ) {
			$s['title'] = isset( $_GET['edit'] ) ? 'Edit a wash' : 'Add a missed wash'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( 'dashboard' === $screen ) {
			$s['title'] = c1904_multi_unit() ? 'Car Wash' : 'Overview';
		}
		$s['screen'] = $screen;
		$s['tab']    = in_array( $screen, array( 'reports', 'team', 'washers', 'pay', 'settings', 'profile', 'report', 'concerns' ), true ) ? 'more' : ( in_array( $screen, array( 'expense', 'exp_items', 'exp_day' ), true ) ? 'expenses' : ( 'daily' === $screen || ( 'log' === $screen && ! c1904_on_floor( 'carwash' ) ) ? 'today' : $screen ) );
		if ( $s['cafe'] ) {
			$s['tab'] = array( 'cafe_receipt' => 'cafe', 'cafe_item' => 'cafe_menu', 'cafe_pay' => 'cafe_dash' )[ $screen ] ?? $screen;
		}
		if ( in_array( $screen, array( 'fin_run', 'fin_profile', 'fin_payslip' ), true ) ) {
			$s['tab'] = 'fin_payroll';
		}
		if ( 'hr_log' === $screen ) {
			$s['tab'] = 'hr_home';
		}
		$s['render'] = 'c1904_staff_screen_' . $screen;
		return $s;
	}

	$screens = array(
		'home'    => 'Home',
		'book'    => 'Book a wash',
		'cars'    => 'My garage',
		'car'     => 'Car details',
		'wallet'  => 'Wallet',
		'history' => 'Wash history',
		'prices'  => 'Prices',
		'me'      => 'Me',
		'profile' => 'Edit profile',
		'pick'    => 'Where to today?',
		'addwash' => 'Add car wash',
		'cafe'    => 'Cafe',
		'menu'    => 'Menu',
		'member'  => 'Membership',
		'checkin' => 'Check in',
		'checkout' => 'Your basket',
		'orders'  => 'My orders',
		'track'   => 'Your order',
		'addresses' => 'Saved addresses',
	);
	if ( 'reset' === $screen || ( ! is_user_logged_in() && 'forgot' === $screen ) ) {
		// Password screens: see the staff branch above.
	} elseif ( ! is_user_logged_in() && in_array( 'order' === $screen ? 'menu' : $screen, array( 'cafe', 'menu', 'checkout' ), true ) ) {
		// Anyone can look at the cafe, fill a basket and check out. The account is made at checkout.
		$screen    = 'order' === $screen ? 'menu' : $screen;
		$s['side'] = 'cafe';
		$s['nav']  = c1904_guest_nav();
		if ( 'checkout' === $screen ) {
			$s['back'] = c1904_app_link( 'menu' );
		}
	} elseif ( ! is_user_logged_in() && 'checkin' === $screen ) {
		$s['side'] = 'cafe'; // The code at the counter: a member who is not logged in types their 1904 ID.
		$s['nav']  = c1904_guest_nav();
	} elseif ( ! is_user_logged_in() ) {
		$screen = 'register' === $path || 'register' === $screen ? 'register' : ( 'prices' === $screen ? 'prices' : 'login' );
		if ( 'prices' === $screen ) {
			$s['back'] = home_url( '/login/' );
		}
	} else {
		$screen    = c1904_app_route( $screen ); // Car Wash or Cafe side (see app-sides.php).
		$screen    = isset( $screens[ $screen ] ) ? $screen : c1904_side_home( c1904_app_side() );
		$s['side'] = c1904_app_side_for( $screen );
		$s['nav']  = 'pick' === $screen ? array() : c1904_app_nav( $s['side'] );
		$parent = array( 'addresses' => 'me', 'addwash' => 'me', 'car' => 'cars', 'history' => 'me', 'prices' => 'me', 'profile' => 'me', 'checkout' => 'menu', 'orders' => 'cafe', 'track' => 'orders', 'checkin' => 'member' );
		if ( isset( $parent[ $screen ] ) ) {
			$s['back'] = c1904_app_link( $parent[ $screen ] );
		}
	}
	if ( '' === $s['back'] && is_user_logged_in() && ! in_array( $screen, array( 'login', 'register', 'forgot', 'reset' ), true ) ) {
		$root = c1904_side_home( c1904_app_side() );
		if ( $screen !== $root && 'pick' !== $screen ) {
			$s['back'] = c1904_app_link( $root );
		}
	}
	$s['title']  = array( 'login' => 'Log in', 'register' => 'Create account', 'forgot' => 'Forgot password', 'reset' => 'New password' )[ $screen ] ?? $screens[ $screen ];
	$s['screen'] = $screen;
	$s['tab']    = array( 'car' => 'cars', 'history' => 'me', 'prices' => 'me', 'profile' => 'me', 'addresses' => 'me', 'checkout' => 'menu', 'orders' => 'cafe', 'track' => 'cafe', 'checkin' => 'member' )[ $screen ] ?? $screen;
	$s['render'] = 'c1904_app_screen_' . $screen;
	return $s;
}

function c1904_app_link( $tab, $args = array() ) {
	return add_query_arg( array_merge( array( 'tab' => $tab ), $args ), home_url( '/' ) );
}

function c1904_staff_link( $tab, $args = array() ) {
	return add_query_arg( array_merge( array( 'tab' => $tab ), $args ), home_url( '/' ) );
}

/** Toast for the message carried over from the last action. */
function c1904_toast() {
	$html = c1904_flash();
	if ( ! $html ) {
		return '';
	}
	$err = false !== strpos( $html, 'c1904-notice-error' );
	return '<div class="ui-toast' . ( $err ? ' is-error' : '' ) . '" role="status" data-toast>' . c1904_icon( $err ? 'close' : 'check' ) . '<span>' . wp_strip_all_tags( $html ) . '</span></div>';
}

/** File-time cache bust, so a changed file is fetched at once (the installed app keeps an older copy by URL otherwise). */
function c1904_asset_ver( $rel ) {
	$t = @filemtime( C1904_DIR . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return C1904_VERSION . ( $t ? '.' . $t : '' );
}

/** Back buttons return to the page the person came from when it was on this site; otherwise they go to their fallback link. */
function c1904_back_js() {
	return "document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('.ui-top__back');if(!a)return;try{var r=document.referrer;if(r&&new URL(r).origin===location.origin&&r!==location.href&&history.length>1){e.preventDefault();history.back();}}catch(x){}});";
}
