<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Content {
	public static function resolve_value( array $params ) {
		$type = $params['target_type'] ?? '';
		if ( 'post' === $type ) {
			$post_id = (int) ( $params['post_id'] ?? 0 );
			$field   = $params['field'] ?? 'post_content';
			$allowed = array( 'post_content', 'post_excerpt', 'post_title' );
			if ( ! in_array( $field, $allowed, true ) ) {
				return new WP_Error( 'velnex_bad_field', 'Invalid post field', array( 'status' => 400 ) );
			}
			$post = get_post( $post_id );
			if ( ! $post ) {
				return new WP_Error( 'velnex_not_found', 'Post not found', array( 'status' => 404 ) );
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return new WP_Error( 'velnex_forbidden', 'Cannot edit this post', array( 'status' => 403 ) );
			}
			return array(
				'value'  => $post->$field,
				'saver'  => static function ( $new ) use ( $post_id, $field ) {
					return wp_update_post(
						array(
							'ID'   => $post_id,
							$field => $new,
						),
						true
					);
				},
			);
		}

		if ( 'meta' === $type ) {
			$post_id  = (int) ( $params['post_id'] ?? 0 );
			$meta_key = sanitize_text_field( $params['meta_key'] ?? '' );
			if ( ! $post_id || '' === $meta_key ) {
				return new WP_Error( 'velnex_bad_request', 'post_id and meta_key required', array( 'status' => 400 ) );
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return new WP_Error( 'velnex_forbidden', 'Cannot edit this post', array( 'status' => 403 ) );
			}
			$value = get_post_meta( $post_id, $meta_key, true );
			if ( is_array( $value ) || is_object( $value ) ) {
				// Prefer JSON strings for builders; refuse raw PHP serialized arrays we can't safely patch as text.
				if ( ! is_string( $value ) ) {
					$encoded = wp_json_encode( $value );
					if ( false === $encoded ) {
						return new WP_Error( 'velnex_serialized', 'Serialized/complex meta cannot be edited as text', array( 'status' => 400 ) );
					}
					$value = $encoded;
					$as_json = true;
				} else {
					$as_json = false;
				}
			} else {
				$as_json = false;
				$value   = (string) $value;
			}
			return array(
				'value' => $value,
				'saver' => static function ( $new ) use ( $post_id, $meta_key, $as_json ) {
					if ( $as_json ) {
						$decoded = json_decode( $new, true );
						if ( JSON_ERROR_NONE === json_last_error() ) {
							$new = $decoded;
						}
					}
					update_post_meta( $post_id, $meta_key, $new );
					return true;
				},
			);
		}

		if ( 'option' === $type ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'velnex_forbidden', 'manage_options required', array( 'status' => 403 ) );
			}
			$name = sanitize_text_field( $params['option_name'] ?? '' );
			if ( '' === $name || in_array( $name, array( 'siteurl', 'home', 'admin_email' ), true ) ) {
				return new WP_Error( 'velnex_bad_option', 'Invalid or protected option', array( 'status' => 400 ) );
			}
			$value = get_option( $name );
			if ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'velnex_serialized', 'Complex options cannot be edited as text', array( 'status' => 400 ) );
			}
			return array(
				'value' => (string) $value,
				'saver' => static function ( $new ) use ( $name ) {
					update_option( $name, $new );
					return true;
				},
			);
		}

		return new WP_Error( 'velnex_bad_type', 'target_type must be post|meta|option', array( 'status' => 400 ) );
	}

	public static function edit( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$resolved = self::resolve_value( $params );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$old = (string) ( $params['old_content'] ?? '' );
		$new = (string) ( $params['new_content'] ?? '' );
		$replace_all = ! empty( $params['replace_all'] );
		$whole_word  = ! empty( $params['whole_word'] );
		$value = (string) $resolved['value'];

		if ( '' === $old ) {
			return new WP_Error( 'velnex_bad_request', 'old_content required', array( 'status' => 400 ) );
		}

		$needle = $old;
		if ( $whole_word ) {
			$pattern = '/\b' . preg_quote( $old, '/' ) . '\b/u';
			$count   = preg_match_all( $pattern, $value );
			if ( ! $count ) {
				return array( 'status' => 'no_match', 'replaced' => 0 );
			}
			if ( ! $replace_all && $count > 1 ) {
				return array( 'status' => 'multiple_matches', 'count' => $count, 'hint' => 'Add context or set replace_all=true' );
			}
			$limit   = $replace_all ? -1 : 1;
			$updated = preg_replace( $pattern, $new, $value, $limit, $replaced );
		} else {
			$count = substr_count( $value, $needle );
			if ( 0 === $count ) {
				return array( 'status' => 'no_match', 'replaced' => 0 );
			}
			if ( ! $replace_all && $count > 1 ) {
				return array( 'status' => 'multiple_matches', 'count' => $count, 'hint' => 'Add surrounding context or set replace_all=true' );
			}
			if ( $replace_all ) {
				$updated  = str_replace( $needle, $new, $value );
				$replaced = $count;
			} else {
				$pos = strpos( $value, $needle );
				$updated  = substr_replace( $value, $new, $pos, strlen( $needle ) );
				$replaced = 1;
			}
		}

		$save = $resolved['saver']( $updated );
		if ( is_wp_error( $save ) ) {
			return $save;
		}

		return array(
			'status'   => 'ok',
			'replaced' => $replaced,
		);
	}

	public static function search( WP_REST_Request $request ) {
		$params   = $request->get_json_params();
		$resolved = self::resolve_value( $params );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$pattern = (string) ( $params['pattern'] ?? '' );
		$max     = min( 50, max( 1, (int) ( $params['max_results'] ?? 10 ) ) );
		$value   = (string) $resolved['value'];
		if ( '' === $pattern ) {
			return new WP_Error( 'velnex_bad_request', 'pattern required', array( 'status' => 400 ) );
		}

		$snippets = array();
		$offset   = 0;
		while ( count( $snippets ) < $max ) {
			$pos = stripos( $value, $pattern, $offset );
			if ( false === $pos ) {
				break;
			}
			$start = max( 0, $pos - 80 );
			$len   = min( 400, strlen( $value ) - $start );
			$snippets[] = array(
				'offset'  => $pos,
				'snippet' => substr( $value, $start, $len ),
			);
			$offset = $pos + strlen( $pattern );
		}

		return array(
			'count'    => count( $snippets ),
			'snippets' => $snippets,
			'note'     => 'Paste snippet verbatim as old_content for content_edit (trim to the exact match you want).',
		);
	}
}
