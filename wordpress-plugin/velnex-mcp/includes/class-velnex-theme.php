<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_Theme {
	const OPTION = 'velnex_mcp_draft_theme';

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_preview' ), 0 );
	}

	public static function draft_root(): string {
		$upload = wp_upload_dir();
		return trailingslashit( $upload['basedir'] ) . 'velnex-drafts';
	}

	public static function get_draft(): ?array {
		$d = get_option( self::OPTION, null );
		return is_array( $d ) ? $d : null;
	}

	public static function draft_path(): ?string {
		$d = self::get_draft();
		if ( ! $d || empty( $d['path'] ) ) {
			return null;
		}
		$path = $d['path'];
		return is_dir( $path ) ? $path : null;
	}

	public static function handle( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$action = $params['action'] ?? '';

		switch ( $action ) {
			case 'create':
				return self::create_from_active();
			case 'create_classic':
				return self::create_classic( $params );
			case 'delete':
				return self::delete_draft();
			case 'publish':
				if ( empty( $params['confirm'] ) ) {
					return new WP_Error( 'velnex_confirm', 'confirm=true required', array( 'status' => 400 ) );
				}
				return Velnex_Approvals::create(
					'theme_publish',
					array(),
					'Publish draft theme to live site'
				);
			default:
				return new WP_Error( 'velnex_bad_action', 'action must be create|create_classic|delete|publish', array( 'status' => 400 ) );
		}
	}

	public static function publish_now() {
		$draft = self::get_draft();
		if ( ! $draft || empty( $draft['path'] ) || ! is_dir( $draft['path'] ) ) {
			return new WP_Error( 'velnex_no_draft', 'No draft theme', array( 'status' => 400 ) );
		}

		$type = $draft['type'] ?? 'clone';
		if ( 'classic' === $type ) {
			return self::publish_classic( $draft );
		}
		return self::publish_clone( $draft );
	}

	private static function create_from_active() {
		$existing = self::get_draft();
		if ( $existing && ! empty( $existing['path'] ) && is_dir( $existing['path'] ) ) {
			return new WP_Error(
				'velnex_draft_exists',
				'Draft already exists. Continue editing it, or delete_draft_theme first.',
				array(
					'status' => 409,
					'draft'  => $existing,
				)
			);
		}

		$slug   = get_stylesheet();
		$source = get_stylesheet_directory();
		$dest   = trailingslashit( self::draft_root() ) . $slug . '-' . wp_generate_password( 6, false, false );

		if ( ! wp_mkdir_p( $dest ) ) {
			return new WP_Error( 'velnex_mkdir', 'Could not create draft directory', array( 'status' => 500 ) );
		}

		$copied = self::copy_dir( $source, $dest );
		if ( is_wp_error( $copied ) ) {
			return $copied;
		}

		$meta = array(
			'type'         => 'clone',
			'source_slug'  => $slug,
			'path'         => $dest,
			'created_at'   => gmdate( 'c' ),
			'preview_token'=> wp_generate_password( 32, false, false ),
		);
		update_option( self::OPTION, $meta, false );

		return array(
			'status' => 'created',
			'draft'  => array(
				'type'        => 'clone',
				'source_slug' => $slug,
				'files'       => $copied,
			),
		);
	}

	private static function create_classic( array $params ) {
		$existing = self::get_draft();
		if ( $existing && ! empty( $existing['path'] ) && is_dir( $existing['path'] ) ) {
			return new WP_Error( 'velnex_draft_exists', 'Draft already exists. Delete it first or keep editing.', array( 'status' => 409 ) );
		}

		$name = sanitize_text_field( $params['theme_name'] ?? 'Velnex Theme' );
		$slug = sanitize_title( $params['theme_slug'] ?? $name );
		if ( '' === $slug ) {
			$slug = 'velnex-theme';
		}
		$dest = trailingslashit( self::draft_root() ) . $slug;

		if ( ! wp_mkdir_p( $dest ) ) {
			return new WP_Error( 'velnex_mkdir', 'Could not create draft directory', array( 'status' => 500 ) );
		}

		$files = self::scaffold_classic( $dest, $name, $slug );
		$meta  = array(
			'type'          => 'classic',
			'theme_name'    => $name,
			'theme_slug'    => $slug,
			'path'          => $dest,
			'created_at'    => gmdate( 'c' ),
			'preview_token' => wp_generate_password( 32, false, false ),
		);
		update_option( self::OPTION, $meta, false );

		return array(
			'status' => 'created',
			'draft'  => array(
				'type'       => 'classic',
				'theme_slug' => $slug,
				'files'      => $files,
			),
		);
	}

	private static function scaffold_classic( string $dir, string $name, string $slug ): array {
		$style = "/*\nTheme Name: {$name}\nTheme URI: https://example.com/{$slug}\nAuthor: Velnex\nDescription: Draft classic theme created by Velnex MCP\nVersion: 0.1.0\nText Domain: {$slug}\n*/\n\nbody { font-family: system-ui, sans-serif; margin: 0; }\n.site { max-width: 960px; margin: 0 auto; padding: 1.5rem; }\n";
		$index = "<?php\nget_header();\n?>\n<main class=\"site\">\n<?php if ( have_posts() ) : while ( have_posts() ) : the_post(); ?>\n  <article <?php post_class(); ?>>\n    <h1><?php the_title(); ?></h1>\n    <?php the_content(); ?>\n  </article>\n<?php endwhile; else : ?>\n  <p><?php esc_html_e( 'No content found.', '{$slug}' ); ?></p>\n<?php endif; ?>\n</main>\n<?php\nget_footer();\n";
		$header = "<!DOCTYPE html>\n<html <?php language_attributes(); ?>>\n<head>\n<meta charset=\"<?php bloginfo( 'charset' ); ?>\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<?php wp_head(); ?>\n</head>\n<body <?php body_class(); ?>>\n<?php wp_body_open(); ?>\n<header class=\"site-header\">\n  <div class=\"site\">\n    <a href=\"<?php echo esc_url( home_url( '/' ) ); ?>\"><?php bloginfo( 'name' ); ?></a>\n  </div>\n</header>\n";
		$footer = "<footer class=\"site-footer\"><div class=\"site\">&copy; <?php echo esc_html( date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></div></footer>\n<?php wp_footer(); ?>\n</body>\n</html>\n";
		$functions = "<?php\nadd_action( 'after_setup_theme', function () {\n\tadd_theme_support( 'title-tag' );\n\tadd_theme_support( 'post-thumbnails' );\n} );\nadd_action( 'wp_enqueue_scripts', function () {\n\twp_enqueue_style( '{$slug}-style', get_stylesheet_uri(), array(), '0.1.0' );\n} );\n";

		$map = array(
			'style.css'     => $style,
			'index.php'     => $index,
			'header.php'    => $header,
			'footer.php'    => $footer,
			'functions.php' => $functions,
		);
		$written = array();
		foreach ( $map as $file => $content ) {
			$path = trailingslashit( $dir ) . $file;
			if ( false === file_put_contents( $path, $content ) ) {
				continue;
			}
			$written[] = $file;
		}
		return $written;
	}

	private static function delete_draft() {
		$draft = self::get_draft();
		if ( ! $draft ) {
			return array( 'status' => 'none', 'message' => 'No draft to delete' );
		}
		if ( ! empty( $draft['path'] ) && is_dir( $draft['path'] ) ) {
			self::rm_dir( $draft['path'] );
		}
		delete_option( self::OPTION );
		return array( 'status' => 'deleted' );
	}

	private static function publish_clone( array $draft ) {
		$slug   = $draft['source_slug'] ?? get_stylesheet();
		$live   = get_theme_root() . '/' . $slug;
		$backup = self::backup_theme( $slug );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		// Replace live theme files with draft.
		self::rm_dir_contents( $live );
		$copied = self::copy_dir( $draft['path'], $live );
		if ( is_wp_error( $copied ) ) {
			return $copied;
		}
		self::rm_dir( $draft['path'] );
		delete_option( self::OPTION );

		return array(
			'status'        => 'published',
			'type'          => 'clone',
			'slug'          => $slug,
			'backup'        => $backup,
			'files_copied'  => $copied,
			'rollback_hint' => 'Restore from backup zip under uploads, or re-copy the backup folder.',
		);
	}

	private static function publish_classic( array $draft ) {
		$slug = $draft['theme_slug'] ?? 'velnex-theme';
		$dest = get_theme_root() . '/' . $slug;
		if ( is_dir( $dest ) ) {
			return new WP_Error( 'velnex_theme_exists', "Theme slug already installed: {$slug}", array( 'status' => 409 ) );
		}
		if ( ! wp_mkdir_p( $dest ) ) {
			return new WP_Error( 'velnex_mkdir', 'Could not install theme', array( 'status' => 500 ) );
		}
		$copied = self::copy_dir( $draft['path'], $dest );
		if ( is_wp_error( $copied ) ) {
			return $copied;
		}
		$previous = get_stylesheet();
		switch_theme( $slug );
		self::rm_dir( $draft['path'] );
		delete_option( self::OPTION );

		return array(
			'status'          => 'published',
			'type'            => 'classic',
			'slug'            => $slug,
			'previous_theme'  => $previous,
			'rollback_hint'   => "run_wp_cli: theme activate {$previous}",
			'files_copied'    => $copied,
		);
	}

	private static function backup_theme( string $slug ) {
		$live   = get_theme_root() . '/' . $slug;
		$upload = wp_upload_dir();
		$zip    = trailingslashit( $upload['basedir'] ) . 'velnex-backups/' . $slug . '-' . gmdate( 'Ymd-His' ) . '.zip';
		wp_mkdir_p( dirname( $zip ) );

		if ( class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true === $z->open( $zip, ZipArchive::CREATE ) ) {
				$files = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator( $live, FilesystemIterator::SKIP_DOTS ),
					RecursiveIteratorIterator::SELF_FIRST
				);
				foreach ( $files as $file ) {
					$local = substr( $file->getPathname(), strlen( $live ) + 1 );
					if ( $file->isDir() ) {
						$z->addEmptyDir( $local );
					} else {
						$z->addFile( $file->getPathname(), $local );
					}
				}
				$z->close();
				return array( 'zip' => $zip, 'url' => str_replace( $upload['basedir'], $upload['baseurl'], $zip ) );
			}
		}

		$folder = trailingslashit( $upload['basedir'] ) . 'velnex-backups/' . $slug . '-velnex-backup';
		if ( is_dir( $folder ) ) {
			self::rm_dir( $folder );
		}
		wp_mkdir_p( $folder );
		self::copy_dir( $live, $folder );
		return array( 'folder' => $folder );
	}

	public static function preview( WP_REST_Request $request ) {
		$draft = self::get_draft();
		if ( ! $draft || empty( $draft['preview_token'] ) ) {
			return new WP_Error( 'velnex_no_draft', 'No draft theme', array( 'status' => 400 ) );
		}
		$url = add_query_arg(
			array(
				'velnex_preview' => '1',
				'token'          => $draft['preview_token'],
			),
			home_url( '/' )
		);
		return array(
			'preview_url' => $url,
			'expires'     => 'until draft is deleted or published',
			'note'        => 'Only requests with this token see the draft; live visitors see the original theme.',
		);
	}

	public static function maybe_serve_preview(): void {
		if ( empty( $_GET['velnex_preview'] ) || empty( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$draft = self::get_draft();
		if ( ! $draft || empty( $draft['preview_token'] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! hash_equals( $draft['preview_token'], $token ) ) {
			return;
		}
		if ( empty( $draft['path'] ) || ! is_dir( $draft['path'] ) ) {
			return;
		}

		add_filter(
			'stylesheet_directory',
			static function () use ( $draft ) {
				return $draft['path'];
			}
		);
		add_filter(
			'template_directory',
			static function () use ( $draft ) {
				return $draft['path'];
			}
		);
		add_filter(
			'stylesheet_directory_uri',
			static function () use ( $draft ) {
				$upload = wp_upload_dir();
				$rel    = ltrim( str_replace( $upload['basedir'], '', $draft['path'] ), '/\\' );
				return trailingslashit( $upload['baseurl'] ) . str_replace( '\\', '/', $rel );
			}
		);
		add_filter(
			'template_directory_uri',
			static function () use ( $draft ) {
				$upload = wp_upload_dir();
				$rel    = ltrim( str_replace( $upload['basedir'], '', $draft['path'] ), '/\\' );
				return trailingslashit( $upload['baseurl'] ) . str_replace( '\\', '/', $rel );
			}
		);
	}

	public static function copy_dir( string $src, string $dst ) {
		if ( ! is_dir( $src ) ) {
			return new WP_Error( 'velnex_copy', 'Source missing', array( 'status' => 500 ) );
		}
		wp_mkdir_p( $dst );
		$count = 0;
		$iter  = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ( $iter as $item ) {
			$target = $dst . DIRECTORY_SEPARATOR . $iter->getSubPathName();
			if ( $item->isDir() ) {
				wp_mkdir_p( $target );
			} else {
				if ( ! @copy( $item->getPathname(), $target ) ) {
					return new WP_Error( 'velnex_copy', 'Failed copying ' . $iter->getSubPathName(), array( 'status' => 500 ) );
				}
				++$count;
			}
		}
		return $count;
	}

	public static function rm_dir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iter as $item ) {
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() );
			} else {
				@unlink( $item->getPathname() );
			}
		}
		@rmdir( $dir );
	}

	private static function rm_dir_contents( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iter as $item ) {
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() );
			} else {
				@unlink( $item->getPathname() );
			}
		}
	}
}
