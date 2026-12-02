<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Auth {
	public static function can_manage(): bool {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	private static function after_auth( string $route ) {
		$rl = Velnex_Rate_Limit::check();
		if ( is_wp_error( $rl ) ) {
			return $rl;
		}
		Velnex_Audit::log( $route, $_SERVER['REQUEST_METHOD'] ?? 'GET' );
		return true;
	}

	public static function permission_manage(): bool|WP_Error {
		if ( ! self::can_manage() ) {
			return new WP_Error(
				'velnex_forbidden',
				__( 'Administrator capability required for Velnex MCP.', 'velnex-mcp' ),
				array( 'status' => 403 )
			);
		}
		return self::after_auth( 'manage' );
	}

	public static function permission_edit_posts(): bool|WP_Error {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'velnex_forbidden',
				__( 'edit_posts capability required.', 'velnex-mcp' ),
				array( 'status' => 403 )
			);
		}
		return self::after_auth( 'edit_posts' );
	}
}
