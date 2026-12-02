<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Elementor {
	public static function list_widgets( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'velnex_forbidden', 'Cannot edit this post', array( 'status' => 403 ) );
		}

		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! $raw ) {
			return new WP_Error( 'velnex_no_elementor', 'No _elementor_data on this post', array( 'status' => 404 ) );
		}
		if ( is_string( $raw ) ) {
			$data = json_decode( $raw, true );
		} else {
			$data = $raw;
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'velnex_bad_json', 'Could not parse _elementor_data', array( 'status' => 400 ) );
		}

		$widgets = array();
		self::walk( $data, $widgets );

		return array(
			'post_id' => $post_id,
			'count'   => count( $widgets ),
			'widgets' => array_slice( $widgets, 0, 200 ),
			'note'    => 'Use content_search/content_edit on meta _elementor_data with exact text snippets.',
		);
	}

	private static function walk( $nodes, array &$out, string $path = '' ): void {
		if ( ! is_array( $nodes ) ) {
			return;
		}
		// Elementor top-level is a list of elements.
		foreach ( $nodes as $i => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$id   = $node['id'] ?? (string) $i;
			$type = $node['elType'] ?? '';
			$widget_type = $node['widgetType'] ?? '';
			$here = $path === '' ? (string) $id : $path . '/' . $id;

			if ( 'widget' === $type || $widget_type ) {
				$settings = $node['settings'] ?? array();
				$text     = self::extract_text( $settings );
				$out[]    = array(
					'id'          => $id,
					'elType'      => $type,
					'widgetType'  => $widget_type,
					'path'        => $here,
					'text_preview'=> mb_substr( $text, 0, 160 ),
				);
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				self::walk( $node['elements'], $out, $here );
			}
		}
	}

	private static function extract_text( $settings ): string {
		if ( ! is_array( $settings ) ) {
			return '';
		}
		$parts = array();
		foreach ( array( 'title', 'editor', 'text', 'description', 'caption', 'html' ) as $k ) {
			if ( ! empty( $settings[ $k ] ) && is_string( $settings[ $k ] ) ) {
				$parts[] = wp_strip_all_tags( $settings[ $k ] );
			}
		}
		return trim( implode( ' · ', $parts ) );
	}
}
