<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-CLI-style command emulator via WordPress PHP APIs (no shell).
 */
class Velnex_CLI {
	/** Commands that need browser approval before running. */
	private static $gated_patterns = array(
		'/^user\s+delete\b/i',
		'/^post\s+delete\b.*--force\b/i',
		'/^term\s+delete\b/i',
		'/^plugin\s+uninstall\b/i',
		'/^plugin\s+delete\b/i',
		'/^theme\s+delete\b/i',
		'/^option\s+delete\b/i',
		'/^db\s+query\b/i',
		'/^search-replace\b(?!.*--dry-run)/i',
		'/^cap\s+(add|remove)\b/i',
		'/^role\s+(create|delete|reset)\b/i',
		'/^user\s+(set-role|add-role|remove-role|add-cap|remove-cap)\b/i',
		'/^cron\s+event\s+(run|delete)\b/i',
	);

	/** Install/update need confirm_write=true after user agrees (not browser panel). */
	private static $confirm_write_patterns = array(
		'/^plugin\s+(install|update)\b/i',
		'/^theme\s+(install|update)\b/i',
		'/^core\s+update\b/i',
	);

	public static function handle( WP_REST_Request $request ) {
		$params  = $request->get_json_params();
		$command = trim( (string) ( $params['command'] ?? '' ) );
		$confirm = ! empty( $params['confirm_write'] );

		if ( '' === $command ) {
			return new WP_Error( 'velnex_bad_request', 'command required', array( 'status' => 400 ) );
		}

		if ( self::looks_like_shell( $command ) ) {
			return new WP_Error(
				'velnex_no_shell',
				'Not a shell: pipes, redirects, &&, ;, backticks, and eval are not allowed.',
				array( 'status' => 400 )
			);
		}

		if ( preg_match( '/^eval(-file)?\b/i', $command ) ) {
			return new WP_Error( 'velnex_no_eval', 'eval / eval-file are not available. Use code_snippet for PHP.', array( 'status' => 400 ) );
		}

		foreach ( self::$gated_patterns as $re ) {
			if ( preg_match( $re, $command ) ) {
				// Allow SELECT-only db query without approval.
				if ( preg_match( '/^db\s+query\b/i', $command ) ) {
					$sql = self::extract_sql( $command );
					if ( $sql && preg_match( '/^\s*SELECT\b/i', $sql ) ) {
						break;
					}
				}
				if ( get_option( 'velnex_mcp_bypass_approvals', false ) ) {
					break;
				}
				return Velnex_Approvals::create(
					'cli',
					array( 'command' => $command ),
					'WP-CLI: ' . $command
				);
			}
		}

		foreach ( self::$confirm_write_patterns as $re ) {
			if ( preg_match( $re, $command ) && ! $confirm ) {
				return array(
					'requires_confirmation' => true,
					'command'               => $command,
					'message'               => 'Retry the same command with confirm_write=true after the user agrees.',
				);
			}
		}

		return self::dispatch( $command );
	}

	public static function run_confirmed( string $command ) {
		return self::dispatch( $command );
	}

	private static function looks_like_shell( string $command ): bool {
		return (bool) preg_match( '/[|;&`$]|&&|\|\||>|<|\n/', $command );
	}

