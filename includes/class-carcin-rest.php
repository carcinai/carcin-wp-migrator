<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_REST {

	public static function register_routes() {
		$ns = CARCIN_MIGRATOR_NS;
		$auth = [ 'Carcin_Migrator_Auth', 'verify_bearer' ];

		register_rest_route( $ns, '/status', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'status' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/manifest', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'manifest' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/db/tables', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'db_tables' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/db/schema', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'db_schema' ],
			'permission_callback' => $auth,
			'args' => [ 'table' => [ 'required' => true ] ],
		] );

		register_rest_route( $ns, '/db/checksum', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'db_checksum' ],
			'permission_callback' => $auth,
			'args' => [ 'table' => [ 'required' => true ] ],
		] );

		register_rest_route( $ns, '/db/dump', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'db_dump' ],
			'permission_callback' => $auth,
			'args' => [
				'table'  => [ 'required' => true ],
				'offset' => [ 'default' => 0 ],
				'limit'  => [ 'default' => 1000 ],
			],
		] );

		register_rest_route( $ns, '/fs/tree', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'fs_tree' ],
			'permission_callback' => $auth,
			'args' => [
				'path'  => [ 'default' => 'wp-content' ],
				'depth' => [ 'default' => 8 ],
				'hash'  => [ 'default' => 0 ],
			],
		] );

		register_rest_route( $ns, '/fs/file', [
			'methods'  => 'GET',
			'callback' => [ __CLASS__, 'fs_file' ],
			'permission_callback' => $auth,
			'args' => [ 'path' => [ 'required' => true ] ],
		] );

		register_rest_route( $ns, '/fs/push-to-r2', [
			'methods'  => 'POST',
			'callback' => [ __CLASS__, 'fs_push' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/verify', [
			'methods'  => 'POST',
			'callback' => [ __CLASS__, 'verify' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/rollback/arm', [
			'methods'  => 'POST',
			'callback' => [ __CLASS__, 'rollback_arm' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/rollback/disarm', [
			'methods'  => 'POST',
			'callback' => [ __CLASS__, 'rollback_disarm' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/token/rotate', [
			'methods'  => 'POST',
			'callback' => [ __CLASS__, 'token_rotate' ],
			'permission_callback' => $auth,
		] );

		register_rest_route( $ns, '/self', [
			'methods'  => 'DELETE',
			'callback' => [ __CLASS__, 'self_destruct' ],
			'permission_callback' => $auth,
		] );
	}

	protected static function log( $req, $status, $bytes = 0, $note = null ) {
		Carcin_Migrator_Log::write( $req->get_route(), $status, $bytes, $note );
	}

	public static function status( WP_REST_Request $req ) {
		global $wp_version, $wpdb;
		$out = [
			'plugin_version' => CARCIN_MIGRATOR_VERSION,
			'wp_version'     => $wp_version,
			'php_version'    => PHP_VERSION,
			'mysql_version'  => $wpdb->db_version(),
			'home_url'       => home_url(),
			'site_url'       => site_url(),
			'abspath'        => ABSPATH,
			'active_theme'   => get_stylesheet(),
			'db_bytes'       => Carcin_Migrator_DB::db_size(),
			'uploads_bytes'  => Carcin_Migrator_FS::dir_size( 'wp-content/uploads' ),
			'plugin_bytes'   => Carcin_Migrator_FS::dir_size( 'wp-content/plugins' ),
			'theme_bytes'    => Carcin_Migrator_FS::dir_size( 'wp-content/themes' ),
			'rollback_armed' => (bool) get_option( 'carcin_migrator_rollback' ),
		];
		self::log( $req, 200 );
		return $out;
	}

	public static function manifest( WP_REST_Request $req ) {
		$m = Carcin_Migrator_Manifest::build();
		self::log( $req, 200 );
		return $m;
	}

	public static function db_tables( WP_REST_Request $req ) {
		$t = Carcin_Migrator_DB::tables();
		self::log( $req, 200 );
		return $t;
	}

	public static function db_schema( WP_REST_Request $req ) {
		$table = $req->get_param( 'table' );
		$ddl = Carcin_Migrator_DB::schema( $table );
		if ( $ddl === null ) {
			self::log( $req, 404, 0, "table=$table" );
			return new WP_Error( 'carcin_no_table', 'Table not found', [ 'status' => 404 ] );
		}
		self::log( $req, 200 );
		return [ 'table' => $table, 'ddl' => $ddl ];
	}

	public static function db_checksum( WP_REST_Request $req ) {
		$table = $req->get_param( 'table' );
		$c = Carcin_Migrator_DB::checksum( $table );
		self::log( $req, 200 );
		return [ 'table' => $table, 'checksum' => $c ];
	}

	public static function db_dump( WP_REST_Request $req ) {
		$table  = $req->get_param( 'table' );
		$offset = (int) $req->get_param( 'offset' );
		$limit  = (int) $req->get_param( 'limit' );
		$rows = Carcin_Migrator_DB::dump( $table, $offset, $limit );
		if ( $rows === null ) {
			self::log( $req, 404, 0, "table=$table" );
			return new WP_Error( 'carcin_no_table', 'Table not found', [ 'status' => 404 ] );
		}
		self::log( $req, 200, 0, "table=$table offset=$offset limit=$limit rows=" . count( $rows ) );
		return [ 'table' => $table, 'offset' => $offset, 'limit' => $limit, 'rows' => $rows, 'count' => count( $rows ) ];
	}

	public static function fs_tree( WP_REST_Request $req ) {
		$path = $req->get_param( 'path' );
		$depth = (int) $req->get_param( 'depth' );
		$hash = (bool) $req->get_param( 'hash' );
		$tree = Carcin_Migrator_FS::tree( $path, $depth, $hash );
		if ( $tree === null ) {
			self::log( $req, 404, 0, "path=$path" );
			return new WP_Error( 'carcin_no_path', 'Path not found or outside root', [ 'status' => 404 ] );
		}
		self::log( $req, 200, 0, "path=$path count=" . count( $tree ) );
		return $tree;
	}

	public static function fs_file( WP_REST_Request $req ) {
		$path = $req->get_param( 'path' );
		while ( ob_get_level() ) { ob_end_clean(); }
		if ( ! Carcin_Migrator_FS::stream( $path ) ) {
			self::log( $req, 404, 0, "path=$path" );
			status_header( 404 );
			echo 'Not found';
		} else {
			self::log( $req, 200, 0, "path=$path" );
		}
		exit;
	}

	public static function fs_push( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		$presigned = $body['presigned'] ?? [];
		if ( ! is_array( $presigned ) || empty( $presigned ) ) {
			return new WP_Error( 'carcin_bad_body', 'presigned map required', [ 'status' => 400 ] );
		}
		$res = Carcin_Migrator_FS::push_to_r2( $presigned );
		$bytes = 0;
		foreach ( $res as $r ) { $bytes += (int) ( $r['bytes'] ?? 0 ); }
		self::log( $req, 200, $bytes, 'files=' . count( $res ) );
		return $res;
	}

	public static function verify( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		$out = [ 'files' => [], 'tables' => [] ];
		foreach ( ( $body['files'] ?? [] ) as $f ) {
			$abs = Carcin_Migrator_FS::resolve( $f['path'] ?? '' );
			if ( ! $abs || ! is_file( $abs ) ) {
				$out['files'][] = [ 'path' => $f['path'], 'status' => 'missing' ];
				continue;
			}
			$actual = hash_file( 'sha256', $abs );
			$out['files'][] = [
				'path'   => $f['path'],
				'status' => hash_equals( $actual, $f['sha256'] ?? '' ) ? 'ok' : 'mismatch',
				'sha256' => $actual,
			];
		}
		foreach ( ( $body['tables'] ?? [] ) as $t ) {
			$c = Carcin_Migrator_DB::checksum( $t['name'] ?? '' );
			// Empty tables checksum to 0. That is a valid, comparable
			// value, so a truthy check would falsely mark two identical
			// empty tables as mismatched.
			$expected = $t['checksum'] ?? null;
			$ok = ( $c !== null && $expected !== null && (string) $c === (string) $expected );
			$out['tables'][] = [
				'name'     => $t['name'],
				'status'   => $ok ? 'ok' : 'mismatch',
				'checksum' => $c,
			];
		}
		self::log( $req, 200 );
		return $out;
	}

	public static function rollback_arm( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		$target = $body['target_url'] ?? '';
		if ( ! filter_var( $target, FILTER_VALIDATE_URL ) ) {
			return new WP_Error( 'carcin_bad_url', 'valid target_url required', [ 'status' => 400 ] );
		}
		Carcin_Migrator_Rollback::arm( $target );
		self::log( $req, 200, 0, "target=$target" );
		return [ 'armed' => true, 'target' => $target ];
	}

	public static function rollback_disarm( WP_REST_Request $req ) {
		Carcin_Migrator_Rollback::disarm();
		self::log( $req, 200 );
		return [ 'armed' => false ];
	}

	public static function token_rotate( WP_REST_Request $req ) {
		$new = Carcin_Migrator_Auth::generate_token();
		Carcin_Migrator_Auth::clear_shown_token();
		self::log( $req, 200 );
		return [ 'token' => $new ];
	}

	public static function self_destruct( WP_REST_Request $req ) {
		self::log( $req, 200 );
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin = plugin_basename( CARCIN_MIGRATOR_FILE );
		deactivate_plugins( $plugin );
		Carcin_Migrator_Auth::on_deactivate();
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS `" . $wpdb->prefix . CARCIN_MIGRATOR_LOG_TABLE . "`" );
		delete_plugins( [ $plugin ] );
		return [ 'gone' => true ];
	}
}
