<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPCode bridge — snippets always saved disabled.
 */
class Velnex_Snippets {
	public static function handle( WP_REST_Request $request ) {
		if ( ! self::wpcode_available() ) {
			return new WP_Error(
				'velnex_wpcode_missing',
				'WPCode plugin is not installed/active. Install WPCode yourself to opt in to snippet-based code.',
				array( 'status' => 400 )
			);
		}

		$params = $request->get_json_params();
		$action = $params['action'] ?? '';

		switch ( $action ) {
			case 'create':
				return self::create( $params );
			case 'update':
				return self::update( $params );
			case 'deactivate':
				return self::set_active( (int) ( $params['id'] ?? 0 ), false );
			case 'delete':
				return self::trash( (int) ( $params['id'] ?? 0 ) );
			default:
				return new WP_Error( 'velnex_bad_action', 'action must be create|update|deactivate|delete', array( 'status' => 400 ) );
		}
	}

	private static function wpcode_available(): bool {
		return post_type_exists( 'wpcode' ) || class_exists( 'WPCode' ) || defined( 'WPCODE_VERSION' );
	}

	private static function create( array $params ) {
		$code = (string) ( $params['code'] ?? '' );
		if ( '' === $code ) {
			return new WP_Error( 'velnex_bad_request', 'code required', array( 'status' => 400 ) );
		}
		$title    = sanitize_text_field( $params['title'] ?? 'Velnex snippet' );
		$code_type = sanitize_key( $params['code_type'] ?? 'php' );
		$location  = sanitize_key( $params['location'] ?? 'everywhere' );
		$insert    = sanitize_key( $params['insert_method'] ?? 'auto' );

		if ( 'php' === $code_type ) {
			$code = preg_replace( '/^\s*<\?php\s*/', '', $code );
		}

		$id = wp_insert_post(
			array(
				'post_type'    => 'wpcode',
				'post_title'   => $title,
				'post_content' => $code,
				'post_status'  => 'publish',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		update_post_meta( $id, '_wpcode_auto_insert', 'auto' === $insert ? 1 : 0 );
		update_post_meta( $id, '_wpcode_auto_insert_location', $location );
		update_post_meta( $id, '_wpcode_code_type', $code_type );
		update_post_meta( $id, '_wpcode_active', 0 ); // always disabled
		update_post_meta( $id, '_velnex_managed', 1 );

		$enable_url = admin_url( 'admin.php?page=wpcode-edit&snippet_id=' . $id );

		return array(
			'status'     => 'created_disabled',
			'id'         => $id,
			'enable_url' => $enable_url,
			'message'    => 'Snippet saved disabled. Review and enable it in WPCode via enable_url.',
			'shortcode'  => 'shortcode' === $insert ? '[wpcode id="' . $id . '"]' : null,
		);
	}

	private static function update( array $params ) {
		$id = (int) ( $params['id'] ?? 0 );
		$post = get_post( $id );
		if ( ! $post || 'wpcode' !== $post->post_type ) {
			return new WP_Error( 'velnex_not_found', 'Snippet not found', array( 'status' => 404 ) );
		}
		if ( ! get_post_meta( $id, '_velnex_managed', true ) ) {
			return new WP_Error( 'velnex_not_ours', 'Refused: snippet was not created by Velnex', array( 'status' => 403 ) );
		}

		$data = array( 'ID' => $id );
		if ( isset( $params['title'] ) ) {
			$data['post_title'] = sanitize_text_field( $params['title'] );
		}
		if ( isset( $params['code'] ) ) {
			$code = (string) $params['code'];
			$code_type = sanitize_key( $params['code_type'] ?? get_post_meta( $id, '_wpcode_code_type', true ) ?: 'php' );
			if ( 'php' === $code_type ) {
				$code = preg_replace( '/^\s*<\?php\s*/', '', $code );
			}
			$data['post_content'] = $code;
		}
		$r = wp_update_post( $data, true );
		if ( is_wp_error( $r ) ) {
			return $r;
		}

		if ( isset( $params['location'] ) ) {
			update_post_meta( $id, '_wpcode_auto_insert_location', sanitize_key( $params['location'] ) );
		}
		if ( isset( $params['code_type'] ) ) {
			update_post_meta( $id, '_wpcode_code_type', sanitize_key( $params['code_type'] ) );
		}
		if ( isset( $params['insert_method'] ) ) {
			update_post_meta( $id, '_wpcode_auto_insert', 'auto' === $params['insert_method'] ? 1 : 0 );
		}

		// PHP/universal updates always land disabled.
		$code_type = get_post_meta( $id, '_wpcode_code_type', true );
		if ( in_array( $code_type, array( 'php', 'universal' ), true ) ) {
			update_post_meta( $id, '_wpcode_active', 0 );
		}

		return array(
			'status'     => 'updated',
			'id'         => $id,
			'enable_url' => admin_url( 'admin.php?page=wpcode-edit&snippet_id=' . $id ),
		);
	}

	private static function set_active( int $id, bool $active ) {
		$post = get_post( $id );
		if ( ! $post || 'wpcode' !== $post->post_type ) {
			return new WP_Error( 'velnex_not_found', 'Snippet not found', array( 'status' => 404 ) );
		}
		if ( ! get_post_meta( $id, '_velnex_managed', true ) ) {
			return new WP_Error( 'velnex_not_ours', 'Refused: snippet was not created by Velnex', array( 'status' => 403 ) );
		}
		if ( $active ) {
			return new WP_Error( 'velnex_no_activate', 'Velnex cannot enable snippets — use enable_url in wp-admin', array( 'status' => 403 ) );
		}
		update_post_meta( $id, '_wpcode_active', 0 );
		return array( 'status' => 'deactivated', 'id' => $id );
	}

	private static function trash( int $id ) {
		$post = get_post( $id );
		if ( ! $post || 'wpcode' !== $post->post_type ) {
			return new WP_Error( 'velnex_not_found', 'Snippet not found', array( 'status' => 404 ) );
		}
		if ( ! get_post_meta( $id, '_velnex_managed', true ) ) {
			return new WP_Error( 'velnex_not_ours', 'Refused: snippet was not created by Velnex', array( 'status' => 403 ) );
		}
		update_post_meta( $id, '_wpcode_active', 0 );
		wp_trash_post( $id );
		return array( 'status' => 'trashed', 'id' => $id, 'note' => 'Restorable from WPCode trash' );
	}
}