	private static function tokenize( string $command ): array {
		$tokens = array();
		$len    = strlen( $command );
		$i      = 0;
		while ( $i < $len ) {
			while ( $i < $len && ctype_space( $command[ $i ] ) ) {
				++$i;
			}
			if ( $i >= $len ) {
				break;
			}
			$ch = $command[ $i ];
			if ( "'" === $ch ) {
				++$i;
				$buf = '';
				while ( $i < $len ) {
					if ( "'" === $command[ $i ] ) {
						if ( $i + 1 < $len && "'" === $command[ $i + 1 ] ) {
							$buf .= "'";
							$i   += 2;
							continue;
						}
						++$i;
						break;
					}
					$buf .= $command[ $i ];
					++$i;
				}
				$tokens[] = $buf;
				continue;
			}
			if ( '"' === $ch ) {
				++$i;
				$buf = '';
				while ( $i < $len && '"' !== $command[ $i ] ) {
					if ( '\\' === $command[ $i ] && $i + 1 < $len ) {
						$buf .= $command[ $i + 1 ];
						$i   += 2;
						continue;
					}
					$buf .= $command[ $i ];
					++$i;
				}
				if ( $i < $len ) {
					++$i;
				}
				$tokens[] = $buf;
				continue;
			}
			$buf = '';
			while ( $i < $len && ! ctype_space( $command[ $i ] ) ) {
				$buf .= $command[ $i ];
				++$i;
			}
			$tokens[] = $buf;
		}
		return $tokens;
	}

	private static function parse_flags( array $tokens ): array {
		$positional = array();
		$flags      = array();
		foreach ( $tokens as $t ) {
			if ( 0 === strpos( $t, '--' ) ) {
				$body = substr( $t, 2 );
				if ( false !== strpos( $body, '=' ) ) {
					list( $k, $v ) = explode( '=', $body, 2 );
					$flags[ $k ]   = $v;
				} else {
					$flags[ $body ] = true;
				}
			} else {
				$positional[] = $t;
			}
		}
		return array( $positional, $flags );
	}

	private static function extract_sql( string $command ): string {
		if ( preg_match( '/^db\s+query\s+(.+)$/is', $command, $m ) ) {
			$sql = trim( $m[1] );
			$sql = preg_replace( '/\s+--limit=\d+\s*$/i', '', $sql );
			$sql = trim( $sql, " \t\"'" );
			return $sql;
		}
		return '';
	}

	private static function dispatch( string $command ) {
		$tokens = self::tokenize( $command );
		if ( ! $tokens ) {
			return new WP_Error( 'velnex_bad_command', 'Empty command', array( 'status' => 400 ) );
		}

		$family = strtolower( $tokens[0] );
		if ( 'help' === $family ) {
			return self::cmd_help( array_slice( $tokens, 1 ) );
		}
		if ( 'cli' === $family && isset( $tokens[1] ) && 'info' === strtolower( $tokens[1] ) ) {
			return array(
				'emulator' => 'Velnex MCP CLI',
				'version'  => VELNEX_MCP_VERSION,
				'note'     => 'Native PHP APIs; not the wp-cli binary.',
			);
		}

		list( $args, $flags ) = self::parse_flags( $tokens );
		$sub = isset( $args[1] ) ? strtolower( $args[1] ) : '';

		switch ( $family ) {
			case 'plugin':
				return self::cmd_plugin( $sub, array_slice( $args, 2 ), $flags );
			case 'theme':
				return self::cmd_theme( $sub, array_slice( $args, 2 ), $flags );
			case 'post':
				return self::cmd_post( $sub, array_slice( $args, 2 ), $flags );
			case 'option':
				return self::cmd_option( $sub, array_slice( $args, 2 ), $flags );
			case 'user':
				return self::cmd_user( $sub, array_slice( $args, 2 ), $flags );
			case 'term':
				return self::cmd_term( $sub, array_slice( $args, 2 ), $flags );
			case 'cache':
				return self::cmd_cache( $sub );
			case 'rewrite':
				return self::cmd_rewrite( $sub, $flags );
			case 'db':
				return self::cmd_db( $sub, $command, $flags );
			case 'cron':
				return self::cmd_cron( $sub, array_slice( $args, 2 ), $flags );
			case 'core':
				if ( 'verify-checksums' === $sub ) {
					return array( 'status' => 'unsupported_here', 'hint' => 'Use host tools or install WP-CLI binary for core verify-checksums.' );
				}
				break;
			case 'search-replace':
				return self::cmd_search_replace( array_slice( $args, 1 ), $flags );
		}

		return new WP_Error(
			'velnex_unknown_command',
			'Unsupported command. Run "help" for the catalog.',
			array( 'status' => 400 )
		);
	}

