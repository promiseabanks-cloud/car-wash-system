<?php
/**
 * Removes personal details and secrets from the TEST database, then searches for anything left behind.
 * Usage: php scrub.php <database> <user> <password file> <login file to write>
 * Refuses to run on a database whose name does not contain "test".
 */
if ( PHP_SAPI !== 'cli' || 5 !== $argc || false === strpos( $argv[1], 'test' ) ) {
	exit( "Refused.\n" );
}
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$db = new mysqli( '127.0.0.1', $argv[2], trim( file_get_contents( $argv[3] ) ), $argv[1] );
$db->set_charset( 'utf8mb4' );
$p    = 'ndjar_';
$salt = bin2hex( random_bytes( 8 ) );

function rows( $sql ) {
	global $db;
	return $db->query( $sql )->fetch_all( MYSQLI_ASSOC );
}
function col( $sql ) {
	return array_map( 'current', rows( $sql ) );
}

$cols = array();
foreach ( rows( "SELECT table_name t, column_name c FROM information_schema.columns WHERE table_schema = DATABASE() AND data_type REGEXP 'char|text|json|blob'" ) as $r ) {
	$cols[ $r['t'] ][] = $r['c'];
}

/* 1. Remember what must not survive. */
$names = array();
foreach ( array( 'users' => array( 'display_name', 'user_login' ), '1904_washers' => array( 'name' ), '1904_hr_people' => array( 'name' ), '1904_washes' => array( 'client_name', 'washer_name' ), '1904_cafe_orders' => array( 'customer_name', 'cashier_name', 'collector_name' ), '1904_rq' => array( 'requested_by' ) ) as $t => $cs ) {
	foreach ( $cs as $c ) {
		foreach ( col( "SELECT DISTINCT `$c` FROM {$p}$t WHERE `$c` IS NOT NULL" ) as $v ) {
			$v = trim( $v );
			if ( mb_strlen( $v ) >= 8 && preg_match( '/\pL\s+\pL/u', $v ) && ! preg_match( '/walk|customer|guest|1904|test/i', $v ) ) {
				$names[ mb_strtolower( $v ) ] = 1;
			}
		}
	}
}
$emails = array_map( 'strtolower', col( "SELECT DISTINCT user_email FROM {$p}users WHERE user_email <> ''" ) );

/* 2. Empty the logs, tokens and private reports. */
$empty = '/^' . $p . '(\d+_)?(1904_(hr_audit|finance_audit|concerns|concern_replies|daily_remarks|wash_edits|rq_log|rq_files|expense_files|expense_flags|gk_events|chowdeck_orders|topups|pay_profiles|pay_lines|pay_advice|pay_advice_lines)|novamira_.*|loginizer_logs|fsmpt_email_logs|registration_log|signups|actionscheduler_(actions|logs)|onemcp_log|fluentform_(submissions|submission_meta|entry_details|logs|form_analytics)|e_submissions.*|e_events|e_notes.*|comments|commentmeta|ff_scheduled_actions)$/';
foreach ( col( 'SHOW TABLES' ) as $t ) {
	if ( preg_match( $empty, $t ) ) {
		$db->query( "DELETE FROM `$t`" );
	}
}

/* 3. Replace people with made-up ones. The same person keeps the same made-up name everywhere. */
$swap = array(
	'name'  => "CONCAT('Person ', UPPER(LEFT(MD5(CONCAT('$salt', LOWER(TRIM(%s)))), 5)))",
	'phone' => "CONCAT('0600', LPAD(CONV(LEFT(MD5(CONCAT('$salt', %s)), 6), 16, 10) MOD 10000000, 7, '0'))",
	'plate' => "CONCAT('TST', UPPER(LEFT(MD5(CONCAT('$salt', %s)), 5)))",
	'blank' => "''",
);
$plan = array(
	'1904_washes'        => array( 'client_name' => 'name', 'client_phone' => 'phone', 'plate' => 'plate', 'washer_name' => 'name', 'remark' => 'blank', 'void_reason' => 'blank' ),
	'1904_washers'       => array( 'name' => 'name', 'phone' => 'phone' ),
	'1904_hr_people'     => array( 'name' => 'name', 'phone' => 'phone' ),
	'1904_hr_attendance' => array( 'person_name' => 'name', 'media_path' => 'blank', 'device_hash' => 'blank', 'review_note' => 'blank', 'late_reason' => 'blank' ),
	'1904_cafe_orders'   => array( 'customer_name' => 'name', 'cashier_name' => 'name', 'collector_name' => 'name', 'phone' => 'phone', 'collector_phone' => 'phone', 'note' => 'blank', 'staff_note' => 'blank', 'void_reason' => 'blank', 'collector' => 'blank', 'delivery_address' => 'blank', 'pay_ref' => 'blank', 'gk_ref' => 'blank', 'gk_otp_pick' => 'blank', 'gk_otp_drop' => 'blank', 'gk_track_pick' => 'blank', 'gk_track_drop' => 'blank', 'gk_rider' => 'blank', 'gk_error' => 'blank' ),
	'1904_bookings'      => array( 'plate' => 'plate', 'notes' => 'blank' ),
	'1904_cars'          => array( 'plate' => 'plate' ),
	'1904_wallet_tx'     => array( 'description' => 'blank' ),
	'1904_expenses'      => array( 'note' => 'blank', 'void_reason' => 'blank', 'proof_url' => 'blank', 'proof_file' => 'blank' ),
	'1904_rq'            => array( 'requested_by' => 'name', 'note' => 'blank', 'disb_ref' => 'blank' ),
);
foreach ( $plan as $t => $cs ) {
	foreach ( $cs as $c => $how ) {
		if ( in_array( $c, $cols[ $p . $t ] ?? array(), true ) ) {
			$db->query( "UPDATE {$p}$t SET `$c` = " . sprintf( $swap[ $how ], "`$c`" ) . " WHERE `$c` IS NOT NULL AND TRIM(`$c`) <> ''" );
		} else {
			echo "Column gone, check the plan: $t.$c\n";
		}
	}
}
$pos = array( 'lat', 'lng', 'latitude', 'longitude', 'delivery_lat', 'delivery_lng' );
foreach ( rows( "SELECT table_name t, column_name c, is_nullable n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name LIKE '{$p}1904%' AND column_name IN ('" . implode( "','", $pos ) . "')" ) as $r ) {
	$db->query( "UPDATE `{$r['t']}` SET `{$r['c']}` = " . ( 'YES' === $r['n'] ? 'NULL' : '0' ) );
}

