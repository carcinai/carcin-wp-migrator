<?php
/**
 * Plugin Name: Carcin Migrator
 * Plugin URI:  https://carcin.app
 * Description: One-shot migration tool. Exposes an authenticated REST API that lets Carcin lift this WordPress site onto Cloudflare (R2 + D1 + Workers). Deactivate after cutover.
 * Version:     0.1.0
 * Author:      Carcin
 * Author URI:  https://carcin.app
 * License:     GPL-2.0-or-later
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CARCIN_MIGRATOR_VERSION', '0.1.0' );
define( 'CARCIN_MIGRATOR_FILE', __FILE__ );
define( 'CARCIN_MIGRATOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARCIN_MIGRATOR_NS', 'carcin/v1' );
define( 'CARCIN_MIGRATOR_TOKEN_OPT', 'carcin_migrator_token_hash' );
define( 'CARCIN_MIGRATOR_TOKEN_SHOWN_OPT', 'carcin_migrator_token_plain_once' );
define( 'CARCIN_MIGRATOR_LOG_TABLE', 'carcin_migrator_log' );

require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-auth.php';
require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-log.php';
require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-fs.php';
require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-db.php';
require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-manifest.php';
require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-rest.php';
require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-admin.php';
require_once CARCIN_MIGRATOR_DIR . 'includes/class-carcin-rollback.php';

register_activation_hook( __FILE__, [ 'Carcin_Migrator_Auth', 'on_activate' ] );
register_deactivation_hook( __FILE__, [ 'Carcin_Migrator_Auth', 'on_deactivate' ] );

add_action( 'rest_api_init', [ 'Carcin_Migrator_REST', 'register_routes' ] );
add_action( 'admin_menu', [ 'Carcin_Migrator_Admin', 'menu' ] );
add_action( 'admin_notices', [ 'Carcin_Migrator_Admin', 'notices' ] );
add_action( 'admin_post_carcin_migrator_rotate', [ 'Carcin_Migrator_Admin', 'handle_rotate' ] );
add_action( 'template_redirect', [ 'Carcin_Migrator_Rollback', 'maybe_redirect' ] );