	private static function cmd_help( array $rest ): array {
		$catalog = array(
			array( 'name' => 'help', 'usage' => 'help [family]' ),
			array( 'name' => 'cli info', 'usage' => 'cli info' ),
			array( 'name' => 'plugin', 'usage' => 'plugin list|activate|deactivate|install|update|uninstall|delete|status <slug>' ),
			array( 'name' => 'theme', 'usage' => 'theme list|activate|install|update|delete|status <slug>' ),
			array( 'name' => 'post', 'usage' => 'post list|get|create|update|delete|meta ...' ),
			array( 'name' => 'option', 'usage' => 'option get|update|delete|pluck <name>' ),
			array( 'name' => 'user', 'usage' => 'user list|get|create|update|delete|meta ...' ),
			array( 'name' => 'term', 'usage' => 'term list|create|update|delete <taxonomy>' ),
			array( 'name' => 'cache', 'usage' => 'cache flush' ),
			array( 'name' => 'rewrite', 'usage' => 'rewrite flush|--hard' ),
			array( 'name' => 'db query', 'usage' => 'db query "SELECT ..." [--limit=N]' ),
			array( 'name' => 'cron', 'usage' => 'cron event list|run|delete' ),
			array( 'name' => 'search-replace', 'usage' => 'search-replace <old> <new> [--dry-run]' ),
		);
		if ( $rest ) {
			$family = strtolower( $rest[0] );
			$catalog = array_values(
				array_filter(
					$catalog,
					static function ( $row ) use ( $family ) {
						return 0 === strpos( $row['name'], $family );
					}
				)
			);
		}
		return array( 'commands' => $catalog );
	}

	private static function cmd_plugin( string $sub, array $args, array $flags ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		switch ( $sub ) {
			case 'list':
				$all    = get_plugins();
				$active = get_option( 'active_plugins', array() );
				$out    = array();
				foreach ( $all as $file => $data ) {
					$out[] = array(
						'file'    => $file,
						'name'    => $data['Name'],
						'version' => $data['Version'],
						'status'  => in_array( $file, $active, true ) ? 'active' : 'inactive',
					);
				}
				return array( 'plugins' => $out );
			case 'status':
				$slug = $args[0] ?? '';
				return self::find_plugin( $slug );
			case 'activate':
			case 'deactivate':
				$file = self::resolve_plugin_file( $args[0] ?? '' );
				if ( is_wp_error( $file ) ) {
					return $file;
				}
				if ( 'activate' === $sub ) {
					$result = activate_plugin( $file );
					return is_wp_error( $result ) ? $result : array( 'status' => 'active', 'file' => $file );
				}
				deactivate_plugins( $file );
				return array( 'status' => 'inactive', 'file' => $file );
			case 'install':
				return self::install_plugin( $args[0] ?? '', $flags );
			case 'update':
				return self::update_plugins( $args, $flags );
			case 'uninstall':
			case 'delete':
				$file = self::resolve_plugin_file( $args[0] ?? '' );
				if ( is_wp_error( $file ) ) {
					return $file;
				}
				deactivate_plugins( $file );
				$ok = delete_plugins( array( $file ) );
				return is_wp_error( $ok ) ? $ok : array( 'status' => 'deleted', 'file' => $file );
			default:
				return new WP_Error( 'velnex_unknown', 'Unknown plugin subcommand', array( 'status' => 400 ) );
		}
	}