/* 4. Accounts: nobody's real login works. One test login for each role. */
$db->query( "UPDATE {$p}users SET user_login = CONCAT('user', ID), user_nicename = CONCAT('user', ID), user_email = CONCAT('user', ID, '@example.invalid'), display_name = CONCAT('Person U', ID), user_pass = '!', user_url = '', user_activation_key = ''" );
$db->query( "DELETE FROM {$p}usermeta WHERE meta_key REGEXP 'session_tokens|novamira|avatar|community-events|email_confirm|application_passwords|google|2fa|totp|description|persisted_preferences' OR meta_key LIKE 'oc1904%'" );
$db->query( "UPDATE {$p}usermeta SET meta_value = CONCAT('Person U', user_id) WHERE meta_key IN ('nickname', 'first_name')" );
$db->query( "UPDATE {$p}usermeta SET meta_value = '' WHERE meta_key = 'last_name'" );
$db->query( "DELETE FROM {$p}usermeta WHERE meta_key = 'c1904_short_id'" ); // 1904 IDs start with letters from the real name; the site makes a new one when it is next needed.
$db->query( "UPDATE {$p}usermeta SET meta_value = CONCAT('0600', LPAD(user_id, 7, '0')) WHERE meta_key = 'c1904_phone' AND meta_value <> ''" );
$pass = bin2hex( random_bytes( 6 ) );
$hash = $db->real_escape_string( '$wp' . password_hash( base64_encode( hash_hmac( 'sha384', $pass, 'wp-sha384', true ) ), PASSWORD_BCRYPT ) );
$made = array( 'test-superadmin' => 1 );
foreach ( rows( "SELECT user_id, meta_value FROM {$p}usermeta WHERE meta_key IN ('{$p}3_capabilities', '{$p}2_capabilities') AND user_id <> 1 ORDER BY meta_key DESC, user_id" ) as $r ) {
	foreach ( array_keys( array_filter( (array) @unserialize( $r['meta_value'], array( 'allowed_classes' => false ) ) ) ) as $role ) {
		$login = 'test-' . preg_replace( array( '/^c1904_/', '/[^a-z0-9]+/' ), array( '', '-' ), strtolower( $role ) );
		if ( ! isset( $made[ $login ] ) && ! in_array( (int) $r['user_id'], $made, true ) ) {
			$made[ $login ] = (int) $r['user_id'];
		}
	}
}
foreach ( $made as $login => $id ) {
	$db->query( "UPDATE {$p}users SET user_login = '$login', user_nicename = '$login', user_email = '$login@example.invalid', display_name = '$login', user_pass = '$hash' WHERE ID = $id" );
}
$db->query( "UPDATE {$p}sitemeta SET meta_value = '" . serialize( array( 'test-superadmin' ) ) . "' WHERE meta_key = 'site_admins'" );

