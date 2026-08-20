<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_Admin {

	public static function menu() {
		add_management_page(
			'Carcin Migrator',
			'Carcin Migrator',
			'manage_options',
			'carcin-migrator',
			[ __CLASS__, 'render' ]
		);
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$raw = get_option( CARCIN_MIGRATOR_TOKEN_SHOWN_OPT );
		if ( ! $raw ) { return; }
		$url = admin_url( 'tools.php?page=carcin-migrator' );
		echo '<div class="notice notice-warning is-dismissible"><p><strong>Carcin Migrator activated.</strong> '
			. 'Copy your one-time API token from the <a href="' . esc_url( $url ) . '">Carcin Migrator settings page</a> and share it with your Carcin operator. This token will disappear once viewed.</p></div>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Nope.' ); }
		$raw = Carcin_Migrator_Auth::consume_shown_token();
		$rollback = get_option( 'carcin_migrator_rollback' );
		$ip_allow = get_option( 'carcin_migrator_ip_allow', '' );

		if ( isset( $_POST['carcin_ip_allow'] ) && check_admin_referer( 'carcin_admin' ) ) {
			$ip_allow = sanitize_text_field( wp_unslash( $_POST['carcin_ip_allow'] ) );
			update_option( 'carcin_migrator_ip_allow', $ip_allow, false );
			echo '<div class="notice notice-success"><p>IP allowlist saved.</p></div>';
		}

		$rotate_url = wp_nonce_url( admin_url( 'admin-post.php?action=carcin_migrator_rotate' ), 'carcin_rotate' );
		$base = esc_url( rest_url( CARCIN_MIGRATOR_NS ) );
		?>
		<div class="wrap">
			<h1>Carcin Migrator</h1>
			<p>This plugin exposes a REST API that lets Carcin lift this WordPress site to Cloudflare. Deactivate after cutover.</p>

			<h2>API base</h2>
			<p><code><?php echo $base; ?></code></p>

			<h2>API token</h2>
			<?php if ( $raw ) : ?>
				<p><strong>Copy this token now — it will not be shown again:</strong></p>
				<p><input type="text" readonly value="<?php echo esc_attr( $raw ); ?>" style="width:100%;font-family:monospace;font-size:14px;padding:8px" onclick="this.select()"></p>
				<?php Carcin_Migrator_Auth::clear_shown_token(); ?>
			<?php else : ?>
				<p>Token has already been retrieved. Rotate it if you need a new one:</p>
				<p><a class="button button-secondary" href="<?php echo esc_url( $rotate_url ); ?>" onclick="return confirm('Rotate token? The current token will stop working immediately.')">Rotate token</a></p>
			<?php endif; ?>

			<h2>IP allowlist (optional)</h2>
			<form method="post">
				<?php wp_nonce_field( 'carcin_admin' ); ?>
				<p>Comma-separated IPs or CIDR blocks. Leave blank to allow any IP with a valid token.</p>
				<p><input name="carcin_ip_allow" type="text" style="width:100%" value="<?php echo esc_attr( $ip_allow ); ?>" placeholder="203.0.113.5, 198.51.100.0/24"></p>
				<p><button class="button button-primary">Save</button></p>
			</form>

			<h2>Rollback</h2>
			<p>Status: <strong><?php echo $rollback ? 'ARMED — redirecting to ' . esc_html( $rollback ) : 'Disarmed'; ?></strong></p>
			<p>Rollback is armed/disarmed via the REST API by the Carcin operator.</p>

			<h2>Curl smoke test</h2>
			<pre style="background:#f6f7f7;padding:12px;overflow:auto">curl -H "Authorization: Bearer &lt;token&gt;" "<?php echo $base; ?>/status"</pre>
		</div>
		<?php
	}

	public static function handle_rotate() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Nope.' ); }
		check_admin_referer( 'carcin_rotate' );
		Carcin_Migrator_Auth::generate_token();
		wp_redirect( admin_url( 'tools.php?page=carcin-migrator' ) );
		exit;
	}
}
