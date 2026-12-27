<?php
/**
 * Remote MCP server (Model Context Protocol, Streamable HTTP transport).
 *
 * Stateless: every POST carries one JSON-RPC message and gets one JSON response.
 * Tools reuse the existing Khushal Content Bridge REST routes internally, so every validation,
 * capability and approval rule of those routes applies unchanged.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

/** JSON-RPC protocol error. */
class Khushal_Content_Bridge_MCP_Exception extends Exception {}

class Khushal_Content_Bridge_MCP_Server {

	const PROTOCOL_VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );
	const MAX_BODY_BYTES    = 2097152;
	const STATUSES          = array( 'pending', 'approved', 'rejected', 'applied', 'failed', 'conflicted', 'restored' );

	/** @var bool True only while an authenticated MCP request runs a tool. */
	private static $dispatching = false;
	/** @var string Audit source for proposals created through MCP. */
	private static $source = 'token';
	/** @var string Client authenticated by this MCP request. */
	private static $client_key = '';

	/** @var Khushal_Content_Bridge_Auth */
	private $auth;
	/** @var Khushal_Content_Bridge_OAuth */
	private $oauth;

	public function __construct( Khushal_Content_Bridge_Auth $auth, Khushal_Content_Bridge_OAuth $oauth ) {
		$this->auth  = $auth;
		$this->oauth = $oauth;
	}

	/** Public MCP endpoint URL. */
	public static function url() {
		return rest_url( 'khushal-content-bridge/v1/mcp' );
	}

	/** Lets the token-protected REST routes trust a request already authenticated here. */
	public static function is_authorized_dispatch() {
		return self::$dispatching;
	}

	/** Source recorded in the proposal audit log. */
	public static function audit_source() {
		return self::$source;
	}

	/** Client authenticated by this MCP request. Proposals are visible to their own client only. */
	public static function client_key() {
		return self::$client_key;
	}

	public function register_routes() {
		register_rest_route(
			'khushal-content-bridge/v1',
			'/mcp',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_post' ),
					'permission_callback' => array( $this, 'authenticate' ),
				),
				array(
					'methods'             => array( 'GET', 'DELETE' ),
					'callback'            => array( $this, 'method_not_allowed' ),
					'permission_callback' => array( $this, 'authenticate' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'add_auth_challenge' ), 10, 3 );
	}

	/**
	 * Accepts the Khushal Content Bridge connection token (X-Khushal-Content-Bridge-Token or "Authorization: Bearer")
	 * or an OAuth access token issued by this site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function authenticate( WP_REST_Request $request ) {
		self::$client_key = '';

		$origin = $request->get_header( 'origin' );
		if ( $origin && ! $this->origin_allowed( $origin ) ) {
			return new WP_Error( 'khushal_content_bridge_origin_forbidden', __( 'Requests from this origin are not allowed.', 'khushal-content-bridge' ), array( 'status' => 403 ) );
		}

		$header_token = $request->get_header( 'X-Khushal-Content-Bridge-Token' );
		if ( $header_token ) {
			if ( $this->auth->validate_token( $header_token ) ) {
				self::$source     = 'mcp-token';
				self::$client_key = $this->auth->client_key();
				return true;
			}
			return $this->unauthorized( true );
		}

		$authorization = (string) $request->get_header( 'authorization' );
		if ( preg_match( '/^Bearer\s+([A-Za-z0-9._~+\/-]+=*)\s*$/i', $authorization, $matches ) ) {
			if ( $this->auth->validate_token( $matches[1] ) ) {
				self::$source     = 'mcp-token';
				self::$client_key = $this->auth->client_key();
				return true;
			}
			$access = $this->oauth->validate_access_token( $matches[1] );
			if ( $access ) {
				self::$source     = 'mcp-oauth';
				self::$client_key = 'oauth:' . $access['client_id'] . ':' . (int) $access['user_id'];
				return true;
			}
			return $this->unauthorized( true );
		}

		return $this->unauthorized( false );
	}

	private function unauthorized( $token_sent ) {
		return new WP_Error(
			'khushal_content_bridge_unauthorized',
			$token_sent ? __( 'The access token is invalid, expired or revoked.', 'khushal-content-bridge' ) : __( 'Authentication is required. Connect with your Khushal Content Bridge token or sign in.', 'khushal-content-bridge' ),
			array(
				'status'              => 401,
				'khushal_content_bridge_token_error' => $token_sent,
			)
		);
	}

	/** Adds the WWW-Authenticate challenge (RFC 6750 / RFC 9728) to 401 responses. */
	public function add_auth_challenge( $response, $server, $request ) {
		if ( ! $response instanceof WP_HTTP_Response || 401 !== $response->get_status() || '/khushal-content-bridge/v1/mcp' !== $request->get_route() ) {
			return $response;
		}
		$data       = $response->get_data();
		$token_sent = is_array( $data ) && ! empty( $data['data']['khushal_content_bridge_token_error'] );
		$challenge  = 'Bearer realm="Khushal Content Bridge"';
		if ( Khushal_Content_Bridge_OAuth::is_enabled() ) {
			$challenge .= ', resource_metadata="' . Khushal_Content_Bridge_OAuth::protected_resource_metadata_url() . '", scope="' . Khushal_Content_Bridge_OAuth::SCOPE . '"';
		}
		if ( $token_sent ) {
			$challenge .= ', error="invalid_token"';
		}
		$response->header( 'WWW-Authenticate', $challenge );
		return $response;
	}

	/**
	 * Same-site browser origins are allowed; others only via the khushal_content_bridge_allowed_origins filter.
	 * Desktop/IDE clients and hosted AI apps send no Origin header.
	 */
	private function origin_allowed( $origin ) {
		$origin  = strtolower( untrailingslashit( $origin ) );
		$allowed = array();
		foreach ( array( home_url(), site_url() ) as $url ) {
			$parts = wp_parse_url( $url );
			if ( ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
				$allowed[] = strtolower( $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) );
			}
		}
		/**
		 * Filters browser origins allowed to call the Khushal Content Bridge MCP endpoint.
		 *
		 * @param string[] $allowed Allowed origins, e.g. https://example.com.
		 */
		$allowed = (array) apply_filters( 'khushal_content_bridge_allowed_origins', $allowed );
		return in_array( $origin, array_map( 'strtolower', $allowed ), true );
	}

	/** This server does not offer a server-to-client SSE stream or sessions. */
	public function method_not_allowed() {
		$response = new WP_REST_Response( array( 'message' => __( 'Use POST for MCP requests.', 'khushal-content-bridge' ) ), 405 );
		$response->header( 'Allow', 'POST' );
		return $response;
	}

	/**
	 * Handles one JSON-RPC message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_post( WP_REST_Request $request ) {
		$version = $request->get_header( 'mcp_protocol_version' );
		if ( $version && ! in_array( $version, self::PROTOCOL_VERSIONS, true ) ) {
			return $this->rpc_error( null, -32600, __( 'Unsupported MCP-Protocol-Version.', 'khushal-content-bridge' ), 400 );
		}

		$body = $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY_BYTES ) {
			return $this->rpc_error( null, -32600, __( 'Request is too large.', 'khushal-content-bridge' ), 413 );
		}
		$message = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $message ) ) {
			return $this->rpc_error( null, -32700, __( 'Parse error.', 'khushal-content-bridge' ), 400 );
		}
		if ( array() === $message || array_keys( $message ) === range( 0, count( $message ) - 1 ) ) {
			return $this->rpc_error( null, -32600, __( 'Batch requests are not supported.', 'khushal-content-bridge' ), 400 );
		}

		$has_id = array_key_exists( 'id', $message );
		if ( ! isset( $message['method'] ) ) {
			// A JSON-RPC response from the client (no server requests are ever sent, so it is ignored).
			if ( $has_id && ( array_key_exists( 'result', $message ) || array_key_exists( 'error', $message ) ) ) {
				return new WP_REST_Response( null, 202 );
			}
			return $this->rpc_error( null, -32600, __( 'Invalid request.', 'khushal-content-bridge' ), 400 );
		}

		$id = $has_id ? $message['id'] : null;
		if ( $has_id && ! is_string( $id ) && ! is_int( $id ) ) {
			return $this->rpc_error( null, -32600, __( 'Invalid request id.', 'khushal-content-bridge' ), 400 );
		}
		if ( ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] || ! is_string( $message['method'] ) ) {
			return $this->rpc_error( $id, -32600, __( 'Invalid request.', 'khushal-content-bridge' ), 400 );
		}
		if ( ! $has_id ) {
			return new WP_REST_Response( null, 202 ); // Notification, e.g. notifications/initialized.
		}

		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();
		try {
			$result = $this->call_method( $message['method'], $params );
		} catch ( Khushal_Content_Bridge_MCP_Exception $exception ) {
			return $this->rpc_error( $id, $exception->getCode(), $exception->getMessage(), 200 );
		}

		return $this->no_store(
			new WP_REST_Response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => $result,
				),
				200
			)
		);
	}

	private function call_method( $method, array $params ) {
		switch ( $method ) {
			case 'initialize':
				$requested = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
				return array(
					'protocolVersion' => in_array( $requested, self::PROTOCOL_VERSIONS, true ) ? $requested : self::PROTOCOL_VERSIONS[0],
					'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
					'serverInfo'      => array(
						'name'    => 'khushal-content-bridge',
						'title'   => 'Khushal Content Bridge for AI',
						'version' => KHUSHAL_CONTENT_BRIDGE_VERSION,
					),
					'instructions'    => __( 'Khushal Content Bridge connects to a WordPress site. You can read published posts and pages and submit content proposals, including tags, categories and a featured image. Nothing changes on the site until a WordPress administrator approves the proposal in wp-admin; you cannot approve, publish, delete or upload anything. Before proposing an update, read the item and pass its content_hash as base_hash. Use wp_list_categories for category IDs and wp_list_media for featured image IDs.', 'khushal-content-bridge' ),
				);
			case 'ping':
				return new stdClass();
			case 'tools/list':
				return array( 'tools' => $this->list_tools() );
			case 'tools/call':
				$name = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
				$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
				return $this->call_tool( $name, $args );
		}
		throw new Khushal_Content_Bridge_MCP_Exception( esc_html__( 'Method not found.', 'khushal-content-bridge' ), -32601 );
	}

	/** Tool definitions: name => [title, description, input schema, annotations, handler]. */
	private function tools() {
		$read  = array(
			'readOnlyHint'    => true,
			'destructiveHint' => false,
			'idempotentHint'  => true,
			'openWorldHint'   => false,
		);
		$write = array(
			'readOnlyHint'    => false,
			'destructiveHint' => false,
			'idempotentHint'  => false,
			'openWorldHint'   => false,
		);
		$id    = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$tools = array(
			'wp_get_site_info' => array(
				'title'       => __( 'Get site info', 'khushal-content-bridge' ),
				'description' => __( 'Get safe WordPress site information: name, URL, WordPress and PHP versions, active theme, timezone.', 'khushal-content-bridge' ),
				'properties'  => array(),
				'required'    => array(),
				'annotations' => $read,
				'handler'     => function () {
					return $this->ok( $this->rest( 'GET', '/site' ) );
				},
			),
		);

		foreach ( array( 'post', 'page' ) as $type ) {
			$plural = $type . 's';
			$list   = array(
				'search'   => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 200,
					'description' => __( 'Search phrase.', 'khushal-content-bridge' ),
				),
				'page'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'Page number, starting at 1.', 'khushal-content-bridge' ),
				),
				'per_page' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => Khushal_Content_Bridge_Content::MAX_PER_PAGE,
					'description' => __( 'Items per page (1-20, default 10).', 'khushal-content-bridge' ),
				),
			);
			if ( 'post' === $type ) {
				$list['category'] = array_merge( $id, array( 'description' => __( 'Category ID filter.', 'khushal-content-bridge' ) ) );
			}

			$tools[ "wp_list_{$plural}" ] = array(
				/* translators: %s: "posts" or "pages". */
				'title'       => sprintf( __( 'List published %s', 'khushal-content-bridge' ), $plural ),
				/* translators: 1: "posts" or "pages", 2: "post" or "page". */
				'description' => sprintf( __( 'List published, non-password-protected WordPress %1$s, newest first, with search and pagination. Items include title, excerpt, slug and dates; the body is omitted. Use wp_get_%2$s for it.', 'khushal-content-bridge' ), $plural, $type ),
				'properties'  => $list,
				'required'    => array(),
				'annotations' => $read,
				'handler'     => function ( $args ) use ( $plural ) {
					return $this->ok( $this->without_bodies( $this->rest( 'GET', '/' . $plural, $args ) ) );
				},
			);

			$tools[ "wp_get_{$type}" ] = array(
				/* translators: %s: "post" or "page". */
				'title'       => sprintf( __( 'Get a published %s', 'khushal-content-bridge' ), $type ),
				/* translators: %s: "post" or "page". */
				'description' => sprintf( __( 'Get one published WordPress %s by ID. "content" is rendered HTML for reading. "raw.content" is the stored source (blocks/shortcodes): base any update proposal on raw.content, and pass content_hash as base_hash.', 'khushal-content-bridge' ), $type ),
				'properties'  => array( 'id' => array_merge( $id, array( 'description' => __( 'Content ID.', 'khushal-content-bridge' ) ) ) ),
				'required'    => array( 'id' ),
				'annotations' => $read,
				'handler'     => function ( $args ) use ( $plural ) {
					return $this->ok( $this->rest( 'GET', '/' . $plural . '/' . (int) $args['id'] ) );
				},
			);

			$fields = array(
				'title'   => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 255,
					'description' => __( 'Title (plain text).', 'khushal-content-bridge' ),
				),
				'content' => array(
					'type'        => 'string',
					'maxLength'   => 1048576,
					'description' => __( 'Body. Block markup or HTML; unsafe HTML is removed.', 'khushal-content-bridge' ),
				),
				'excerpt' => array(
					'type'        => 'string',
					'maxLength'   => 65535,
					'description' => __( 'Excerpt (plain text).', 'khushal-content-bridge' ),
				),
				'slug'    => array(
					'type'        => 'string',
					'maxLength'   => 200,
					'description' => __( 'URL slug. Changing it changes the live URL.', 'khushal-content-bridge' ),
				),
			);
			$meta_fields = Khushal_Content_Bridge_Proposals::supported_meta_fields( $type );
			if ( in_array( 'tags', $meta_fields, true ) ) {
				$fields['tags'] = array(
					'type'        => 'array',
					'items'       => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => Khushal_Content_Bridge_Proposals::MAX_TAG_LENGTH,
					),
					'maxItems'    => Khushal_Content_Bridge_Proposals::MAX_TAGS,
					'description' => __( 'Tag names (no commas). Replaces all tags of the item; send [] to remove all. Tags that do not exist yet are created when the proposal is approved.', 'khushal-content-bridge' ),
				);
			}
			if ( in_array( 'categories', $meta_fields, true ) ) {
				$fields['categories'] = array(
					'type'        => 'array',
					'items'       => $id,
					'minItems'    => 1,
					'maxItems'    => Khushal_Content_Bridge_Proposals::MAX_CATEGORIES,
					'description' => __( 'Existing category IDs from wp_list_categories. Replaces all categories of the item.', 'khushal-content-bridge' ),
				);
			}
			if ( in_array( 'featured_media', $meta_fields, true ) ) {
				$fields['featured_media'] = array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => __( 'Featured image: an image ID from wp_list_media, or 0 to remove the featured image. Images cannot be uploaded through Khushal Content Bridge.', 'khushal-content-bridge' ),
				);
			}
			$editable = array_keys( $fields );

			$tools[ "wp_create_{$type}_proposal" ] = array(
				/* translators: %s: "post" or "page". */
				'title'       => sprintf( __( 'Propose a new %s', 'khushal-content-bridge' ), $type ),
				/* translators: %s: "post" or "page". */
				'description' => sprintf( __( 'Submit a proposal for a NEW %s. Nothing is created until a WordPress administrator approves it in wp-admin; approved content is always created as a draft, never published.', 'khushal-content-bridge' ), $type ),
				'properties'  => $fields,
				'required'    => array( 'title', 'content' ),
				'annotations' => $write,
				'handler'     => function ( $args ) use ( $plural ) {
					return $this->proposal_result( $this->rest( 'POST', '/proposals/' . $plural, $args ) );
				},
			);

			$update_fields              = $fields;
			$update_fields['id']        = array_merge( $id, array( 'description' => __( 'ID of the published item to change.', 'khushal-content-bridge' ) ) );
			$update_fields['base_hash'] = array(
				'type'        => 'string',
				'pattern'     => '^[a-fA-F0-9]{64}$',
				'description' => __( 'The content_hash from the get tool. If the content changed since then, the proposal is rejected.', 'khushal-content-bridge' ),
			);

			$tools[ "wp_update_{$type}_proposal" ] = array(
				/* translators: %s: "post" or "page". */
				'title'       => sprintf( __( 'Propose changes to a %s', 'khushal-content-bridge' ), $type ),
				/* translators: %s: "post" or "page". */
				'description' => sprintf( __( 'Submit a proposal to change an existing published %1$s. Only the fields you send are changed. Read it first with wp_get_%1$s: write "content" from raw.content (not the rendered content) and pass content_hash as base_hash. Nothing changes until an administrator approves it in wp-admin.', 'khushal-content-bridge' ), $type ),
				'properties'  => $update_fields,
				'required'    => array( 'id' ),
				'annotations' => $write,
				'handler'     => function ( $args ) use ( $plural, $editable ) {
					if ( ! array_intersect( $editable, array_keys( $args ) ) ) {
						/* translators: %s: comma-separated field names. */
						return $this->tool_error( sprintf( __( 'Provide at least one of: %s.', 'khushal-content-bridge' ), implode( ', ', $editable ) ) );
					}
					$item_id = (int) $args['id'];
					unset( $args['id'] );
					return $this->proposal_result( $this->rest( 'POST', '/proposals/' . $plural . '/' . $item_id, $args ) );
				},
			);
		}

		$search_paging = array(
			'search'   => array(
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => 200,
				'description' => __( 'Search phrase.', 'khushal-content-bridge' ),
			),
			'page'     => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'Page number, starting at 1.', 'khushal-content-bridge' ),
			),
			'per_page' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => Khushal_Content_Bridge_Content::MAX_PER_PAGE,
				'description' => __( 'Items per page (1-20, default 10).', 'khushal-content-bridge' ),
			),
		);

		$category_paging                        = $search_paging;
		$category_paging['per_page']['maximum'] = 100;
		$category_paging['per_page']['description'] = __( 'Items per page (1-100, default 100).', 'khushal-content-bridge' );
		$tools['wp_list_categories']            = array(
			'title'       => __( 'List categories', 'khushal-content-bridge' ),
			'description' => __( 'List post categories (ID, name, slug, parent, post count), sorted by name. Use the IDs in the "categories" field of post proposals. New categories cannot be created through Khushal Content Bridge.', 'khushal-content-bridge' ),
			'properties'  => $category_paging,
			'required'    => array(),
			'annotations' => $read,
			'handler'     => function ( $args ) {
				return $this->ok( $this->rest( 'GET', '/categories', $args ) );
			},
		);

		$tools['wp_list_media'] = array(
			'title'       => __( 'List Media Library images', 'khushal-content-bridge' ),
			'description' => __( 'List images in the Media Library, newest first, with ID, title, alt text, URL and size. Only images that are unattached or belong to published content are listed. Use an ID as "featured_media" in a proposal. Uploading is not possible through Khushal Content Bridge; ask the site owner to upload images in wp-admin.', 'khushal-content-bridge' ),
			'properties'  => $search_paging,
			'required'    => array(),
			'annotations' => $read,
			'handler'     => function ( $args ) {
				return $this->ok( $this->rest( 'GET', '/media', $args ) );
			},
		);

		$tools['wp_list_proposals'] = array(
			'title'       => __( 'List proposals', 'khushal-content-bridge' ),
			'description' => __( 'List the content proposals submitted through this connection and their review status, newest first. Proposals of other apps are not visible.', 'khushal-content-bridge' ),
			'properties'  => array(
				'status'   => array(
					'type'        => 'string',
					'enum'        => self::STATUSES,
					'description' => __( 'Filter by status.', 'khushal-content-bridge' ),
				),
				'page'     => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'per_page' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => Khushal_Content_Bridge_Proposals::MAX_PER_PAGE,
					'description' => __( 'Items per page (1-50, default 20).', 'khushal-content-bridge' ),
				),
			),
			'required'    => array(),
			'annotations' => $read,
			'handler'     => function ( $args ) {
				return $this->ok( $this->rest( 'GET', '/proposals', $args ) );
			},
		);

		$tools['wp_get_proposal'] = array(
			'title'       => __( 'Get a proposal', 'khushal-content-bridge' ),
			'description' => __( 'Get one proposal submitted through this connection: status, proposed fields, review note and the wp-admin review link.', 'khushal-content-bridge' ),
			'properties'  => array( 'proposal_id' => $id ),
			'required'    => array( 'proposal_id' ),
			'annotations' => $read,
			'handler'     => function ( $args ) {
				return $this->ok( $this->rest( 'GET', '/proposals/' . (int) $args['proposal_id'] ) );
			},
		);

		foreach ( array( 'approve', 'reject' ) as $action ) {
			$tools[ "wp_{$action}_proposal" ] = array(
				'title'       => 'approve' === $action ? __( 'Request approval of a proposal', 'khushal-content-bridge' ) : __( 'Request rejection of a proposal', 'khushal-content-bridge' ),
				'description' => 'approve' === $action
					? __( 'Khushal Content Bridge never lets an AI client approve proposals. This tool checks the proposal status and returns the wp-admin review link where a WordPress administrator can approve it. It changes nothing.', 'khushal-content-bridge' )
					: __( 'Khushal Content Bridge never lets an AI client reject proposals. This tool checks the proposal status and returns the wp-admin review link where a WordPress administrator can reject it. It changes nothing.', 'khushal-content-bridge' ),
				'properties'  => array( 'proposal_id' => $id ),
				'required'    => array( 'proposal_id' ),
				'annotations' => $read,
				'handler'     => function ( $args ) use ( $action ) {
					return $this->review_link( (int) $args['proposal_id'], $action );
				},
			);
		}

		return $tools;
	}

	private function list_tools() {
		$list = array();
		foreach ( $this->tools() as $name => $tool ) {
			$list[] = array(
				'name'        => $name,
				'title'       => $tool['title'],
				'description' => $tool['description'],
				'inputSchema' => $this->public_schema( $tool ),
				'annotations' => array_merge( array( 'title' => $tool['title'] ), $tool['annotations'] ),
			);
		}
		return $list;
	}

	/** JSON Schema with objects kept as objects in JSON (empty PHP arrays would encode as []). */
	private function public_schema( array $tool ) {
		$schema = array(
			'type'                 => 'object',
			'properties'           => $tool['properties'] ? $tool['properties'] : new stdClass(),
			'additionalProperties' => false,
		);
		if ( $tool['required'] ) {
			$schema['required'] = $tool['required'];
		}
		return $schema;
	}

	private function call_tool( $name, array $args ) {
		$tools = $this->tools();
		if ( ! isset( $tools[ $name ] ) ) {
			throw new Khushal_Content_Bridge_MCP_Exception( esc_html__( 'Unknown tool.', 'khushal-content-bridge' ), -32602 );
		}
		$tool   = $tools[ $name ];
		$schema = array(
			'type'                 => 'object',
			'properties'           => $tool['properties'],
			'required'             => $tool['required'],
			'additionalProperties' => false,
		);

		// Input errors are tool errors so the model can correct itself (MCP spec).
		$valid = rest_validate_value_from_schema( $args, $schema, 'arguments' );
		if ( is_wp_error( $valid ) ) {
			return $this->tool_error( $valid->get_error_message() );
		}
		$args = rest_sanitize_value_from_schema( $args, $schema, 'arguments' );
		if ( is_wp_error( $args ) ) {
			return $this->tool_error( $args->get_error_message() );
		}

		try {
			return call_user_func( $tool['handler'], $args );
		} catch ( Khushal_Content_Bridge_MCP_Exception $exception ) {
			return $this->tool_error( $exception->getMessage() );
		} catch ( Throwable $throwable ) {
			return $this->tool_error( __( 'Unexpected Khushal Content Bridge error.', 'khushal-content-bridge' ) );
		}
	}

	/**
	 * Runs an internal request against the Khushal Content Bridge REST routes.
	 *
	 * @throws Khushal_Content_Bridge_MCP_Exception With a safe message when the route returns an error.
	 */
	private function rest( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/khushal-content-bridge/v1' . $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}

		self::$dispatching = true;
		try {
			$response = rest_do_request( $request );
		} finally {
			self::$dispatching = false;
		}

		if ( $response->is_error() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text JSON-RPC tool message, never rendered as HTML.
			throw new Khushal_Content_Bridge_MCP_Exception( $this->safe_error( $response ), 0 );
		}
		return rest_get_server()->response_to_data( $response, false );
	}

	/** Only Khushal Content Bridge and REST validation messages are passed through to the AI client. */
	private function safe_error( WP_REST_Response $response ) {
		$error = $response->as_error();
		$code  = (string) $error->get_error_code();
		if ( 0 !== strpos( $code, 'khushal_content_bridge_' ) && 0 !== strpos( $code, 'rest_' ) ) {
			/* translators: %d: HTTP status code. */
			return sprintf( __( 'WordPress returned HTTP %d.', 'khushal-content-bridge' ), $response->get_status() );
		}
		$message = wp_strip_all_tags( $error->get_error_message() );
		$data    = $error->get_error_data();
		if ( is_array( $data ) && ! empty( $data['params'] ) && is_array( $data['params'] ) ) {
			$message .= ' ' . wp_strip_all_tags( implode( ' ', array_map( 'strval', $data['params'] ) ) );
		}
		return $message;
	}

	private function without_bodies( $data ) {
		if ( is_array( $data ) && isset( $data['items'] ) && is_array( $data['items'] ) ) {
			foreach ( $data['items'] as $index => $item ) {
				if ( is_array( $item ) ) {
					unset( $data['items'][ $index ]['content'] );
				}
			}
		}
		return $data;
	}

	private function proposal_result( $proposal ) {
		$review_url = isset( $proposal['review_url'] ) ? (string) $proposal['review_url'] : '';
		/* translators: 1: proposal ID, 2: wp-admin review URL. */
		$note = sprintf( __( 'Proposal #%1$d submitted and waiting for administrator review: %2$s', 'khushal-content-bridge' ), isset( $proposal['id'] ) ? (int) $proposal['id'] : 0, $review_url );
		return $this->ok( $proposal, $note );
	}

	private function review_link( $proposal_id, $action ) {
		$proposal   = $this->rest( 'GET', '/proposals/' . $proposal_id );
		$status     = isset( $proposal['status'] ) ? (string) $proposal['status'] : '';
		$review_url = isset( $proposal['review_url'] ) ? (string) $proposal['review_url'] : '';
		$pending    = 'pending' === $status;
		if ( $pending ) {
			$note = 'approve' === $action
				/* translators: 1: proposal ID, 2: review URL. */
				? sprintf( __( 'Proposal #%1$d is pending. It was NOT approved: only a WordPress administrator can do that. Ask them to open: %2$s', 'khushal-content-bridge' ), $proposal_id, $review_url )
				/* translators: 1: proposal ID, 2: review URL. */
				: sprintf( __( 'Proposal #%1$d is pending. It was NOT rejected: only a WordPress administrator can do that. Ask them to open: %2$s', 'khushal-content-bridge' ), $proposal_id, $review_url );
		} else {
			/* translators: 1: proposal ID, 2: status. */
			$note = sprintf( __( 'Proposal #%1$d is already "%2$s". No action was taken.', 'khushal-content-bridge' ), $proposal_id, $status );
		}
		return $this->ok(
			array(
				'proposal_id'     => $proposal_id,
				'status'          => $status,
				'changed'         => false,
				'action_required' => $pending ? 'administrator_review' : 'none',
				'review_url'      => $review_url,
			),
			$note
		);
	}

	private function ok( $data, $note = '' ) {
		$json   = (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$result = array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => '' !== $note ? $note . "\n\n" . $json : $json,
				),
			),
			'isError' => false,
		);
		if ( is_array( $data ) && $data && ! wp_is_numeric_array( $data ) ) {
			$result['structuredContent'] = $data;
		}
		return $result;
	}

	private function tool_error( $message ) {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) $message,
				),
			),
			'isError' => true,
		);
	}

	private function rpc_error( $id, $code, $message, $status ) {
		return $this->no_store(
			new WP_REST_Response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'error'   => array(
						'code'    => (int) $code,
						'message' => (string) $message,
					),
				),
				$status
			)
		);
	}

	private function no_store( WP_REST_Response $response ) {
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
