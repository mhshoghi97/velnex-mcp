<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Admin {
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_notices', array( __CLASS__, 'approval_notice' ) );
	}

	public static function menu(): void {
		add_options_page(
			'Velnex MCP',
			'Velnex MCP',
			'manage_options',
			'velnex-mcp',
			array( __CLASS__, 'render' )
		);
	}

	public static function register_settings(): void {
		register_setting( 'velnex_mcp', 'velnex_mcp_rate_limit_enabled', array( 'type' => 'boolean', 'default' => true ) );
		register_setting( 'velnex_mcp', 'velnex_mcp_rate_limit', array( 'type' => 'integer', 'default' => 120 ) );
		register_setting( 'velnex_mcp', 'velnex_mcp_bypass_approvals', array( 'type' => 'boolean', 'default' => false ) );
		register_setting( 'velnex_mcp', 'velnex_mcp_log_enabled', array( 'type' => 'boolean', 'default' => true ) );
	}

	public static function approval_notice(): void {
		if ( empty( $_GET['velnex_op'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$status = isset( $_GET['velnex_status'] ) ? sanitize_text_field( wp_unslash( $_GET['velnex_status'] ) ) : ''; // phpcs:ignore
		$class  = 'ok' === $status ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>Velnex operation ' . esc_html( $status ) . '.</p></div>';
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$draft = class_exists( 'Velnex_Theme' ) ? Velnex_Theme::get_draft() : null;
		?>
		<div class="wrap">
			<h1>Velnex MCP</h1>
			<p>Bridge for ChatGPT, Cursor, and other MCP clients. Version <strong><?php echo esc_html( VELNEX_MCP_VERSION ); ?></strong></p>

			<div class="card" style="max-width:720px;padding:1rem 1.25rem;margin:1rem 0">
				<h2>Connection</h2>
				<ol>
					<li>Create an <strong>Application Password</strong> (Users → Profile) named <code>Velnex MCP</code>.</li>
					<li>In Cursor / ChatGPT point the MCP server at this site with that username + password.</li>
					<li>Call <code>health_check</code> or open <code><?php echo esc_html( rest_url( 'velnex/v1/health' ) ); ?></code> (authenticated).</li>
				</ol>
				<p><strong>REST namespace:</strong> <code><?php echo esc_html( rest_url( 'velnex/v1/' ) ); ?></code></p>
				<p><strong>Draft theme:</strong> <?php echo $draft ? esc_html( 'active (' . ( $draft['type'] ?? '' ) . ')' ) : 'none'; ?></p>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'velnex_mcp' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Rate limiting</th>
						<td>
							<label><input type="checkbox" name="velnex_mcp_rate_limit_enabled" value="1" <?php checked( get_option( 'velnex_mcp_rate_limit_enabled', true ) ); ?> /> Enable</label>
							<p>
								<label>Requests / minute
									<input type="number" min="30" max="5000" name="velnex_mcp_rate_limit" value="<?php echo esc_attr( (string) get_option( 'velnex_mcp_rate_limit', 120 ) ); ?>" />
								</label>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Dangerously bypass approvals</th>
						<td>
							<label><input type="checkbox" name="velnex_mcp_bypass_approvals" value="1" <?php checked( get_option( 'velnex_mcp_bypass_approvals', false ) ); ?> /> Skip browser approval for gated CLI (not recommended)</label>
						</td>
					</tr>
					<tr>
						<th scope="row">Audit log</th>
						<td>
							<label><input type="checkbox" name="velnex_mcp_log_enabled" value="1" <?php checked( get_option( 'velnex_mcp_log_enabled', true ) ); ?> /> Log Velnex REST actions to options</label>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Save settings' ); ?>
			</form>
		</div>
		<?php
	}
}
