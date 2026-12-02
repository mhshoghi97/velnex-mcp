<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Velnex_REST {
	const NS = 'velnex/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			self::NS,
			'/site-info',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'site_info' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/content/edit',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Content', 'edit' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_edit_posts' ),
			)
		);

		register_rest_route(
			self::NS,
			'/content/search',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Content', 'search' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_edit_posts' ),
			)
		);

		register_rest_route(
			self::NS,
			'/media/upload',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Media', 'upload_from_url' ),
				'permission_callback' => static function () {
					return current_user_can( 'upload_files' ) ? true : new WP_Error( 'velnex_forbidden', 'upload_files required', array( 'status' => 403 ) );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/page-html',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Media', 'page_html' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_edit_posts' ),
			)
		);

		register_rest_route(
			self::NS,
			'/cli',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_CLI', 'handle' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/approvals/(?P<op_id>[a-zA-Z0-9_]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'approval_status' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/theme/draft',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Theme', 'handle' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/theme/preview',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Velnex_Theme', 'preview' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/files',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Velnex_Files', 'list_files' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/files/read',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Velnex_Files', 'read_file' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/files/write',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Files', 'write_file' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/files/edit',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Files', 'edit_file' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/files/delete',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Files', 'delete_file' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/files/search',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Files', 'search_files' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/files/outline',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Velnex_Files', 'outline' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/abilities',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'discover_abilities' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/abilities/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'run_ability' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/snippets',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Snippets', 'handle' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/health',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'health' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/abilities/info',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ability_info' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/elementor/widgets',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Velnex_Elementor', 'list_widgets' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_edit_posts' ),
			)
		);

		register_rest_route(
			self::NS,
			'/uploads/request',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Velnex_Uploads', 'request' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/uploads/(?P<upload_id>[a-zA-Z0-9_]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Velnex_Uploads', 'status' ),
				'permission_callback' => array( 'Velnex_Auth', 'permission_manage' ),
			)
		);
	}

	public static function health(): array {
		$upload = wp_upload_dir();
		return array(
			'ok'             => true,
			'plugin_version' => VELNEX_MCP_VERSION,
			'features'       => array(
				'content_edit'    => true,
				'cli'             => true,
				'draft_theme'     => true,
				'media_upload'    => true,
				'approvals'       => true,
				'elementor'       => true,
				'request_upload'  => true,
				'rate_limit'      => (bool) get_option( 'velnex_mcp_rate_limit_enabled', true ),
			),
			'checks'         => array(
				'rest'            => true,
				'uploads_writable'=> empty( $upload['error'] ) && is_writable( $upload['basedir'] ),
				'draft_exists'    => (bool) Velnex_Theme::get_draft(),
				'application_passwords' => class_exists( 'WP_Application_Passwords' ),
				'elementor_active'=> defined( 'ELEMENTOR_VERSION' ),
				'wpcode'          => post_type_exists( 'wpcode' ) || defined( 'WPCODE_VERSION' ),
			),
		);
	}

	public static function ability_info( WP_REST_Request $request ) {
		$name = sanitize_text_field( (string) $request->get_param( 'name' ) );
		if ( '' === $name ) {
			return new WP_Error( 'velnex_bad_request', 'name required', array( 'status' => 400 ) );
		}
		if ( function_exists( 'wp_get_ability' ) ) {
			$ability = wp_get_ability( $name );
			if ( ! $ability ) {
				return new WP_Error( 'velnex_not_found', 'Ability not found', array( 'status' => 404 ) );
			}
			$info = array( 'name' => $name );
			if ( method_exists( $ability, 'get_description' ) ) {
				$info['description'] = $ability->get_description();
			}
			if ( method_exists( $ability, 'get_input_schema' ) ) {
				$info['input_schema'] = $ability->get_input_schema();
			}
			if ( method_exists( $ability, 'get_output_schema' ) ) {
				$info['output_schema'] = $ability->get_output_schema();
			}
			if ( method_exists( $ability, 'get_meta' ) ) {
				$info['meta'] = $ability->get_meta();
			}
			return $info;
		}
		$filtered = apply_filters( 'velnex_ability_info', null, $name );
		if ( null === $filtered ) {
			return new WP_Error( 'velnex_not_found', 'Ability runtime not available', array( 'status' => 404 ) );
		}
		return $filtered;
	}

	public static function site_info(): array {
		global $wp_version;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$theme   = wp_get_theme();
		$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			$plugins[] = array(
				'file'    => $file,
				'name'    => $data['Name'],
				'version' => $data['Version'],
				'active'  => is_plugin_active( $file ),
			);
		}

		return array(
			'name'            => get_bloginfo( 'name' ),
			'url'             => home_url( '/' ),
			'description'     => get_bloginfo( 'description' ),
			'version'         => $wp_version,
			'php_version'     => PHP_VERSION,
			'plugin_version'  => VELNEX_MCP_VERSION,
			'active_theme'    => array(
				'name'   => $theme->get( 'Name' ),
				'slug'   => $theme->get_stylesheet(),
				'version'=> $theme->get( 'Version' ),
			),
			'plugins'         => $plugins,
			'features'        => array(
				'content_edit'   => true,
				'cli'            => true,
				'draft_theme'    => true,
				'media_upload'   => true,
				'approvals'      => true,
				'wp_content_read'=> true,
				'elementor'      => true,
				'request_upload' => true,
				'snippets'       => post_type_exists( 'wpcode' ) || defined( 'WPCODE_VERSION' ),
			),
			'draft_theme'     => Velnex_Theme::get_draft() ? array(
				'exists' => true,
				'type'   => Velnex_Theme::get_draft()['type'] ?? null,
			) : array( 'exists' => false ),
		);
	}

	public static function approval_status( WP_REST_Request $request ) {
		$op_id = $request['op_id'];
		$op    = Velnex_Approvals::get( $op_id );
		if ( ! $op ) {
			return new WP_Error( 'velnex_not_found', 'Unknown op_id', array( 'status' => 404 ) );
		}
		return array(
			'op_id'  => $op_id,
			'status' => $op['status'],
			'summary'=> $op['summary'] ?? '',
			'result' => $op['result'] ?? null,
		);
	}

	public static function discover_abilities( WP_REST_Request $request ) {
		$category = $request->get_param( 'category' );
		$abilities = array();

		// WP 6.9+ Abilities API if present.
		if ( class_exists( 'WP_Ability' ) || function_exists( 'wp_get_abilities' ) ) {
			if ( function_exists( 'wp_get_abilities' ) ) {
				foreach ( wp_get_abilities() as $ability ) {
					$name = is_object( $ability ) && method_exists( $ability, 'get_name' ) ? $ability->get_name() : (string) $ability;
					$desc = is_object( $ability ) && method_exists( $ability, 'get_description' ) ? $ability->get_description() : '';
					$row  = array( 'name' => $name, 'description' => $desc );
					if ( $category && false === stripos( $name . ' ' . $desc, $category ) ) {
						continue;
					}
					$abilities[] = $row;
				}
			}
		}

		/**
		 * Allow plugins to register ability metadata for Velnex discovery.
		 *
		 * @param array $abilities List of [name, description, category?].
		 */
		$abilities = apply_filters( 'velnex_abilities', $abilities );

		if ( $category ) {
			$abilities = array_values(
				array_filter(
					$abilities,
					static function ( $a ) use ( $category ) {
						$hay = ( $a['name'] ?? '' ) . ' ' . ( $a['description'] ?? '' ) . ' ' . ( $a['category'] ?? '' );
						return false !== stripos( $hay, $category );
					}
				)
			);
		}

		return array(
			'count'     => count( $abilities ),
			'abilities' => $abilities,
			'note'      => empty( $abilities )
				? 'No abilities registered. Use rest_api or run_wp_cli instead.'
				: null,
		);
	}

	public static function run_ability( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$name   = sanitize_text_field( $params['name'] ?? '' );
		$input  = $params['input'] ?? array();
		if ( '' === $name ) {
			return new WP_Error( 'velnex_bad_request', 'name required', array( 'status' => 400 ) );
		}

		if ( function_exists( 'wp_get_ability' ) ) {
			$ability = wp_get_ability( $name );
			if ( ! $ability ) {
				return new WP_Error( 'velnex_not_found', 'Ability not found', array( 'status' => 404 ) );
			}
			$annotations = method_exists( $ability, 'get_meta' ) ? ( $ability->get_meta()['annotations'] ?? array() ) : array();
			if ( ! empty( $annotations['destructive'] ) ) {
				return Velnex_Approvals::create(
					'cli',
					array( 'command' => 'ability ' . $name ),
					'Run ability: ' . $name
				);
			}
			if ( method_exists( $ability, 'execute' ) ) {
				return array( 'result' => $ability->execute( $input ) );
			}
		}

		$result = apply_filters( 'velnex_run_ability', null, $name, $input );
		if ( null === $result ) {
			return new WP_Error(
				'velnex_no_ability_runtime',
				'Abilities API runtime not available on this site. Use rest_api or run_wp_cli.',
				array( 'status' => 501 )
			);
		}
		return array( 'result' => $result );
	}
}
