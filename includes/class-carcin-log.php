<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_Log {
	public static function write( $route, $status, $bytes = 0, $note = null ) {
		global $wpdb;
		$table = $wpdb->prefix . CARCIN_MIGRATOR_LOG_TABLE;
		$wpdb->insert( $table, [
			'ts'     => gmdate( 'Y-m-d H:i:s' ),
			'ip'     => Carcin_Migrator_Auth::client_ip(),
			'route'  => substr( (string) $route, 0, 191 ),
			'status' => (int) $status,
			'bytes'  => (int) $bytes,
			'note'   => $note ? substr( (string) $note, 0, 500 ) : null,
		] );
	}
}
