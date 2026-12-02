<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Files {
	private static $allowed_ext = array( 'php', 'css', 'js', 'json', 'html', 'txt', 'svg', 'log' );

	private static function theme_root_for_ops(): array {
		$draft = Velnex_Theme::draft_path();
		if ( $draft ) {
			return array( 'root' => $draft, 'mode' => 'draft' );
		}
		return array( 'root' => get_stylesheet_directory(), 'mode' => 'live_readonly' );
	}

	private static function resolve_path( string $rel, string $scope = 'theme' ) {
		$rel = str_replace( '\\', '/', $rel );
		$rel = ltrim( $rel, '/' );
		if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
			return new WP_Error( 'velnex_bad_path', 'Invalid path', array( 'status' => 400 ) );
		}

		if ( 'wp-content' === $scope ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'velnex_forbidden', 'Admin required for wp-content scope', array( 'status' => 403 ) );
			}
			$root = WP_CONTENT_DIR;
			// Block sensitive paths.
			$blocked = array( 'uploads/', 'upgrade/', 'wp-config.php' );
			$lower   = strtolower( $rel );
			foreach ( $blocked as $b ) {
				if ( 0 === strpos( $lower, $b ) || $lower === rtrim( $b, '/' ) ) {
					return new WP_Error( 'velnex_blocked', 'Path not allowed', array( 'status' => 403 ) );
				}
			}
			if ( false !== strpos( $lower, 'wp-config.php' ) ) {
				return new WP_Error( 'velnex_blocked', 'wp-config.php is not readable via Velnex', array( 'status' => 403 ) );
			}
		} else {
			$ctx  = self::theme_root_for_ops();
			$root = $ctx['root'];
		}

		$full = wp_normalize_path( trailingslashit( $root ) . $rel );
		$root_n = wp_normalize_path( trailingslashit( $root ) );
		if ( 0 !== strpos( $full, $root_n ) ) {
			return new WP_Error( 'velnex_bad_path', 'Path escapes root', array( 'status' => 400 ) );
		}
		if ( is_link( $full ) ) {
			return new WP_Error( 'velnex_symlink', 'Symbolic links are not allowed', array( 'status' => 403 ) );
		}
		return array(
			'full' => $full,
			'rel'  => $rel,
			'root' => $root,
			'mode' => 'wp-content' === $scope ? 'wp-content' : self::theme_root_for_ops()['mode'],
		);
	}

	private static function assert_writable_draft( array $resolved ) {
		if ( 'draft' !== ( $resolved['mode'] ?? '' ) ) {
			return new WP_Error(
				'velnex_need_draft',
				'Writes require create_draft_theme first. Live theme is read-only.',
				array( 'status' => 400 )
			);
		}
		return true;
	}

	private static function ext_ok( string $path ): bool {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return in_array( $ext, self::$allowed_ext, true );
	}

	public static function list_files( WP_REST_Request $request ) {
		$scope     = $request->get_param( 'scope' ) ?: 'theme';
		$directory = (string) ( $request->get_param( 'directory' ) ?: '' );
		$glob      = (string) ( $request->get_param( 'glob' ) ?: '' );
		$offset    = max( 0, (int) $request->get_param( 'offset' ) );

		if ( 'wp-content' === $scope ) {
			$base = WP_CONTENT_DIR;
			if ( $directory ) {
				$resolved = self::resolve_path( $directory, 'wp-content' );
				if ( is_wp_error( $resolved ) ) {
					return $resolved;
				}
				$base = $resolved['full'];
			}
		} else {
			$ctx  = self::theme_root_for_ops();
			$base = $ctx['root'];
			if ( $directory ) {
				$resolved = self::resolve_path( $directory, 'theme' );
				if ( is_wp_error( $resolved ) ) {
					return $resolved;
				}
				$base = $resolved['full'];
			}
		}

		if ( ! is_dir( $base ) ) {
			return new WP_Error( 'velnex_not_found', 'Directory not found', array( 'status' => 404 ) );
		}

		$files = array();
		$iter  = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iter as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$rel = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $base ) ) ), '/' );
			if ( $glob && ! self::glob_match( $glob, $rel ) ) {
				continue;
			}
			$files[] = array(
				'path' => ( $directory ? trailingslashit( $directory ) : '' ) . $rel,
				'size' => $file->getSize(),
			);
			if ( count( $files ) >= $offset + 200 ) {
				break;
			}
		}

		$page = array_slice( $files, $offset, 200 );
		return array(
			'scope'       => $scope,
			'mode'        => 'wp-content' === $scope ? 'wp-content' : self::theme_root_for_ops()['mode'],
			'offset'      => $offset,
			'count'       => count( $page ),
			'next_offset' => ( count( $files ) > $offset + 200 ) ? $offset + 200 : null,
			'files'       => $page,
		);
	}

	private static function glob_match( string $pattern, string $path ): bool {
		// Simple glob: *.php matches any depth by basename; path patterns use fnmatch.
		if ( false === strpos( $pattern, '/' ) ) {
			return fnmatch( $pattern, basename( $path ) );
		}
		return fnmatch( $pattern, $path );
	}

	public static function read_file( WP_REST_Request $request ) {
		$path  = (string) $request->get_param( 'path' );
		$scope = $request->get_param( 'scope' ) ?: 'theme';
		$start = $request->get_param( 'start_line' ) ? (int) $request->get_param( 'start_line' ) : 1;
		$end   = $request->get_param( 'end_line' ) ? (int) $request->get_param( 'end_line' ) : null;

		$resolved = self::resolve_path( $path, $scope );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( ! is_file( $resolved['full'] ) ) {
			return new WP_Error( 'velnex_not_found', 'File not found', array( 'status' => 404 ) );
		}
		if ( ! self::ext_ok( $resolved['full'] ) ) {
			return new WP_Error( 'velnex_ext', 'Extension not allowed', array( 'status' => 400 ) );
		}

		$size = filesize( $resolved['full'] );
		$is_log = 'log' === strtolower( pathinfo( $resolved['full'], PATHINFO_EXTENSION ) );
		if ( $is_log ) {
			$content = self::tail_file( $resolved['full'], 65536 );
			$lines   = explode( "\n", $content );
			$out     = array();
			$n       = 1;
			foreach ( $lines as $line ) {
				$out[] = $n . "\t" . self::redact( $line );
				++$n;
			}
			return array(
				'path'    => $path,
				'scope'   => $scope,
				'content' => implode( "\n", $out ),
				'note'    => 'Log tail (up to 64 KiB), line numbers relative to returned tail.',
			);
		}

		if ( $size > 1024 * 1024 ) {
			return new WP_Error( 'velnex_too_large', 'File larger than 1 MiB', array( 'status' => 400 ) );
		}

		$raw   = file_get_contents( $resolved['full'] );
		$raw   = self::redact( $raw );
		$lines = preg_split( "/\r\n|\n|\r/", $raw );
		$total = count( $lines );
		if ( $start < 1 ) {
			$start = 1;
		}
		if ( null === $end ) {
			$end = $total;
		}
		$end = min( $end, $total );

		// Cap ~48 KiB per response.
		$out      = array();
		$bytes    = 0;
		$last     = $start - 1;
		for ( $i = $start; $i <= $end; $i++ ) {
			$line = $i . "\t" . ( $lines[ $i - 1 ] ?? '' );
			$bytes += strlen( $line ) + 1;
			if ( $bytes > 48 * 1024 && ! empty( $out ) ) {
				break;
			}
			$out[] = $line;
			$last  = $i;
		}

		return array(
			'path'           => $path,
			'scope'          => $scope,
			'mode'           => $resolved['mode'],
			'start_line'     => $start,
			'end_line'       => $last,
			'total_lines'    => $total,
			'next_start_line'=> ( $last < $end ) ? $last + 1 : null,
			'content'        => implode( "\n", $out ),
		);
	}

	public static function write_file( WP_REST_Request $request ) {
		$params   = $request->get_json_params();
		$path     = (string) ( $params['path'] ?? '' );
		$content  = (string) ( $params['content'] ?? '' );
		$resolved = self::resolve_path( $path, 'theme' );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$ok = self::assert_writable_draft( $resolved );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! self::ext_ok( $resolved['full'] ) ) {
			return new WP_Error( 'velnex_ext', 'Extension not allowed', array( 'status' => 400 ) );
		}

		$ext = strtolower( pathinfo( $resolved['full'], PATHINFO_EXTENSION ) );
		if ( 'svg' === $ext ) {
			$content = self::sanitize_svg( $content );
			if ( null === $content ) {
				return new WP_Error( 'velnex_svg', 'SVG could not be sanitized', array( 'status' => 400 ) );
			}
		}
		if ( 'php' === $ext ) {
			$check = self::php_syntax_ok( $content );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}

		$dir = dirname( $resolved['full'] );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$bytes = file_put_contents( $resolved['full'], $content );
		if ( false === $bytes ) {
			return new WP_Error( 'velnex_write', 'Write failed', array( 'status' => 500 ) );
		}
		return array( 'status' => 'written', 'path' => $path, 'bytes' => $bytes );
	}

	public static function edit_file( WP_REST_Request $request ) {
		$params      = $request->get_json_params();
		$path        = (string) ( $params['path'] ?? '' );
		$old_content = (string) ( $params['old_content'] ?? '' );
		$new_content = (string) ( $params['new_content'] ?? '' );
		$resolved    = self::resolve_path( $path, 'theme' );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$ok = self::assert_writable_draft( $resolved );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! is_file( $resolved['full'] ) ) {
			return new WP_Error( 'velnex_not_found', 'File not found', array( 'status' => 404 ) );
		}
		$raw = file_get_contents( $resolved['full'] );
		if ( '' === $old_content ) {
			return new WP_Error( 'velnex_bad_request', 'old_content required', array( 'status' => 400 ) );
		}
		$count = substr_count( $raw, $old_content );
		if ( 0 === $count ) {
			return array( 'status' => 'no_match' );
		}
		if ( $count > 1 ) {
			return array( 'status' => 'multiple_matches', 'count' => $count );
		}
		$updated = str_replace( $old_content, $new_content, $raw );
		$ext     = strtolower( pathinfo( $resolved['full'], PATHINFO_EXTENSION ) );
		if ( 'php' === $ext ) {
			$check = self::php_syntax_ok( $updated );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}
		file_put_contents( $resolved['full'], $updated );
		return array( 'status' => 'ok', 'path' => $path, 'replaced' => 1 );
	}

	public static function delete_file( WP_REST_Request $request ) {
		$params   = $request->get_json_params();
		$path     = (string) ( $params['path'] ?? '' );
		$resolved = self::resolve_path( $path, 'theme' );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$ok = self::assert_writable_draft( $resolved );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! is_file( $resolved['full'] ) ) {
			return new WP_Error( 'velnex_not_found', 'File not found', array( 'status' => 404 ) );
		}
		if ( ! @unlink( $resolved['full'] ) ) {
			return new WP_Error( 'velnex_delete', 'Delete failed', array( 'status' => 500 ) );
		}
		return array( 'status' => 'deleted', 'path' => $path );
	}

	public static function search_files( WP_REST_Request $request ) {
		$params         = $request->get_json_params();
		$pattern        = (string) ( $params['pattern'] ?? '' );
		$case_sensitive = ! empty( $params['case_sensitive'] );
		$max            = min( 200, max( 1, (int) ( $params['max_results'] ?? 50 ) ) );
		if ( '' === $pattern ) {
			return new WP_Error( 'velnex_bad_request', 'pattern required', array( 'status' => 400 ) );
		}

		$ctx  = self::theme_root_for_ops();
		$root = $ctx['root'];
		$hits = array();
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iter as $file ) {
			if ( ! $file->isFile() || ! self::ext_ok( $file->getPathname() ) ) {
				continue;
			}
			if ( $file->getSize() > 512 * 1024 ) {
				continue;
			}
			$rel  = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) ) ), '/' );
			$raw  = file_get_contents( $file->getPathname() );
			$lines = preg_split( "/\r\n|\n|\r/", $raw );
			foreach ( $lines as $i => $line ) {
				$hay = $case_sensitive ? $line : strtolower( $line );
				$nee = $case_sensitive ? $pattern : strtolower( $pattern );
				if ( false === strpos( $hay, $nee ) ) {
					continue;
				}
				$prev = $lines[ $i - 1 ] ?? '';
				$next = $lines[ $i + 1 ] ?? '';
				$hits[] = array(
					'path'        => $rel,
					'line'        => $i + 1,
					'content'     => $line,
					'context_before' => $prev,
					'context_after'  => $next,
				);
				if ( count( $hits ) >= $max ) {
					break 2;
				}
			}
		}
		return array(
			'mode'    => $ctx['mode'],
			'count'   => count( $hits ),
			'matches' => $hits,
		);
	}

	public static function outline( WP_REST_Request $request ) {
		$path     = (string) $request->get_param( 'path' );
		$resolved = self::resolve_path( $path, 'theme' );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( ! is_file( $resolved['full'] ) ) {
			return new WP_Error( 'velnex_not_found', 'File not found', array( 'status' => 404 ) );
		}
		$raw   = file_get_contents( $resolved['full'] );
		$lines = preg_split( "/\r\n|\n|\r/", $raw );
		$items = array();
		foreach ( $lines as $i => $line ) {
			$n = $i + 1;
			if ( preg_match( '/^\s*(?:abstract\s+|final\s+)?class\s+(\w+)/', $line, $m ) ) {
				$items[] = array( 'type' => 'class', 'name' => $m[1], 'line' => $n );
			} elseif ( preg_match( '/^\s*(?:public|private|protected|static|\s)*function\s+(\w+)/', $line, $m ) ) {
				$items[] = array( 'type' => 'function', 'name' => $m[1], 'line' => $n );
			} elseif ( preg_match( '/add_action\s*\(\s*[\'"]([^\'"]+)/', $line, $m ) ) {
				$items[] = array( 'type' => 'hook_action', 'name' => $m[1], 'line' => $n );
			} elseif ( preg_match( '/add_filter\s*\(\s*[\'"]([^\'"]+)/', $line, $m ) ) {
				$items[] = array( 'type' => 'hook_filter', 'name' => $m[1], 'line' => $n );
			} elseif ( preg_match( '/<(header|footer|main|nav|aside|section)\b/i', $line, $m ) ) {
				$items[] = array( 'type' => 'landmark', 'name' => strtolower( $m[1] ), 'line' => $n );
			}
		}
		return array(
			'path'    => $path,
			'mode'    => $resolved['mode'],
			'outline' => $items,
		);
	}

	private static function php_syntax_ok( string $code ) {
		// Strip opening tag for lint if present; wrap otherwise.
		$tmp = wp_tempnam( 'velnex-php' );
		if ( ! $tmp ) {
			return true; // skip if cannot temp.
		}
		$wrapped = $code;
		if ( ! preg_match( '/^\s*<\?php/', $code ) ) {
			$wrapped = "<?php\n" . $code;
		}
		file_put_contents( $tmp, $wrapped );
		$output = array();
		$code_r = 0;
		if ( function_exists( 'exec' ) ) {
			@exec( 'php -l ' . escapeshellarg( $tmp ) . ' 2>&1', $output, $code_r );
		}
		@unlink( $tmp );
		if ( function_exists( 'exec' ) && 0 !== $code_r ) {
			return new WP_Error( 'velnex_php_syntax', implode( "\n", $output ), array( 'status' => 400 ) );
		}
		return true;
	}

	private static function sanitize_svg( string $svg ): ?string {
		$svg = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $svg );
		$svg = preg_replace( '/\son\w+\s*=\s*("|\').*?\1/i', '', $svg );
		$svg = preg_replace( '#<foreignObject\b[^>]*>.*?</foreignObject>#is', '', $svg );
		if ( preg_match( '/javascript:/i', $svg ) ) {
			return null;
		}
		return $svg;
	}

	private static function redact( string $text ): string {
		$patterns = array(
			'/(\b(?:api[_-]?key|secret|password|token|auth)\b\s*[:=]\s*)([^\s\'"]+)/i',
			'/(Authorization:\s*Basic\s+)([A-Za-z0-9+\/=]+)/i',
			'/(sk-[A-Za-z0-9]{10,})/',
		);
		foreach ( $patterns as $re ) {
			$text = preg_replace( $re, '$1[REDACTED]', $text );
		}
		return $text;
	}

	private static function tail_file( string $path, int $max ): string {
		$size = filesize( $path );
		if ( $size <= $max ) {
			return (string) file_get_contents( $path );
		}
		$fp = fopen( $path, 'rb' );
		fseek( $fp, -$max, SEEK_END );
		$data = fread( $fp, $max );
		fclose( $fp );
		return (string) $data;
	}
}
