<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Password screens on the app and staff sites, in the app's own design:
 * forgot (?tab=forgot), choose a new one from an emailed link (?tab=reset) and
 * change it while logged in (Me on the app, More on the staff app).
 */

add_action( 'init', 'c1904_password_handle_post' );

function c1904_pass_nonce( $action ) {
	return '<input type="hidden" name="c1904_pass_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="_c1904" value="' . esc_attr( wp_create_nonce( 'c1904p_' . $action ) ) . '">';
}

function c1904_password_handle_post() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_pass_action'] ) || ! c1904_is_shell_site() ) {
		return;
	}
	$action = sanitize_key( $_POST['c1904_pass_action'] );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904p_' . $action ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		return;
	}
	$post  = wp_unslash( $_POST );
	$staff = c1904_is_staff_site();

	switch ( $action ) {
		case 'forgot':
			$email = sanitize_email( $post['email'] ?? '' );
			if ( ! is_email( $email ) ) {
				c1904_flash( 'Enter the email you use to log in.', 'error' );
				return;
			}
			$u = c1904_too_many( 'forgot', 10 ) ? null : get_user_by( 'email', $email ); // Max 10 requests an hour from one connection.
			// One email per account every two minutes, and never say whether the account exists.
			if ( $u && ! get_transient( 'c1904_reset_' . $u->ID ) ) {
				set_transient( 'c1904_reset_' . $u->ID, 1, 2 * MINUTE_IN_SECONDS );
				c1904_send_reset_email( $u, $staff );
			}
			wp_safe_redirect( add_query_arg( array( 'tab' => 'forgot', 'sent' => rawurlencode( $email ) ), home_url( '/' ) ) );
			exit;

		case 'reset':
			$login = sanitize_user( $post['login'] ?? '' );
			$u     = check_password_reset_key( sanitize_text_field( $post['key'] ?? '' ), $login );
			if ( is_wp_error( $u ) ) {
				c1904_redirect_with( add_query_arg( 'tab', 'forgot', home_url( '/' ) ), 'That link has expired. Ask for a new one below.', true );
			}
			$err = c1904_password_problem( (string) ( $post['pass1'] ?? '' ), (string) ( $post['pass2'] ?? '' ) );
			if ( $err ) {
				c1904_flash( $err, 'error' );
				return;
			}
			reset_password( $u, (string) $post['pass1'] );
			c1904_send_password_changed_email( $u, $staff );
			wp_set_current_user( $u->ID );
			wp_set_auth_cookie( $u->ID, true );
			c1904_redirect_with( home_url( '/' ), 'Password saved. You are logged in.' );
			break;

		case 'change':
			$u = wp_get_current_user();
			if ( ! $u->exists() ) {
				return;
			}
			if ( ! wp_check_password( (string) ( $post['current'] ?? '' ), $u->user_pass, $u->ID ) ) {
				c1904_flash( 'Your current password is not right.', 'error' );
				return;
			}
			$err = c1904_password_problem( (string) ( $post['pass1'] ?? '' ), (string) ( $post['pass1'] ?? '' ) );
			if ( $err ) {
				c1904_flash( $err, 'error' );
				return;
			}
			wp_set_password( (string) $post['pass1'], $u->ID );
			// Setting a password logs the user out everywhere; keep them in on this device.
			wp_set_current_user( $u->ID );
			wp_set_auth_cookie( $u->ID, true );
			c1904_send_password_changed_email( get_userdata( $u->ID ), $staff );
			c1904_redirect_with( $staff ? c1904_staff_link( 'more' ) : c1904_app_link( 'me' ), 'Password changed.' );
			break;
	}
}

/** @return string Empty when the new password is fine. */
function c1904_password_problem( $p1, $p2 ) {
	if ( strlen( $p1 ) < 8 ) {
		return 'Choose a password of at least 8 characters.';
	}
	if ( $p1 !== $p2 ) {
		return 'The two passwords do not match.';
	}
	return '';
}

/** Hero half of the password screens, matching the log in screen. */
function c1904_password_hero( $title, $text ) {
	$staff = c1904_is_staff_site();
	echo '<div class="ui-welcome__hero">';
	if ( ! $staff ) {
		echo '<a class="ui-welcome__site" href="' . esc_url( home_url( '/login/' ) ) . '">' . c1904_icon( 'back' ) . 'Back to log in</a>'; // phpcs:ignore
	}
	echo '<img src="' . esc_url( C1904_URL . 'assets/icon-512.png' ) . '" alt="1904" width="76" height="76">';
	echo '<h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $text ) . '</p>';
	if ( ! $staff ) {
		echo '<div class="ui-bubbles" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>';
	}
	echo '</div>';
}

function c1904_password_back_link() {
	$login = c1904_is_staff_site() ? home_url( '/' ) : home_url( '/login/' );
	return '<p class="ui-fine"><a href="' . esc_url( $login ) . '">Back to log in</a></p>';
}

