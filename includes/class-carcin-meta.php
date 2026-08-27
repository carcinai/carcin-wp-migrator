<?php
/**
 * Expose page-builder layout meta over the core REST API.
 *
 * WHY THIS EXISTS
 * ---------------
 * WordPress writes post meta over REST only for keys registered with
 * `show_in_rest`. Divi does not register its LAYOUT keys, so a site with Divi
 * active cannot have its sidebar setting changed through the REST API at all
 * — the request succeeds, WordPress silently drops the key, and the page is
 * unchanged. Verified live against dev1.ad-apt.com on 2026-08-27: a stock
 * Divi site exposes only
 *
 *     _et_pb_use_builder, _et_pb_old_content, _et_gb_content_width
 *
 * `_et_pb_page_layout` — the Right/Left/No Sidebar/Full Width control — is
 * absent, which is exactly the setting people ask an agent to change and are
 * then told to go do by hand.
 *
 * Registering the key here does not change Divi's behaviour or storage. It
 * only makes an existing meta value readable and writable through the API
 * WordPress already ships, for users who already have permission to edit the
 * post.
 *
 * SECURITY
 * --------
 * Every key below is PROTECTED meta (leading underscore). WordPress refuses to
 * expose protected meta over REST unless an explicit `auth_callback` is given,
 * and the default callback for protected keys denies everyone. Ours defers to
 * `edit_post` for the specific post, so exposure never widens who can change
 * what — it only changes which interface they can do it through. An
 * Author who cannot edit a page through wp-admin cannot edit it through this
 * either.
 *
 * The allowlist is deliberate. Registering meta wholesale would expose keys
 * plugins assume are private, including ones holding credentials or
 * serialized state, and `show_in_rest` on an unknown shape is a data leak
 * rather than a feature.
 *
 * @package Carcin_Migrator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Carcin_Migrator_Meta {

	/**
	 * Keys we expose, with the value shape REST should enforce.
	 *
	 * Divi stores all of these as strings, including the booleans ('on'/'off'),
	 * which is why `type` is string throughout — declaring a boolean here would
	 * make REST coerce 'off' to true and silently corrupt the setting.
	 */
	const KEYS = array(
		// The sidebar control. Values: et_right_sidebar, et_left_sidebar,
		// et_no_sidebar, et_full_width_page.
		'_et_pb_page_layout'    => 'string',
		// Whether the Divi builder is active for this post ('on'/'off').
		// Divi already exposes this one; registering it again is harmless and
		// keeps the set self-describing if Divi ever stops.
		'_et_pb_use_builder'    => 'string',
		// Dot navigation down the side of a fullwidth page ('on'/'off').
		'_et_pb_side_nav'       => 'string',
		// Hide the site navigation on this post ('on'/'off').
		'_et_pb_post_hide_nav'  => 'string',
		// Show or hide the post title ('on'/'off').
		'_et_pb_show_title'     => 'string',
	);

	/**
	 * Post types that can carry a Divi layout.
	 *
	 * `project` is Divi's own portfolio CPT. Registering against a post type
	 * that does not exist is harmless — WordPress stores the registration and
	 * it simply never applies.
	 */
	const POST_TYPES = array( 'page', 'post', 'project' );

	/**
	 * Hooked on `init`, which is where post meta must be registered: earlier
	 * and post types are not registered yet, later and the REST controller has
	 * already built its schema.
	 */
	public static function register() {
		foreach ( self::POST_TYPES as $post_type ) {
			foreach ( self::KEYS as $key => $type ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'type'              => $type,
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => 'sanitize_text_field',
						'auth_callback'     => array( __CLASS__, 'can_edit' ),
					)
				);
			}
		}
	}

	/**
	 * Defer entirely to the post's own edit capability.
	 *
	 * ⚠️ Do NOT relax this to a bare `edit_posts`. That is a general
	 * capability an Author holds, and it would let them rewrite the layout of
	 * pages they cannot otherwise touch — a privilege escalation introduced by
	 * a plugin whose stated job is migration.
	 *
	 * @param bool   $allowed  Unused; WordPress passes the running default.
	 * @param string $meta_key Unused; each key is registered separately.
	 * @param int    $post_id  The post being edited.
	 * @return bool
	 */
	public static function can_edit( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	}
}
