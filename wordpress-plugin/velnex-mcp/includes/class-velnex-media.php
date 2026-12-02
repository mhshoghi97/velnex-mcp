<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Media {
	public static function upload_from_url( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$url    = esc_url_raw( $params['url'] ?? '' );
		if ( ! $url || ! preg_match( '#^https?://#i', $url ) ) {
			return new WP_Error( 'velnex_bad_url', 'Public http(s) URL required', array( 'status' => 400 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$path = wp_parse_url( $url, PHP_URL_PATH );
		$name = $path ? basename( $path ) : 'upload.bin';
		$name = sanitize_file_name( $name );
		if ( ! pathinfo( $name, PATHINFO_EXTENSION ) ) {
			$name .= '.jpg';
		}

		$file_array = array(
			'name'     => $name,
			'tmp_name' => $tmp,
		);

		$post_id = isset( $params['post_id'] ) ? (int) $params['post_id'] : 0;
		$id      = media_handle_sideload( $file_array, $post_id );

		if ( is_wp_error( $id ) ) {
			@unlink( $tmp );
			return $id;
		}

		if ( ! empty( $params['alt_text'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $params['alt_text'] ) );
		}
		if ( ! empty( $params['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => sanitize_text_field( $params['title'] ),
				)
			);
		}
		if ( $post_id ) {
			set_post_thumbnail( $post_id, $id );
		}

		$src = wp_get_attachment_url( $id );
		$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
		$block = sprintf(
			"<!-- wp:image {\"id\":%d,\"sizeSlug\":\"large\"} -->\n<figure class=\"wp-block-image size-large\"><img src=\"%s\" alt=\"%s\" class=\"wp-image-%d\"/></figure>\n<!-- /wp:image -->",
			$id,
			esc_url( $src ),
			esc_attr( $alt ),
			$id
		);

		return array(
			'id'          => $id,
			'url'         => $src,
			'alt_text'    => $alt,
			'post_id'     => $post_id ?: null,
			'image_block' => $block,
		);
	}

	public static function page_html( WP_REST_Request $request ) {
		$params   = $request->get_json_params();
		$url      = esc_url_raw( $params['url'] ?? home_url( '/' ) );
		$selector = isset( $params['selector'] ) ? trim( (string) $params['selector'] ) : '';
		$max      = min( 200000, max( 1000, (int) ( $params['max_length'] ?? 50000 ) ) );

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$url_host  = wp_parse_url( $url, PHP_URL_HOST );
		$same_site = $site_host && $url_host && strtolower( $site_host ) === strtolower( $url_host );

		if ( $same_site ) {
			$path = wp_parse_url( $url, PHP_URL_PATH ) ?: '/';
			$query = wp_parse_url( $url, PHP_URL_QUERY );
			$req_uri = $path . ( $query ? '?' . $query : '' );
			$response = wp_remote_get(
				home_url( $req_uri ),
				array(
					'timeout' => 30,
					'headers' => array( 'User-Agent' => 'Velnex-MCP/' . VELNEX_MCP_VERSION ),
				)
			);
		} else {
			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 30,
					'headers' => array( 'User-Agent' => 'Velnex-MCP/' . VELNEX_MCP_VERSION ),
				)
			);
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$html = wp_remote_retrieve_body( $response );
		$notice = null;

		if ( $selector && $html ) {
			$extracted = self::extract_selector( $html, $selector );
			if ( null === $extracted ) {
				$notice = 'Selector unmatched; returning full page.';
			} else {
				$html = $extracted;
			}
		}

		if ( strlen( $html ) > $max ) {
			$html   = substr( $html, 0, $max ) . "\n<!-- truncated -->";
			$notice = trim( ( $notice ? $notice . ' ' : '' ) . 'Truncated to max_length.' );
		}

		return array(
			'url'    => $url,
			'html'   => $html,
			'notice' => $notice,
			'via'    => 'velnex_plugin',
		);
	}

	private static function extract_selector( string $html, string $selector ): ?string {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		$prev = libxml_use_internal_errors( true );
		$dom  = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xpath = new DOMXPath( $dom );

		if ( preg_match( '/^#([A-Za-z][\w-]*)$/', $selector, $m ) ) {
			$nodes = $xpath->query( '//*[@id="' . $m[1] . '"]' );
		} elseif ( preg_match( '/^\.([A-Za-z][\w-]*)$/', $selector, $m ) ) {
			$nodes = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " ' . $m[1] . ' ")]' );
		} elseif ( preg_match( '/^[A-Za-z][\w-]*$/', $selector ) ) {
			$nodes = $xpath->query( '//' . $selector );
		} else {
			return null;
		}

		if ( ! $nodes || 0 === $nodes->length ) {
			return null;
		}
		return $dom->saveHTML( $nodes->item( 0 ) );
	}
}
