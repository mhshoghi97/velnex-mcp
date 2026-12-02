<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Approvals {
	const OPTION = 'velnex_mcp_approvals';
	const TTL    = 3600;

	public static function init(): void {
		add_action( 'admin_post_velnex_approve', array( __CLASS__, 'handle_approve' ) );
		add_action( 'admin_post_velnex_decline', array( __CLASS__, 'handle_decline' ) );
		add_action( 'velnex_mcp_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	public static function create( string $type, array $payload, string $summary ): array {
		$op_id = 'op_' . wp_generate_password( 20, false, false );
		$store = get_option( self::OPTION, array() );
		$store[ $op_id ] = array(
			'id'         => $op_id,
			'type'       => $type,
			'payload'    => $payload,
			'summary'    => $summary,
			'status'     => 'pending',
			'created_at' => time(),
			'user_id'    => get_current_user_id(),
			'result'     => null,
		);
		update_option( self::OPTION, $store, false );

		$approve = admin_url( 'admin-post.php?action=velnex_approve&op_id=' . rawurlencode( $op_id ) );
		$decline = admin_url( 'admin-post.php?action=velnex_decline&op_id=' . rawurlencode( $op_id ) );

		return array(
			'requires_approval' => true,
			'op_id'             => $op_id,
			'approvalOpId'      => $op_id,
			'status'            => 'pending',
			'summary'           => $summary,
			'approval_url'      => wp_nonce_url( $approve, 'velnex_approve_' . $op_id ),
			'decline_url'       => wp_nonce_url( $decline, 'velnex_decline_' . $op_id ),
			'message'           => 'Destructive operation requires user approval in the browser.',
		);
	}

	public static function get( string $op_id ): ?array {
		$store = get_option( self::OPTION, array() );
		return isset( $store[ $op_id ] ) ? $store[ $op_id ] : null;
	}

	public static function set_status( string $op_id, string $status, $result = null ): void {
		$store = get_option( self::OPTION, array() );
		if ( ! isset( $store[ $op_id ] ) ) {
			return;
		}
		$store[ $op_id ]['status'] = $status;
		if ( null !== $result ) {
			$store[ $op_id ]['result'] = $result;
		}
		$store[ $op_id ]['updated_at'] = time();
		update_option( self::OPTION, $store, false );
	}

	public static function handle_approve(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'velnex-mcp' ) );
		}
		$op_id = isset( $_GET['op_id'] ) ? sanitize_text_field( wp_unslash( $_GET['op_id'] ) ) : '';
		check_admin_referer( 'velnex_approve_' . $op_id );

		$op = self::get( $op_id );
		if ( ! $op || 'pending' !== $op['status'] ) {
			wp_die( esc_html__( 'Invalid or expired operation.', 'velnex-mcp' ) );
		}

		self::set_status( $op_id, 'executing' );
		$result = self::execute( $op );
		self::set_status( $op_id, is_wp_error( $result ) ? 'failed' : 'executed', $result );

		wp_safe_redirect( add_query_arg( array( 'velnex_op' => $op_id, 'velnex_status' => is_wp_error( $result ) ? 'failed' : 'ok' ), admin_url() ) );
		exit;
	}

	public static function handle_decline(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'velnex-mcp' ) );
		}
		$op_id = isset( $_GET['op_id'] ) ? sanitize_text_field( wp_unslash( $_GET['op_id'] ) ) : '';
		check_admin_referer( 'velnex_decline_' . $op_id );
		self::set_status( $op_id, 'declined' );
		wp_safe_redirect( admin_url() );
		exit;
	}

	private static function execute( array $op ) {
		$type = $op['type'];
		$payload = $op['payload'];

		if ( 'cli' === $type ) {
			return Velnex_CLI::run_confirmed( $payload['command'] ?? '' );
		}
		if ( 'theme_publish' === $type ) {
			return Velnex_Theme::publish_now();
		}
		return new WP_Error( 'velnex_unknown_op', 'Unknown operation type' );
	}

	public static function cleanup(): void {
		$store = get_option( self::OPTION, array() );
		$now   = time();
		$changed = false;
		foreach ( $store as $id => $op ) {
			if ( ( $now - (int) $op['created_at'] ) > self::TTL ) {
				if ( 'pending' === $op['status'] ) {
					$store[ $id ]['status'] = 'expired';
					$changed = true;
				} elseif ( ( $now - (int) $op['created_at'] ) > self::TTL * 24 ) {
					unset( $store[ $id ] );
					$changed = true;
				}
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, $store, false );
		}
	}
}
