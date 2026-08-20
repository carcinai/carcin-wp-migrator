<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_Auth {

	public static function on_activate() {
		global $wpdb;
		$table = $wpdb->prefix . CARCIN_MIGRATOR_LOG_TABLE;
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE IF NOT EXISTS $table (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ts DATETIME NOT NULL,
			ip VARCHAR(64) NOT NULL,
			route VARCHAR(191) NOT NULL,
			status SMALLINT NOT NULL,
			bytes BIGINT UNSIGNED DEFAULT 0,
			note TEXT NULL,
			PRIMARY KEY (id),
			KEY ts (ts)
		) $charset;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		if ( ! get_option( CARCIN_MIGRATOR_TOKEN_OPT ) ) {
			self::generate_token();
		}
	}

	public static function on_deactivate() {
		delete_option( CARCIN_MIGRATOR_TOKEN_OPT );
		delete_option( CARCIN_MIGRATOR_TOKEN_SHOWN_OPT );
		delete_option( 'carcin_migrator_ip_allow' );
		delete_option( 'carcin_migrator_rollback' );
	}

	public static function generate_token() {
		$raw = bin2hex( random_bytes( 32 ) );
		$hash = hash( 'sha256', $raw );
		update_option( CARCIN_MIGRATOR_TOKEN_OPT, $hash, false );
		update_option( CARCIN_MIGRATOR_TOKEN_SHOWN_OPT, $raw, false );
		return $raw;
	}

	public static function consume_shown_token() {
		$raw = get_option( CARCIN_MIGRATOR_TOKEN_SHOWN_OPT );
		return $raw ?: null;
	}

	public static function clear_shown_token() {
		delete_option( CARCIN_MIGRATOR_TOKEN_SHOWN_OPT );
	}

	public static function verify_bearer( WP_REST_Request $req ) {
		$hdr = $req->get_header( 'authorization' );
		if ( ! $hdr && function_exists( 'getallheaders' ) ) {
			$all = getallheaders();
			foreach ( $all as $k => $v ) {
				if ( strtolower( $k ) === 'authorization' ) { $hdr = $v; break; }
			}
		}
		if ( ! $hdr || stripos( $hdr, 'Bearer ' ) !== 0 ) {
			return new WP_Error( 'carcin_no_auth', 'Missing bearer token', [ 'status' => 401 ] );
		}
		$token = trim( substr( $hdr, 7 ) );
		$expected = get_option( CARCIN_MIGRATOR_TOKEN_OPT );
		if ( ! $expected ) {
			return new WP_Error( 'carcin_no_token', 'Plugin has no token configured', [ 'status' => 500 ] );
		}
		if ( ! hash_equals( $expected, hash( 'sha256', $token ) ) ) {
			return new WP_Error( 'carcin_bad_auth', 'Invalid token', [ 'status' => 401 ] );
		}
		$allow = get_option( 'carcin_migrator_ip_allow' );
		if ( $allow ) {
			$ip = self::client_ip();
			$ok = false;
			foreach ( array_filter( array_map( 'trim', explode( ',', $allow ) ) ) as $cidr ) {
				if ( self::ip_in_cidr( $ip, $cidr ) ) { $ok = true; break; }
			}
			if ( ! $ok ) {
				return new WP_Error( 'carcin_ip_denied', 'IP not allowed', [ 'status' => 403 ] );
			}
		}
		if ( ! self::rate_ok() ) {
			return new WP_Error( 'carcin_rate', 'Rate limited', [ 'status' => 429 ] );
		}
		return true;
	}

	public static function client_ip() {
		foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ] as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$ip = explode( ',', $_SERVER[ $k ] )[0];
				return trim( $ip );
			}
		}
		return '0.0.0.0';
	}

	protected static function ip_in_cidr( $ip, $cidr ) {
		if ( strpos( $cidr, '/' ) === false ) { return $ip === $cidr; }
		list( $subnet, $mask ) = explode( '/', $cidr );
		$ip_l = ip2long( $ip );
		$sub_l = ip2long( $subnet );
		if ( $ip_l === false || $sub_l === false ) { return false; }
		$mask_l = -1 << ( 32 - (int) $mask );
		return ( $ip_l & $mask_l ) === ( $sub_l & $mask_l );
	}

	protected static function rate_ok() {
		// Sized for a real migration burst, not a probing attacker: a full
		// site pull is thousands of authenticated GETs against /fs/file and
		// /db/dump in quick succession. A too-tight limit here would rate-
		// limit our OWN importer. The bearer token is the actual gate; this
		// counter only catches a leaked-token abuser.
		$ip = self::client_ip();
		$key = 'carcin_rl_' . md5( $ip );
		$c = (int) get_transient( $key );
		if ( $c >= 6000 ) { return false; }
		set_transient( $key, $c + 1, 10 );
		return true;
	}
}
