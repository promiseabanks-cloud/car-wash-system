<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Profile for customers and staff: photo, name, phone and email.
 * Photos: up to 5 MB, cropped to a centred square and saved at 512px (JPEG), so they always sit neatly in a circle.
 * Changing the email needs the current password and a tap on a link sent to the new address; WordPress then emails the old address.
 */

const C1904_AVATAR_MAX = 5 * MB_IN_BYTES;

function c1904_avatar_url( $uid ) {
	return (string) get_user_meta( (int) $uid, 'c1904_avatar', true );
}

/** Round profile photo, or the first letter of the name when there is no photo. */
function c1904_avatar( $u, $extra = '' ) {
	$u    = is_object( $u ) ? $u : get_userdata( (int) $u );
	$name = $u ? trim( (string) $u->display_name ) : '';
	$url  = $u ? c1904_avatar_url( $u->ID ) : '';
	$cls  = trim( 'ui-avatar ' . $extra . ( $url ? ' ui-avatar--img' : '' ) );
	if ( $url ) {
		return '<span class="' . esc_attr( $cls ) . '"><img src="' . esc_url( $url ) . '" alt="" loading="lazy" decoding="async"></span>';
	}
	return '<span class="' . esc_attr( $cls ) . '">' . esc_html( $name ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : '?' ) . '</span>';
}

// The same photo shows in wp-admin and anywhere WordPress asks for an avatar.
add_filter(
	'pre_get_avatar_data',
	function ( $args, $id_or_email ) {
		$uid = 0;
		if ( is_numeric( $id_or_email ) ) {
			$uid = (int) $id_or_email;
		} elseif ( $id_or_email instanceof WP_User ) {
			$uid = $id_or_email->ID;
		} elseif ( $id_or_email instanceof WP_Post ) {
			$uid = (int) $id_or_email->post_author;
		} elseif ( $id_or_email instanceof WP_Comment ) {
			$uid = (int) $id_or_email->user_id;
		} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$u   = get_user_by( 'email', $id_or_email );
			$uid = $u ? $u->ID : 0;
		}
		$url = $uid ? c1904_avatar_url( $uid ) : '';
		if ( $url ) {
			$args['url']          = $url;
			$args['found_avatar'] = true;
		}
		return $args;
	},
	10,
	2
);

function c1904_remove_avatar( $uid ) {
	$file = (string) get_user_meta( $uid, 'c1904_avatar_file', true );
	if ( $file && 0 === strpos( wp_normalize_path( $file ), wp_normalize_path( WP_CONTENT_DIR ) ) && file_exists( $file ) ) {
		@unlink( $file ); // phpcs:ignore
	}
	delete_user_meta( $uid, 'c1904_avatar' );
	delete_user_meta( $uid, 'c1904_avatar_file' );
}

/**
 * Checks, crops and saves a new profile photo.
 *
 * @return true|null|WP_Error null when no photo was sent.
 */
function c1904_store_avatar( $uid, $file ) {
	if ( empty( $file ) || ! isset( $file['error'] ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
		return null;
	}
	if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return new WP_Error( 'c1904_photo', in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'Photos can be up to 5 MB. Please choose a smaller one.' : 'The photo did not upload. Please try again.' );
	}
	if ( (int) $file['size'] > C1904_AVATAR_MAX ) {
		return new WP_Error( 'c1904_photo', 'Photos can be up to 5 MB. Please choose a smaller one.' );
	}
	$mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'heic'         => 'image/heic',
		'heif'         => 'image/heif',
	);
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $mimes );
	if ( empty( $check['type'] ) || ! @getimagesize( $file['tmp_name'] ) ) { // phpcs:ignore
		return new WP_Error( 'c1904_photo', 'Please use a JPG or PNG photo.' );
	}
	$ed = wp_get_image_editor( $file['tmp_name'] );
	if ( is_wp_error( $ed ) ) {
		return new WP_Error( 'c1904_photo', 'That photo could not be opened. Please use a JPG or PNG photo.' );
	}
	if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
		$ed->maybe_exif_rotate();
	}
	$size = $ed->get_size();
	$side = min( (int) $size['width'], (int) $size['height'] );
	$out  = min( $side, 512 );
	$crop = $ed->crop( (int) floor( ( $size['width'] - $side ) / 2 ), (int) floor( ( $size['height'] - $side ) / 2 ), $side, $side, $out, $out );
	if ( is_wp_error( $crop ) ) {
		return new WP_Error( 'c1904_photo', 'That photo could not be resized. Please try another one.' );
	}
	$ed->set_quality( 86 );
	$up  = wp_upload_dir();
	$dir = $up['basedir'] . '/1904-avatars';
	wp_mkdir_p( $dir );
	if ( ! file_exists( $dir . '/index.php' ) ) {
		@file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
	}
	$saved = $ed->save( $dir . '/' . (int) $uid . '-' . wp_generate_password( 12, false ) . '.jpg', 'image/jpeg' );
	if ( is_wp_error( $saved ) ) {
		return new WP_Error( 'c1904_photo', 'The photo could not be saved. Please try again.' );
	}
	c1904_remove_avatar( $uid );
	update_user_meta( $uid, 'c1904_avatar', $up['baseurl'] . '/1904-avatars/' . $saved['file'] );
	update_user_meta( $uid, 'c1904_avatar_file', $saved['path'] );
	return true;
}

