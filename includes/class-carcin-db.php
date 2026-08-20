<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_DB {

	public static function tables() {
		global $wpdb;
		$dbname = DB_NAME;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT TABLE_NAME name, ENGINE engine, TABLE_ROWS rows_est, DATA_LENGTH data_length,
			        INDEX_LENGTH index_length, TABLE_COLLATION collation, CREATE_OPTIONS create_options
			   FROM information_schema.TABLES
			  WHERE TABLE_SCHEMA = %s
			  ORDER BY TABLE_NAME", $dbname
		), ARRAY_A );
		return $rows ?: [];
	}

	public static function schema( $table ) {
		global $wpdb;
		if ( ! self::valid_table( $table ) ) { return null; }
		$row = $wpdb->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N );
		return $row ? $row[1] : null;
	}

	public static function checksum( $table ) {
		global $wpdb;
		if ( ! self::valid_table( $table ) ) { return null; }
		$row = $wpdb->get_row( "CHECKSUM TABLE `$table`", ARRAY_A );
		return $row ? $row['Checksum'] : null;
	}

	public static function dump( $table, $offset = 0, $limit = 1000 ) {
		global $wpdb;
		if ( ! self::valid_table( $table ) ) { return null; }
		$offset = max( 0, (int) $offset );
		$limit  = min( 10000, max( 1, (int) $limit ) );
		$pk = self::primary_key( $table );
		$order = $pk ? "ORDER BY `$pk`" : '';
		$rows = $wpdb->get_results( "SELECT * FROM `$table` $order LIMIT $offset, $limit", ARRAY_A );
		if ( ! $rows ) { return []; }
		$cols = self::binary_columns( $table );
		$out = [];
		foreach ( $rows as $r ) {
			$row = [];
			foreach ( $r as $k => $v ) {
				if ( in_array( $k, $cols, true ) && $v !== null ) {
					$row[ $k . '__b64' ] = base64_encode( $v );
				} else {
					$row[ $k ] = $v;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	protected static function valid_table( $table ) {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) { return false; }
		$found = $wpdb->get_var( $wpdb->prepare(
			"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
			DB_NAME, $table
		) );
		return (bool) $found;
	}

	protected static function primary_key( $table ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
			  WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND CONSTRAINT_NAME = 'PRIMARY'
			  ORDER BY ORDINAL_POSITION LIMIT 1",
			DB_NAME, $table
		), ARRAY_A );
		return $row ? $row['COLUMN_NAME'] : null;
	}

	protected static function binary_columns( $table ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
			  WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
			DB_NAME, $table
		), ARRAY_A );
		$out = [];
		foreach ( $rows as $r ) {
			if ( in_array( strtolower( $r['DATA_TYPE'] ), [ 'blob', 'tinyblob', 'mediumblob', 'longblob', 'binary', 'varbinary' ], true ) ) {
				$out[] = $r['COLUMN_NAME'];
			}
		}
		return $out;
	}

	public static function db_size() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT SUM(DATA_LENGTH+INDEX_LENGTH) FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s",
			DB_NAME
		) );
	}
}
