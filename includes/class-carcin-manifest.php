<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_Manifest {

	public static function build() {
		global $wp_version;
		$theme = wp_get_theme();
		$parent = $theme->parent();
		$active_plugins = (array) get_option( 'active_plugins', [] );
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins = get_plugins();
		$plugins = [];
		foreach ( $all_plugins as $file => $meta ) {
			$plugins[] = [
				'file'    => $file,
				'name'    => $meta['Name'] ?? '',
				'version' => $meta['Version'] ?? '',
				'author'  => $meta['Author'] ?? '',
				'uri'     => $meta['PluginURI'] ?? '',
				'active'  => in_array( $file, $active_plugins, true ),
			];
		}

		$users = get_users( [ 'fields' => [ 'ID', 'user_login', 'user_email', 'display_name', 'user_registered' ] ] );
		$users_out = [];
		foreach ( $users as $u ) {
			$roles = ( new WP_User( $u->ID ) )->roles;
			$users_out[] = [
				'id'         => (int) $u->ID,
				'login'      => $u->user_login,
				'email'      => $u->user_email,
				'name'       => $u->display_name,
				'registered' => $u->user_registered,
				'roles'      => $roles,
			];
		}

		$post_types = [];
		foreach ( get_post_types( [], 'objects' ) as $pt ) {
			$post_types[] = [
				'name'         => $pt->name,
				'label'        => $pt->label,
				'public'       => $pt->public,
				'_builtin'     => $pt->_builtin,
				'hierarchical' => $pt->hierarchical,
				'rest_base'    => $pt->rest_base,
			];
		}

		$taxonomies = [];
		foreach ( get_taxonomies( [], 'objects' ) as $t ) {
			$taxonomies[] = [
				'name'         => $t->name,
				'label'        => $t->label,
				'object_type'  => $t->object_type,
				'hierarchical' => $t->hierarchical,
				'_builtin'     => $t->_builtin,
			];
		}

		$menus = [];
		foreach ( wp_get_nav_menus() as $m ) {
			$menus[] = [
				'id'    => $m->term_id,
				'name'  => $m->name,
				'slug'  => $m->slug,
				'count' => $m->count,
				'items' => wp_get_nav_menu_items( $m->term_id ),
			];
		}

		$options_keys = [
			'siteurl','home','blogname','blogdescription','admin_email','template','stylesheet',
			'timezone_string','gmt_offset','date_format','time_format','start_of_week',
			'permalink_structure','WPLANG','blog_charset','posts_per_page','default_category',
			'active_plugins','sidebars_widgets','rewrite_rules','show_on_front','page_on_front','page_for_posts',
			'uploads_use_yearmonth_folders','thumbnail_size_w','thumbnail_size_h','medium_size_w','medium_size_h',
			'large_size_w','large_size_h','users_can_register','default_role',
		];
		$options = [];
		foreach ( $options_keys as $k ) { $options[ $k ] = get_option( $k ); }

		$mu = [];
		if ( defined( 'WPMU_PLUGIN_DIR' ) && is_dir( WPMU_PLUGIN_DIR ) ) {
			foreach ( glob( WPMU_PLUGIN_DIR . '/*.php' ) as $f ) {
				$mu[] = basename( $f );
			}
		}
		$dropins = [];
		foreach ( [ 'advanced-cache.php','object-cache.php','db.php','install.php','maintenance.php','sunrise.php' ] as $d ) {
			$p = WP_CONTENT_DIR . '/' . $d;
			if ( file_exists( $p ) ) {
				$dropins[] = [ 'name' => $d, 'size' => filesize( $p ), 'sha256' => hash_file( 'sha256', $p ) ];
			}
		}

		return [
			'plugin_version' => CARCIN_MIGRATOR_VERSION,
			'generated_at'   => gmdate( 'c' ),
			'wp' => [
				'version'      => $wp_version,
				'php_version'  => PHP_VERSION,
				'mysql_version'=> $GLOBALS['wpdb']->db_version(),
				'multisite'    => is_multisite(),
				'abspath'      => ABSPATH,
				'content_dir'  => str_replace( ABSPATH, '', WP_CONTENT_DIR ),
				'plugin_dir'   => str_replace( ABSPATH, '', WP_PLUGIN_DIR ),
			],
			'theme' => [
				'stylesheet' => $theme->get_stylesheet(),
				'template'   => $theme->get_template(),
				'name'       => $theme->get( 'Name' ),
				'version'    => $theme->get( 'Version' ),
				'parent'     => $parent ? [ 'name' => $parent->get( 'Name' ), 'version' => $parent->get( 'Version' ), 'template' => $parent->get_template() ] : null,
			],
			'plugins'    => $plugins,
			'users'      => $users_out,
			'post_types' => $post_types,
			'taxonomies' => $taxonomies,
			'menus'      => $menus,
			'options'    => $options,
			'mu_plugins' => $mu,
			'dropins'    => $dropins,
		];
	}
}