/** Keeps digits, spaces, + and dashes. */
function c1904_clean_phone( $p ) {
	return trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^0-9+\- ]/', '', (string) $p ) ) );
}

/** @return string|WP_Error message for the toast */
function c1904_save_profile( $uid, array $post, $file ) {
	$u     = get_userdata( $uid );
	$name  = trim( sanitize_text_field( $post['name'] ?? '' ) );
	$phone = c1904_clean_phone( $post['phone'] ?? '' );
	$email = trim( sanitize_email( $post['email'] ?? '' ) );
	if ( ! $u ) {
		return new WP_Error( 'c1904_profile', 'Please log in again.' );
	}
	if ( '' === $name ) {
		return new WP_Error( 'c1904_profile', 'Enter your name.' );
	}
	$digits = strlen( preg_replace( '/\D/', '', $phone ) );
	if ( '' === $phone && get_user_meta( $uid, 'c1904_customer', true ) ) {
		return new WP_Error( 'c1904_profile', 'Enter your phone number so we can reach you about your bookings.' );
	}
	if ( '' !== $phone && ( $digits < 7 || $digits > 15 ) ) {
		return new WP_Error( 'c1904_profile', 'That phone number does not look right. Try e.g. 0803 123 4567.' );
	}
	$email_changed = strtolower( $email ) !== strtolower( $u->user_email );
	if ( $email_changed ) {
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'c1904_profile', 'Enter a valid email address.' );
		}
		$other = email_exists( $email );
		if ( $other && (int) $other !== (int) $uid ) {
			return new WP_Error( 'c1904_profile', 'Another account already uses that email.' );
		}
		if ( ! wp_check_password( (string) ( $post['current_password'] ?? '' ), $u->user_pass, $uid ) ) {
			return new WP_Error( 'c1904_profile', 'To change your email, type your current password. It did not match.' );
		}
	}
	// Photo first: if it fails, nothing else has changed yet.
	$photo = null;
	if ( ! empty( $post['remove_photo'] ) && empty( $file ) ) {
		c1904_remove_avatar( $uid );
		$photo = 'removed';
	} else {
		$photo = c1904_store_avatar( $uid, $file );
		if ( is_wp_error( $photo ) ) {
			return $photo;
		}
	}
	$args = array( 'ID' => $uid, 'display_name' => $name );
	if ( get_user_meta( $uid, 'c1904_customer', true ) ) {
		$args['first_name'] = $name;
	}
	// A new email only takes over once its owner taps the link we send to it (includes/security.php).
	$r = wp_update_user( $args );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	update_user_meta( $uid, 'c1904_phone', $phone );
	if ( $email_changed ) {
		c1904_send_email_confirm( $uid, $email );
		return 'Saved. To switch your email, tap the link we sent to ' . $email . '. Until then you log in with ' . $u->user_email . '.';
	}
	return true === $photo ? 'Saved. Looking good!' : 'Profile saved.';
}

/** The photo the person sent: gallery pick, or the camera field on phones that cannot move the shot across. */
function c1904_profile_upload() {
	foreach ( array( 'photo', 'photo_cam' ) as $k ) {
		if ( ! empty( $_FILES[ $k ] ) && UPLOAD_ERR_NO_FILE !== (int) $_FILES[ $k ]['error'] ) {
			return $_FILES[ $k ];
		}
	}
	return null;
}

add_action( 'init', 'c1904_profile_handle_post', 9 );

