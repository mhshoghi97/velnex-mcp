<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Uploads {
	const OPTION = 'velnex_mcp_uploads';
	const TTL    = 1800; // 30 minutes

	public static function init(): void {
		add_action( 'admin_post_nopriv_velnex_upload', array( __CLASS__, 'handle_browser_upload' ) );
		add_action( 'admin_post_velnex_upload', array( __CLASS__, 'handle_browser_upload' ) );
		add_action( 'velnex_mcp_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	public static function request( WP_REST_Request $request ) {
		$params    = $request->get_json_params();
		$max_files = min( 20, max( 1, (int) ( $params['max_files'] ?? 5 ) ) );
		$upload_id = 'up_' . wp_generate_password( 20, false, false );
		$token     = wp_generate_password( 32, false, false );

		$store = get_option( self::OPTION, array() );
		$store[ $upload_id ] = array(
			'id'         => $upload_id,
			'token'      => $token,
			'max_files'  => $max_files,
			'files'      => array(),
			'created_at' => time(),
			'user_id'    => get_current_user_id(),
			'status'     => 'waiting',
		);
		update_option( self::OPTION, $store, false );

		$url = add_query_arg(
			array(
				'action'    => 'velnex_upload',
				'upload_id' => $upload_id,
				'token'     => $token,
			),
			admin_url( 'admin-post.php' )
		);

		return array(
			'upload_id'  => $upload_id,
			'upload_url' => $url,
			'expires_in' => self::TTL,
			'max_files'  => $max_files,
			'message'    => 'Share upload_url with the user. Poll check_upload until status=ready.',
		);
	}

	public static function status( WP_REST_Request $request ) {
		$id    = $request['upload_id'];
		$store = get_option( self::OPTION, array() );
		if ( empty( $store[ $id ] ) ) {
			return new WP_Error( 'velnex_not_found', 'Unknown or expired upload_id', array( 'status' => 404 ) );
		}
		$row = $store[ $id ];
		if ( ( time() - (int) $row['created_at'] ) > self::TTL ) {
			$row['status'] = 'expired';
		} elseif ( ! empty( $row['files'] ) ) {
			$row['status'] = 'ready';
		} else {
			$row['status'] = 'waiting';
		}

		$files = array();
		foreach ( $row['files'] as $f ) {
			$files[] = array(
				'name'        => $f['name'],
				'staging_url' => $f['url'],
				'attachment_id' => $f['attachment_id'] ?? null,
			);
		}

		return array(
			'upload_id' => $id,
			'status'    => $row['status'],
			'files'     => $files,
			'count'     => count( $files ),
			'hint'      => 'ready' === $row['status']
				? 'Pass each staging_url to upload_media (or use attachment_id directly in content).'
				: null,
		);
	}

	public static function handle_browser_upload(): void {
		$upload_id = isset( $_REQUEST['upload_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['upload_id'] ) ) : '';
		$token     = isset( $_REQUEST['token'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['token'] ) ) : '';
		$store     = get_option( self::OPTION, array() );
		if ( empty( $store[ $upload_id ] ) || ! hash_equals( $store[ $upload_id ]['token'], $token ) ) {
			wp_die( esc_html__( 'Invalid or expired upload link.', 'velnex-mcp' ) );
		}
		$row = &$store[ $upload_id ];
		if ( ( time() - (int) $row['created_at'] ) > self::TTL ) {
			wp_die( esc_html__( 'Upload link expired.', 'velnex-mcp' ) );
		}

		if ( 'POST' === $_SERVER['REQUEST_METHOD'] && ! empty( $_FILES['velnex_files'] ) ) {
			check_admin_referer( 'velnex_upload_' . $upload_id );
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';

			$files = $_FILES['velnex_files'];
			$count = is_array( $files['name'] ) ? count( $files['name'] ) : 0;
			for ( $i = 0; $i < $count; $i++ ) {
				if ( count( $row['files'] ) >= (int) $row['max_files'] ) {
					break;
				}
				if ( UPLOAD_ERR_OK !== (int) $files['error'][ $i ] ) {
					continue;
				}
				$file = array(
					'name'     => $files['name'][ $i ],
					'type'     => $files['type'][ $i ],
					'tmp_name' => $files['tmp_name'][ $i ],
					'error'    => $files['error'][ $i ],
					'size'     => $files['size'][ $i ],
				);
				$overrides = array( 'test_form' => false );
				$move      = wp_handle_upload( $file, $overrides );
				if ( isset( $move['error'] ) ) {
					continue;
				}
				$attachment = array(
					'post_mime_type' => $move['type'],
					'post_title'     => sanitize_file_name( pathinfo( $move['file'], PATHINFO_FILENAME ) ),
					'post_content'   => '',
					'post_status'    => 'inherit',
				);
				$attach_id = wp_insert_attachment( $attachment, $move['file'] );
				if ( ! is_wp_error( $attach_id ) ) {
					$meta = wp_generate_attachment_metadata( $attach_id, $move['file'] );
					wp_update_attachment_metadata( $attach_id, $meta );
					$row['files'][] = array(
						'name'          => basename( $move['file'] ),
						'url'           => $move['url'],
						'attachment_id' => $attach_id,
					);
				}
			}
			update_option( self::OPTION, $store, false );
			echo '<!doctype html><html><body style="font-family:system-ui;padding:2rem"><h1>Velnex upload</h1><p>Uploaded ' . esc_html( (string) count( $row['files'] ) ) . ' file(s). You can close this tab.</p></body></html>';
			exit;
		}

		// Form.
		$action = esc_url( admin_url( 'admin-post.php' ) );
		$nonce  = wp_nonce_field( 'velnex_upload_' . $upload_id, '_wpnonce', true, false );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>Velnex Upload</title></head>';
		echo '<body style="font-family:system-ui;max-width:480px;margin:3rem auto;padding:0 1rem">';
		echo '<h1>Upload images</h1><p>Select up to ' . (int) $row['max_files'] . ' images for Velnex MCP.</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . $action . '">';
		echo '<input type="hidden" name="action" value="velnex_upload" />';
		echo '<input type="hidden" name="upload_id" value="' . esc_attr( $upload_id ) . '" />';
		echo '<input type="hidden" name="token" value="' . esc_attr( $token ) . '" />';
		echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><input type="file" name="velnex_files[]" accept="image/*,.svg" multiple required /></p>';
		echo '<p><button type="submit" style="padding:.6rem 1.2rem">Upload</button></p></form></body></html>';
		exit;
	}

	public static function cleanup(): void {
		$store   = get_option( self::OPTION, array() );
		$now     = time();
		$changed = false;
		foreach ( $store as $id => $row ) {
			if ( ( $now - (int) $row['created_at'] ) > self::TTL * 2 ) {
				unset( $store[ $id ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, $store, false );
		}
	}
}