function c1904_password_screen_forgot() {
	$sent = sanitize_email( wp_unslash( $_GET['sent'] ?? '' ) );
	echo '<section class="ui-welcome' . ( c1904_is_staff_site() ? ' ui-welcome--staff' : '' ) . '">';
	if ( $sent ) {
		c1904_password_hero( 'Check your email.', 'If an account uses that email, a link to choose a new password is on its way.' );
		echo '<div class="ui-welcome__card"><div class="ui-sent">' . c1904_icon( 'mail' ) . '<b>Link sent to ' . esc_html( $sent ) . '</b><p>Open it on this phone to choose a new password. It works once and expires in 24 hours. Check your spam folder if it is not there in a minute.</p></div>'; // phpcs:ignore
		echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( add_query_arg( 'tab', 'forgot', home_url( '/' ) ) ) . '">Use a different email</a>';
		echo c1904_password_back_link() . '</div></section>'; // phpcs:ignore
		return;
	}
	c1904_password_hero( 'Forgot your password?', 'No problem. Enter your email and we will send you a link to choose a new one.' );
	?>
	<div class="ui-welcome__card">
		<form method="post" class="ui-form" data-busy>
			<?php echo c1904_pass_nonce( 'forgot' ); // phpcs:ignore ?>
			<label class="ui-field"><span>Email</span><input type="email" name="email" required autocomplete="email" inputmode="email" value="<?php echo esc_attr( sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) ); ?>"></label>
			<button class="ui-btn ui-btn--block" type="submit"><?php echo c1904_icon( 'mail' ); // phpcs:ignore ?>Send me a reset link</button>
		</form>
		<?php echo c1904_password_back_link(); // phpcs:ignore ?>
	</div>
	</section>
	<?php
}

function c1904_password_screen_reset() {
	$key   = sanitize_text_field( wp_unslash( $_REQUEST['key'] ?? '' ) );
	$login = sanitize_user( wp_unslash( $_REQUEST['login'] ?? '' ) );
	$u     = ( $key && $login ) ? check_password_reset_key( $key, $login ) : new WP_Error( 'c1904_key', '' );
	echo '<section class="ui-welcome' . ( c1904_is_staff_site() ? ' ui-welcome--staff' : '' ) . '">';
	if ( is_wp_error( $u ) ) {
		c1904_password_hero( 'This link has expired.', 'Reset links work once and last 24 hours. Ask for a fresh one and you will be back in a minute.' );
		echo '<div class="ui-welcome__card"><a class="ui-btn ui-btn--block" href="' . esc_url( add_query_arg( 'tab', 'forgot', home_url( '/' ) ) ) . '">Send me a new link</a>' . c1904_password_back_link() . '</div></section>'; // phpcs:ignore
		return;
	}
	c1904_password_hero( 'Choose a new password.', 'Hi ' . c1904_first_name( $u ) . ', pick something you will remember. 8 characters or more.' );
	?>
	<div class="ui-welcome__card">
		<form method="post" class="ui-form" data-busy>
			<?php echo c1904_pass_nonce( 'reset' ); // phpcs:ignore ?>
			<input type="hidden" name="key" value="<?php echo esc_attr( $key ); ?>">
			<input type="hidden" name="login" value="<?php echo esc_attr( $login ); ?>">
			<input type="email" value="<?php echo esc_attr( $u->user_email ); ?>" autocomplete="username" hidden readonly>
			<label class="ui-field"><span>New password <small>8 characters or more</small></span><span class="ui-pass"><input type="password" name="pass1" required minlength="8" autocomplete="new-password"><button type="button" class="ui-pass__eye" data-reveal-pass>Show</button></span></label>
			<label class="ui-field"><span>Type it again</span><span class="ui-pass"><input type="password" name="pass2" required minlength="8" autocomplete="new-password"><button type="button" class="ui-pass__eye" data-reveal-pass>Show</button></span></label>
			<button class="ui-btn ui-btn--block" type="submit"><?php echo c1904_icon( 'lock' ); // phpcs:ignore ?>Save and log in</button>
		</form>
		<?php echo c1904_password_back_link(); // phpcs:ignore ?>
	</div>
	</section>
	<?php
}

/** "Change password" card for the Me (app) and More (staff) screens. */
function c1904_password_change_card() {
	?>
	<section class="ui-sec" id="password">
		<div class="ui-sec__head"><h3>Change password</h3></div>
		<details class="ui-card ui-passcard">
			<summary><?php echo c1904_icon( 'lock' ); // phpcs:ignore ?><span><b>Password</b><small>Change the password you log in with</small></span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></summary>
			<form method="post" class="ui-form" data-busy>
				<?php echo c1904_pass_nonce( 'change' ); // phpcs:ignore ?>
				<input type="email" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" autocomplete="username" hidden readonly>
				<label class="ui-field"><span>Current password</span><span class="ui-pass"><input type="password" name="current" required autocomplete="current-password"><button type="button" class="ui-pass__eye" data-reveal-pass>Show</button></span></label>
				<label class="ui-field"><span>New password <small>8 characters or more</small></span><span class="ui-pass"><input type="password" name="pass1" required minlength="8" autocomplete="new-password"><button type="button" class="ui-pass__eye" data-reveal-pass>Show</button></span></label>
				<button class="ui-btn ui-btn--block">Change password</button>
				<p class="ui-fine">Forgot the current one? <a href="<?php echo esc_url( wp_logout_url( add_query_arg( 'tab', 'forgot', home_url( '/' ) ) ) ); ?>">Log out and reset it by email</a>.</p>
			</form>
		</details>
	</section>
	<?php
}

function c1904_app_screen_forgot() {
	c1904_password_screen_forgot();
}

function c1904_app_screen_reset() {
	c1904_password_screen_reset();
}

function c1904_staff_screen_forgot() {
	c1904_password_screen_forgot();
}

function c1904_staff_screen_reset() {
	c1904_password_screen_reset();
}