function c1904_profile_handle_post() {
	if ( ! c1904_is_shell_site() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	if ( empty( $_POST ) && 'profile' === ( $_GET['tab'] ?? '' ) ) {
		c1904_flash( 'Photos can be up to 5 MB. Please choose a smaller one.', 'error' );
		return;
	}
	if ( empty( $_POST['c1904_profile_action'] ) || ! is_user_logged_in() ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904p'] ?? '' ) ), 'c1904_profile' ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		$_POST = array();
		return;
	}
	$uid = get_current_user_id();
	$r   = c1904_save_profile( $uid, wp_unslash( $_POST ), c1904_profile_upload() );
	if ( is_wp_error( $r ) ) {
		c1904_flash( $r->get_error_message(), 'error' ); // The form shows again, filled in.
		return;
	}
	$back = c1904_is_staff_site() ? c1904_staff_link( 'more' ) : c1904_app_link( 'me' );
	c1904_redirect_with( $back, $r );
}

/** Profile header for the Me and More screens. */
function c1904_profile_head( $u, $line ) {
	$edit = c1904_is_staff_site() ? c1904_staff_link( 'profile' ) : c1904_app_link( 'profile' );
	echo '<a class="ui-profile ui-profile--link" href="' . esc_url( $edit ) . '">' . c1904_avatar( $u, 'ui-avatar--lg' ) . '<div><b>' . esc_html( $u->display_name ) . '</b><small>' . esc_html( $line ) . '</small><em>' . c1904_icon( 'edit' ) . 'Edit profile</em></div></a>'; // phpcs:ignore
}

function c1904_profile_screen() {
	$u    = wp_get_current_user();
	$p    = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? wp_unslash( $_POST ) : array();
	$name = $p['name'] ?? $u->display_name;
	$tel  = $p['phone'] ?? (string) get_user_meta( $u->ID, 'c1904_phone', true );
	$mail = $p['email'] ?? $u->user_email;
	$has  = (bool) c1904_avatar_url( $u->ID );
	?>
	<form method="post" enctype="multipart/form-data" class="ui-form ui-profform" autocomplete="on" data-profile data-busy>
		<input type="hidden" name="c1904_profile_action" value="save">
		<input type="hidden" name="_c1904p" value="<?php echo esc_attr( wp_create_nonce( 'c1904_profile' ) ); ?>">
		<input type="hidden" name="remove_photo" value="" data-photo-remove-field>

		<section class="ui-card ui-photo">
			<div class="ui-photo__pic" data-photo-preview data-initial="<?php echo esc_attr( mb_strtoupper( mb_substr( trim( $u->display_name ), 0, 1 ) ) ); ?>"><?php echo c1904_avatar( $u, 'ui-avatar--xl' ); // phpcs:ignore ?></div>
			<div class="ui-photo__btns">
				<label class="ui-btn ui-btn--ghost ui-btn--sm ui-exp-cam"><input type="file" name="photo_cam" accept="image/*" capture="user" data-photo-input><?php echo c1904_icon( 'camera' ); // phpcs:ignore ?>Take a selfie</label>
				<label class="ui-btn ui-btn--ghost ui-btn--sm ui-exp-cam"><input type="file" name="photo" accept="image/*" data-photo-input data-photo-main><?php echo c1904_icon( 'image' ); // phpcs:ignore ?>Choose photo</label>
				<button type="button" class="ui-link ui-photo__remove" data-photo-remove <?php echo $has ? '' : 'hidden'; ?>><?php echo c1904_icon( 'trash' ); // phpcs:ignore ?>Remove photo</button>
			</div>
			<p class="ui-fine" data-photo-note>JPG or PNG, up to 5 MB. We crop it to a neat circle.</p>
		</section>

		<section class="ui-card ui-form">
			<label class="ui-field"><span>Full name</span><input type="text" name="name" required value="<?php echo esc_attr( $name ); ?>" autocomplete="name" autocapitalize="words" maxlength="80"></label>
			<label class="ui-field"><span>Phone number</span><input type="tel" name="phone" inputmode="tel" value="<?php echo esc_attr( $tel ); ?>" autocomplete="tel" placeholder="0803 123 4567" maxlength="20"></label>
			<label class="ui-field"><span>Email <small>you log in with this</small></span><input type="email" name="email" required value="<?php echo esc_attr( $mail ); ?>" autocomplete="email" data-email data-was="<?php echo esc_attr( $u->user_email ); ?>"></label>
			<label class="ui-field" data-email-pass hidden><span>Current password <small>needed to change your email</small></span><span class="ui-pass"><input type="password" name="current_password" autocomplete="current-password"><button type="button" class="ui-pass__eye" data-reveal-pass>Show</button></span></label>
		</section>

		<button class="ui-btn ui-btn--block" type="submit"><?php echo c1904_icon( 'check' ); // phpcs:ignore ?>Save changes</button>
	</form>
	<?php
}

function c1904_app_screen_profile() {
	c1904_profile_screen();
}

function c1904_staff_screen_profile() {
	c1904_profile_screen();
}