/* 5. Settings: no keys, tokens, mail accounts or waiting jobs. */
$db->query( "DELETE FROM {$p}sitemeta WHERE meta_key REGEXP '^_site_transient|^c1904_(paystack|flw|gk_|cd_|cdp_|cdo_|cds_|cs_|notify|login_slug|gateway|summary)|secret|token|_key$|_salt$|password|novamira|^c1904_ps_pushed'" );
$db->query( "INSERT INTO {$p}sitemeta (site_id, meta_key, meta_value) VALUES (1, 'c1904_cds_db', '1'), (1, 'c1904_gk_db', '1')" );
$db->query( "UPDATE {$p}sitemeta SET meta_value = 'nobody@example.invalid' WHERE meta_key = 'admin_email'" );
$db->query( "UPDATE {$p}sitemeta SET meta_value = 'https://test.1904solutions.com/' WHERE meta_key = 'siteurl'" );
$hosts = array( 1 => 'test', 2 => 'test-app', 3 => 'test-admin', 4 => 'test-clock' );
$off   = array( 'novamira', 'fluent-smtp', 'loginizer' );
$trim  = function ( $list, $by_key ) use ( $off ) {
	$keep = array();
	foreach ( (array) $list as $k => $v ) {
		if ( ! in_array( explode( '/', $by_key ? $k : $v )[0], $off, true ) ) {
			$by_key ? $keep[ $k ] = $v : $keep[] = $v;
		}
	}
	return serialize( $keep );
};
foreach ( rows( "SELECT meta_id, meta_value FROM {$p}sitemeta WHERE meta_key = 'active_sitewide_plugins'" ) as $r ) {
	$db->query( "UPDATE {$p}sitemeta SET meta_value = '" . $db->real_escape_string( $trim( unserialize( $r['meta_value'] ), true ) ) . "' WHERE meta_id = {$r['meta_id']}" );
}
foreach ( $hosts as $id => $host ) {
	$o = $p . ( 1 === $id ? '' : $id . '_' ) . 'options';
	$db->query( "DELETE FROM $o WHERE option_name REGEXP 'transient|novamira|fluentmail|fluentsmtp|fsmtp|gosmtp|^mailserver|secret|token|api_key|connect_site_key|private_key|encryption_key|^counter1904_history|^oc1904_(log|rev|alert)|waiter_order_|^fh_once_|^fv_job_|^kb19|^kq19|^k1904|^m14_|^c1904_(paystack|flw|gk_|cd_)|loginizer|^recovery_|^cron$|password'" );
	$db->query( "UPDATE $o SET option_value = 'nobody@example.invalid' WHERE option_name IN ('admin_email', 'new_admin_email')" );
	$db->query( "UPDATE $o SET option_value = 'https://$host.1904solutions.com' WHERE option_name IN ('siteurl', 'home')" );
	$db->query( "UPDATE $o SET option_value = '0' WHERE option_name = 'blog_public'" );
	$db->query( "UPDATE {$p}blogs SET domain = '$host.1904solutions.com' WHERE blog_id = $id" );
	foreach ( rows( "SELECT option_value v FROM $o WHERE option_name = 'active_plugins'" ) as $r ) {
		$db->query( "UPDATE $o SET option_value = '" . $db->real_escape_string( $trim( unserialize( $r['v'] ), false ) ) . "' WHERE option_name = 'active_plugins'" );
	}
}
$db->query( "UPDATE {$p}site SET domain = 'test.1904solutions.com'" );

umask( 0077 );
file_put_contents( $argv[4], "Test copy logins (all use the same password)\nPassword: $pass\n" . implode( "\n", array_keys( $made ) ) . "\n" );

/* 6. Search every text column for real people, emails, phones and keys. Prints places, never values. */
$quote = function ( $v ) {
	return preg_quote( $v, '~' );
};
$looks = array(
	'known email'   => $emails ? '~' . implode( '|', array_map( $quote, $emails ) ) . '~i' : '~(?!)~',
	'mobile number' => '~(?<!\d)(?!(?:234|0)7036076757)(?:234|0)[789][01]\d{8}(?!\d)~', // Not the shop's own public number.
	'key'           => '~FLWSECK|sk_(live|test)_|BEGIN [A-Z ]*PRIVATE KEY|FLWPUBK~',
);
foreach ( array_chunk( array_keys( $names ), 200 ) as $i => $part ) {
	$looks[ "known name $i" ] = '~(?<!\pL)(?:' . implode( '|', array_map( $quote, $part ) ) . ')(?!\pL)~iu';
}
$found = 0;
foreach ( $cols as $t => $cs ) {
	$res  = $db->query( "SELECT * FROM `$t`" );
	$hits = array();
	while ( $row = $res->fetch_assoc() ) {
		foreach ( $cs as $c ) {
			foreach ( $looks as $what => $re ) {
				if ( '' !== (string) $row[ $c ] && preg_match( $re, $row[ $c ] ) ) {
					$at          = $c . ( isset( $row['option_name'] ) ? "[{$row['option_name']}]" : ( isset( $row['meta_key'] ) ? "[{$row['meta_key']}]" : '' ) );
					$key         = preg_replace( '/ \d+$/', '', $what ) . " in $t.$at";
					$hits[ $key ] = ( $hits[ $key ] ?? 0 ) + 1;
				}
			}
		}
	}
	foreach ( $hits as $k => $n ) {
		echo "LEFT: $k x$n\n";
		$found += $n;
	}
}
echo count( $names ) . ' names and ' . count( $emails ) . " emails searched for, $found left. " . count( $made ) . " test logins made.\n";
exit( $found ? 3 : 0 );
