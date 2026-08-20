<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_Rollback {

	public static function arm( $target_url ) {
		update_option( 'carcin_migrator_rollback', esc_url_raw( $target_url ), false );
		return true;
	}

	public static function disarm() {
		delete_option( 'carcin_migrator_rollback' );
		return true;
	}

	public static function maybe_redirect() {
		if ( is_admin() ) { return; }
		$target = get_option( 'carcin_migrator_rollback' );
		if ( ! $target ) { return; }
		$uri = $_SERVER['REQUEST_URI'] ?? '/';
		if ( strpos( $uri, '/wp-json/' ) === 0 ) { return; }
		if ( strpos( $uri, '/wp-login' ) === 0 ) { return; }
		wp_redirect( rtrim( $target, '/' ) . $uri, 302 );
		exit;
	}
}
