<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Rate_Limit {
	const TRANSIENT_PREFIX = 'velnex_rl_';

	public static function check(): true|WP_Error {
		$enabled = (bool) get_option( 'velnex_mcp_rate_limit_enabled', true );
		if ( ! $enabled ) {
			return true;
		}
		$limit  = max( 30, (int) get_option( 'velnex_mcp_rate_limit', 120 ) ); // per minute
		$user   = get_current_user_id();
		$key    = self::TRANSIENT_PREFIX . $user . '_' . gmdate( 'YmdHi' );
		$count  = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error(
				'velnex_rate_limited',
				sprintf( 'Rate limit exceeded (%d requests/minute). Slow down or raise the limit in Velnex settings.', $limit ),
				array( 'status' => 429 )
			);
		}
		set_transient( $key, $count + 1, 120 );
		return true;
	}
}
