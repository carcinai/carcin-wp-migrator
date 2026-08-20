<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
global $wpdb;
delete_option( 'carcin_migrator_token_hash' );
delete_option( 'carcin_migrator_token_plain_once' );
delete_option( 'carcin_migrator_ip_allow' );
delete_option( 'carcin_migrator_rollback' );
$wpdb->query( "DROP TABLE IF EXISTS `" . $wpdb->prefix . "carcin_migrator_log`" );