	private static function find_plugin( string $slug ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( $file === $slug || dirname( $file ) === $slug || $data['Name'] === $slug ) {
				$active = in_array( $file, (array) get_option( 'active_plugins', array() ), true );
				return array(
					'file'    => $file,
					'name'    => $data['Name'],
					'version' => $data['Version'],
					'status'  => $active ? 'active' : 'inactive',
				);
			}
		}
		return new WP_Error( 'velnex_not_found', 'Plugin not found: ' . $slug, array( 'status' => 404 ) );
	}

	private static function resolve_plugin_file( string $slug ) {
		$found = self::find_plugin( $slug );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		return $found['file'];
	}

	private static function install_plugin( string $slug, array $flags ) {
		if ( '' === $slug ) {
			return new WP_Error( 'velnex_bad_request', 'plugin slug required', array( 'status' => 400 ) );
		}
		include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		include_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		include_once ABSPATH . 'wp-admin/includes/file.php';
		$api = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$result   = $upgrader->install( $api->download_link );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! empty( $flags['activate'] ) ) {
			$plugin_file = $upgrader->plugin_info();
			if ( $plugin_file ) {
				activate_plugin( $plugin_file );
			}
		}
		return array( 'status' => 'installed', 'slug' => $slug );
	}

	private static function update_plugins( array $args, array $flags ) {
		include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		include_once ABSPATH . 'wp-admin/includes/file.php';
		wp_update_plugins();
		$updates = get_site_transient( 'update_plugins' );
		$to_update = array();
		if ( ! empty( $flags['all'] ) ) {
			$exclude = array();
			if ( ! empty( $flags['exclude'] ) ) {
				$exclude = array_map( 'trim', explode( ',', (string) $flags['exclude'] ) );
			}
			foreach ( (array) ( $updates->response ?? array() ) as $file => $info ) {
				$slug = dirname( $file );
				if ( in_array( $slug, $exclude, true ) || in_array( $file, $exclude, true ) ) {
					continue;
				}
				$to_update[] = $file;
			}
		} else {
			foreach ( $args as $slug ) {
				$file = self::resolve_plugin_file( $slug );
				if ( ! is_wp_error( $file ) ) {
					$to_update[] = $file;
				}
			}
		}
		if ( ! empty( $flags['dry-run'] ) ) {
			return array( 'dry_run' => true, 'would_update' => $to_update );
		}
		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$result   = $upgrader->bulk_upgrade( $to_update );
		return array( 'updated' => array_keys( array_filter( (array) $result ) ), 'raw' => ! is_array( $result ) ? $result : true );
	}

	private static function cmd_theme( string $sub, array $args, array $flags ) {
		switch ( $sub ) {
			case 'list':
				$themes = wp_get_themes();
				$active = get_stylesheet();
				$out    = array();
				foreach ( $themes as $slug => $theme ) {
					$out[] = array(
						'slug'    => $slug,
						'name'    => $theme->get( 'Name' ),
						'version' => $theme->get( 'Version' ),
						'status'  => ( $slug === $active ) ? 'active' : 'inactive',
					);
				}
				return array( 'themes' => $out );
			case 'activate':
				$slug = $args[0] ?? '';
				if ( ! wp_get_theme( $slug )->exists() ) {
					return new WP_Error( 'velnex_not_found', 'Theme not found', array( 'status' => 404 ) );
				}
				switch_theme( $slug );
				return array( 'status' => 'active', 'slug' => $slug );
			case 'status':
				$slug  = $args[0] ?? get_stylesheet();
				$theme = wp_get_theme( $slug );
				if ( ! $theme->exists() ) {
					return new WP_Error( 'velnex_not_found', 'Theme not found', array( 'status' => 404 ) );
				}
				return array(
					'slug'    => $slug,
					'name'    => $theme->get( 'Name' ),
					'version' => $theme->get( 'Version' ),
					'status'  => ( $slug === get_stylesheet() ) ? 'active' : 'inactive',
				);
			case 'delete':
				$slug = $args[0] ?? '';
				if ( $slug === get_stylesheet() || $slug === get_template() ) {
					return new WP_Error( 'velnex_active_theme', 'Cannot delete active theme', array( 'status' => 400 ) );
				}
				require_once ABSPATH . 'wp-admin/includes/theme.php';
				$result = delete_theme( $slug );
				return is_wp_error( $result ) ? $result : array( 'status' => 'deleted', 'slug' => $slug );
			case 'install':
				return self::install_theme( $args[0] ?? '' );
			default:
				return new WP_Error( 'velnex_unknown', 'Unknown theme subcommand', array( 'status' => 400 ) );
		}
	}

	private static function install_theme( string $slug ) {
		if ( '' === $slug ) {
			return new WP_Error( 'velnex_bad_request', 'theme slug required', array( 'status' => 400 ) );
		}
		include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		include_once ABSPATH . 'wp-admin/includes/theme.php';
		include_once ABSPATH . 'wp-admin/includes/file.php';
		$api = themes_api( 'theme_information', array( 'slug' => $slug ) );
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		$upgrader = new Theme_Upgrader( new Automatic_Upgrader_Skin() );
		$result   = $upgrader->install( $api->download_link );
		return is_wp_error( $result ) ? $result : array( 'status' => 'installed', 'slug' => $slug );
	}

	private static function cmd_post( string $sub, array $args, array $flags ) {
		switch ( $sub ) {
			case 'list':
				$q = array(
					'post_type'      => $flags['post_type'] ?? 'post',
					'post_status'    => $flags['post_status'] ?? 'any',
					'posts_per_page' => min( 100, (int) ( $flags['posts_per_page'] ?? 20 ) ),
					'fields'         => ! empty( $flags['format'] ) && 'ids' === $flags['format'] ? 'ids' : 'all',
				);
				$posts = get_posts( $q );
				if ( 'ids' === ( $flags['format'] ?? '' ) ) {
					return array( 'ids' => array_map( 'intval', $posts ) );
				}
				$out = array();
				foreach ( $posts as $p ) {
					$out[] = array(
						'ID'      => $p->ID,
						'title'   => $p->post_title,
						'status'  => $p->post_status,
						'type'    => $p->post_type,
						'date'    => $p->post_date,
					);
				}
				return array( 'posts' => $out );
			case 'get':
				$id = (int) ( $args[0] ?? 0 );
				$p  = get_post( $id );
				if ( ! $p ) {
					return new WP_Error( 'velnex_not_found', 'Post not found', array( 'status' => 404 ) );
				}
				return array(
					'ID'      => $p->ID,
					'title'   => $p->post_title,
					'content' => $p->post_content,
					'excerpt' => $p->post_excerpt,
					'status'  => $p->post_status,
					'type'    => $p->post_type,
				);
			case 'create':
				$data = array(
					'post_title'   => $flags['post_title'] ?? ( $args[0] ?? 'Untitled' ),
					'post_content' => $flags['post_content'] ?? '',
					'post_status'  => $flags['post_status'] ?? 'draft',
					'post_type'    => $flags['post_type'] ?? 'post',
				);
				$id = wp_insert_post( $data, true );
				return is_wp_error( $id ) ? $id : array( 'ID' => $id, 'status' => 'created' );
			case 'update':
				$id = (int) ( $args[0] ?? 0 );
				$data = array( 'ID' => $id );
				foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_type' ) as $k ) {
					if ( isset( $flags[ $k ] ) ) {
						$data[ $k ] = $flags[ $k ];
					}
				}
				$r = wp_update_post( $data, true );
				return is_wp_error( $r ) ? $r : array( 'ID' => $id, 'status' => 'updated' );
			case 'delete':
				$force = ! empty( $flags['force'] );
				$ids   = array_map( 'intval', $args );
				$out   = array();
				foreach ( $ids as $id ) {
					$out[] = array( 'ID' => $id, 'result' => wp_delete_post( $id, $force ) ? 'deleted' : 'failed' );
				}
				return array( 'results' => $out );
			case 'meta':
				return self::cmd_post_meta( $args, $flags );
			default:
				return new WP_Error( 'velnex_unknown', 'Unknown post subcommand', array( 'status' => 400 ) );
		}
	}

	private static function cmd_post_meta( array $args, array $flags ) {
		$action = strtolower( $args[0] ?? '' );
		$id     = (int) ( $args[1] ?? 0 );
		$key    = $args[2] ?? '';
		$val    = $args[3] ?? '';
		switch ( $action ) {
			case 'get':
				return array( 'value' => get_post_meta( $id, $key, true ) );
			case 'list':
				return array( 'meta' => get_post_meta( $id ) );
			case 'add':
			case 'update':
				update_post_meta( $id, $key, $val );
				return array( 'status' => 'ok', 'key' => $key );
			case 'delete':
				delete_post_meta( $id, $key );
				return array( 'status' => 'deleted', 'key' => $key );
			default:
				return new WP_Error( 'velnex_unknown', 'post meta get|list|add|update|delete', array( 'status' => 400 ) );
		}
	}

	private static function cmd_option( string $sub, array $args, array $flags ) {
		$name = $args[0] ?? '';
		switch ( $sub ) {
			case 'get':
				return array( 'name' => $name, 'value' => get_option( $name ) );
			case 'update':
				$val = $args[1] ?? '';
				update_option( $name, $val );
				return array( 'status' => 'updated', 'name' => $name );
			case 'delete':
				delete_option( $name );
				return array( 'status' => 'deleted', 'name' => $name );
			case 'pluck':
				$val = get_option( $name );
				$key = $args[1] ?? '';
				if ( is_array( $val ) && $key !== '' ) {
					return array( 'value' => $val[ $key ] ?? null );
				}
				return array( 'value' => $val );
			default:
				return new WP_Error( 'velnex_unknown', 'option get|update|delete|pluck', array( 'status' => 400 ) );
		}
	}

	private static function cmd_user( string $sub, array $args, array $flags ) {
		switch ( $sub ) {
			case 'list':
				$users = get_users( array( 'number' => min( 100, (int) ( $flags['number'] ?? 20 ) ) ) );
				$out   = array();
				foreach ( $users as $u ) {
					$out[] = array(
						'ID'           => $u->ID,
						'user_login'   => $u->user_login,
						'user_email'   => $u->user_email,
						'display_name' => $u->display_name,
						'roles'        => $u->roles,
					);
				}
				return array( 'users' => $out );
			case 'get':
				$id = (int) ( $args[0] ?? 0 );
				$u  = get_userdata( $id );
				if ( ! $u ) {
					return new WP_Error( 'velnex_not_found', 'User not found', array( 'status' => 404 ) );
				}
				return array(
					'ID'         => $u->ID,
					'user_login' => $u->user_login,
					'user_email' => $u->user_email,
					'roles'      => $u->roles,
				);
			case 'create':
				$id = wp_insert_user(
					array(
						'user_login' => $flags['user_login'] ?? ( $args[0] ?? '' ),
						'user_email' => $flags['user_email'] ?? '',
						'user_pass'  => $flags['user_pass'] ?? wp_generate_password(),
						'role'       => $flags['role'] ?? 'subscriber',
					)
				);
				return is_wp_error( $id ) ? $id : array( 'ID' => $id, 'status' => 'created' );
			case 'update':
				$id   = (int) ( $args[0] ?? 0 );
				$data = array( 'ID' => $id );
				foreach ( array( 'user_email', 'display_name', 'user_pass', 'role' ) as $k ) {
					if ( isset( $flags[ $k ] ) ) {
						$data[ $k ] = $flags[ $k ];
					}
				}
				$r = wp_update_user( $data );
				return is_wp_error( $r ) ? $r : array( 'ID' => $id, 'status' => 'updated' );
			case 'delete':
				require_once ABSPATH . 'wp-admin/includes/user.php';
				$id = (int) ( $args[0] ?? 0 );
				$reassign = isset( $flags['reassign'] ) ? (int) $flags['reassign'] : null;
				$ok = wp_delete_user( $id, $reassign );
				return array( 'ID' => $id, 'status' => $ok ? 'deleted' : 'failed' );
			case 'set-role':
				$id   = (int) ( $args[0] ?? 0 );
				$role = $args[1] ?? ( $flags['role'] ?? '' );
				$u    = new WP_User( $id );
				$u->set_role( $role );
				return array( 'ID' => $id, 'role' => $role );
			default:
				return new WP_Error( 'velnex_unknown', 'Unknown user subcommand', array( 'status' => 400 ) );
		}
	}

	private static function cmd_term( string $sub, array $args, array $flags ) {
		$taxonomy = $args[0] ?? 'category';
		switch ( $sub ) {
			case 'list':
				$terms = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => false,
						'number'     => min( 200, (int) ( $flags['number'] ?? 50 ) ),
					)
				);
				if ( is_wp_error( $terms ) ) {
					return $terms;
				}
				$out = array();
				foreach ( $terms as $t ) {
					$out[] = array(
						'term_id' => $t->term_id,
						'name'    => $t->name,
						'slug'    => $t->slug,
						'count'   => $t->count,
					);
				}
				return array( 'terms' => $out );
			case 'create':
				$name = $args[1] ?? ( $flags['name'] ?? '' );
				$r    = wp_insert_term( $name, $taxonomy, array( 'slug' => $flags['slug'] ?? '' ) );
				return is_wp_error( $r ) ? $r : array( 'term_id' => $r['term_id'], 'status' => 'created' );
			case 'update':
				$id = (int) ( $args[1] ?? 0 );
				$r  = wp_update_term( $id, $taxonomy, array_filter( array(
					'name' => $flags['name'] ?? null,
					'slug' => $flags['slug'] ?? null,
				) ) );
				return is_wp_error( $r ) ? $r : array( 'term_id' => $id, 'status' => 'updated' );
			case 'delete':
				$id = (int) ( $args[1] ?? 0 );
				$r  = wp_delete_term( $id, $taxonomy );
				return is_wp_error( $r ) ? $r : array( 'term_id' => $id, 'status' => 'deleted' );
			default:
				return new WP_Error( 'velnex_unknown', 'term list|create|update|delete', array( 'status' => 400 ) );
		}
	}

	private static function cmd_cache( string $sub ) {
		if ( 'flush' !== $sub ) {
			return new WP_Error( 'velnex_unknown', 'cache flush', array( 'status' => 400 ) );
		}
		wp_cache_flush();
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) {
			LiteSpeed_Cache_API::purge_all();
		}
		do_action( 'velnex_cache_flush' );
		return array( 'status' => 'flushed' );
	}

	private static function cmd_rewrite( string $sub, array $flags ) {
		if ( 'flush' === $sub || 'structure' === $sub ) {
			flush_rewrite_rules( ! empty( $flags['hard'] ) );
			return array( 'status' => 'flushed' );
		}
		return new WP_Error( 'velnex_unknown', 'rewrite flush', array( 'status' => 400 ) );
	}

	private static function cmd_db( string $sub, string $command, array $flags ) {
		if ( 'query' !== $sub ) {
			return new WP_Error( 'velnex_unknown', 'db query only', array( 'status' => 400 ) );
		}
		global $wpdb;
		$sql = self::extract_sql( $command );
		$sql = str_replace( '{prefix}', $wpdb->prefix, $sql );
		if ( '' === $sql || substr_count( $sql, ';' ) > 1 ) {
			return new WP_Error( 'velnex_bad_sql', 'Single SQL statement required', array( 'status' => 400 ) );
		}
		$sql = rtrim( $sql, ';' );
		$limit = min( 1000, max( 1, (int) ( $flags['limit'] ?? 100 ) ) );

		if ( preg_match( '/^\s*SELECT\b/i', $sql ) ) {
			if ( ! preg_match( '/\bLIMIT\b/i', $sql ) ) {
				$sql .= ' LIMIT ' . $limit;
			}
			$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( null === $rows && $wpdb->last_error ) {
				return new WP_Error( 'velnex_sql_error', $wpdb->last_error, array( 'status' => 400 ) );
			}
			return array( 'rows' => $rows, 'count' => is_array( $rows ) ? count( $rows ) : 0 );
		}

		$result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( false === $result ) {
			return new WP_Error( 'velnex_sql_error', $wpdb->last_error, array( 'status' => 400 ) );
		}
		return array( 'affected_rows' => (int) $result );
	}

	private static function cmd_cron( string $sub, array $args, array $flags ) {
		switch ( $sub ) {
			case 'event':
				$action = strtolower( $args[0] ?? 'list' );
				if ( 'list' === $action ) {
					$crons = _get_cron_array();
					$out   = array();
					foreach ( (array) $crons as $ts => $hooks ) {
						foreach ( $hooks as $hook => $events ) {
							foreach ( $events as $event ) {
								$out[] = array(
									'hook' => $hook,
									'time' => $ts,
									'args' => $event['args'] ?? array(),
								);
							}
						}
					}
					return array( 'events' => array_slice( $out, 0, 100 ) );
				}
				if ( 'run' === $action ) {
					$hook = $args[1] ?? '';
					do_action_ref_array( $hook, array() );
					return array( 'status' => 'ran', 'hook' => $hook );
				}
				if ( 'delete' === $action ) {
					$hook = $args[1] ?? '';
					wp_clear_scheduled_hook( $hook );
					return array( 'status' => 'deleted', 'hook' => $hook );
				}
				break;
			case 'test':
				return array( 'spawn' => spawn_cron() ? 'ok' : 'failed_or_locked' );
		}
		return new WP_Error( 'velnex_unknown', 'cron event list|run|delete | cron test', array( 'status' => 400 ) );
	}

	private static function cmd_search_replace( array $args, array $flags ) {
		$old = $args[0] ?? '';
		$new = $args[1] ?? '';
		if ( '' === $old ) {
			return new WP_Error( 'velnex_bad_request', 'old and new required', array( 'status' => 400 ) );
		}
		global $wpdb;
		$tables = array( $wpdb->posts, $wpdb->postmeta, $wpdb->options );
		$dry    = ! empty( $flags['dry-run'] );
		$counts = array();
		foreach ( $tables as $table ) {
			if ( $table === $wpdb->posts ) {
				$sql = $wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_content LIKE %s OR post_title LIKE %s OR post_excerpt LIKE %s",
					'%' . $wpdb->esc_like( $old ) . '%',
					'%' . $wpdb->esc_like( $old ) . '%',
					'%' . $wpdb->esc_like( $old ) . '%'
				);
				$counts['posts_matches'] = (int) $wpdb->get_var( $sql );
				if ( ! $dry && $counts['posts_matches'] ) {
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s), post_title = REPLACE(post_title, %s, %s), post_excerpt = REPLACE(post_excerpt, %s, %s)",
							$old,
							$new,
							$old,
							$new,
							$old,
							$new
						)
					);
				}
			}
			if ( $table === $wpdb->postmeta ) {
				$sql = $wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s",
					'%' . $wpdb->esc_like( $old ) . '%'
				);
				$counts['postmeta_matches'] = (int) $wpdb->get_var( $sql );
				if ( ! $dry && $counts['postmeta_matches'] ) {
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_value LIKE %s",
							$old,
							$new,
							'%' . $wpdb->esc_like( $old ) . '%'
						)
					);
				}
			}
			if ( $table === $wpdb->options ) {
				$sql = $wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s",
					'%' . $wpdb->esc_like( $old ) . '%'
				);
				$counts['options_matches'] = (int) $wpdb->get_var( $sql );
				if ( ! $dry && $counts['options_matches'] ) {
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wpdb->options} SET option_value = REPLACE(option_value, %s, %s) WHERE option_value LIKE %s",
							$old,
							$new,
							'%' . $wpdb->esc_like( $old ) . '%'
						)
					);
				}
			}
		}
		return array(
			'dry_run' => $dry,
			'old'     => $old,
			'new'     => $new,
			'counts'  => $counts,
			'note'    => 'Simple REPLACE; serialized PHP may break — prefer content_edit for structured data.',
		);
	}
}
