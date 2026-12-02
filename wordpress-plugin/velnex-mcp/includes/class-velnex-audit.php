<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Audit {
	const OPTION = 'velnex_mcp_audit_log';
	const MAX    = 200;

	public static function log( string $route, string $method ): void {
		if ( ! get_option( 'velnex_mcp_log_enabled', true ) ) {
			return;
		}
		$log   = get_option( self::OPTION, array() );
		$log[] = array(
			'time'   => gmdate( 'c' ),
			'user'   => get_current_user_id(),
			'route'  => $route,
			'method' => $method,
			'ip'     => $_SERVER['REMOTE_ADDR'] ?? '',
		);
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX );
		}
		update_option( self::OPTION, $log, false );
	}
}
