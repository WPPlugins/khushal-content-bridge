<?php
/**
 * Khushal Content Bridge REST API.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

class Khushal_Content_Bridge_REST_API {

	/** @var Khushal_Content_Bridge_Auth */
	private $auth;
	/** @var Khushal_Content_Bridge_Content */
	private $content;
	/** @var Khushal_Content_Bridge_Proposals */
	private $proposals;

	/**
	 * @param Khushal_Content_Bridge_Auth $auth Authentication service.
	 */
	public function __construct( Khushal_Content_Bridge_Auth $auth ) {
		$this->auth = $auth;
		$this->content = new Khushal_Content_Bridge_Content();
		$this->proposals = new Khushal_Content_Bridge_Proposals();
	}

	/** Registers the API route. */
	public function register_routes() {
		register_rest_route(
			'khushal-content-bridge/v1',
			'/site',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_site' ),
				'permission_callback' => array( $this, 'authorize_request' ),
			)
		);

		$this->register_content_routes();
		$this->register_proposal_routes();
	}

	/**
	 * Registers proposal routes.
	 *
	 * A client may submit proposals and read its own. Approval and rejection require a
	 * logged-in administrator with a REST nonce (cookie session); the token alone can
	 * never approve, reject, or publish anything.
	 */
	private function register_proposal_routes() {
		$fields = array(
			'title'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
			'content' => array( 'type' => 'string' ),
			'excerpt' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field' ),
			'slug'    => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_title' ),
			'tags'           => array(
				'description' => __( 'Tag names. Replaces all tags. Missing tags are created on approval. Posts only.', 'khushal-content-bridge' ),
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'maxItems'    => Khushal_Content_Bridge_Proposals::MAX_TAGS,
			),
			'categories'     => array(
				'description' => __( 'Existing category IDs. Replaces all categories. Posts only.', 'khushal-content-bridge' ),
				'type'        => 'array',
				'items'       => array( 'type' => 'integer', 'minimum' => 1 ),
				'minItems'    => 1,
				'maxItems'    => Khushal_Content_Bridge_Proposals::MAX_CATEGORIES,
			),
			'featured_media' => array(
				'description' => __( 'Media Library image ID for the featured image, or 0 to remove it.', 'khushal-content-bridge' ),
				'type'        => 'integer',
				'minimum'     => 0,
			),
		);
		$id_args     = array( 'id' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ) );
		$update_args = array_merge(
			$id_args,
			$fields,
			array(
				'base_hash' => array(
					'description' => __( 'The content_hash returned when the content was read. The proposal is rejected if the content changed since then.', 'khushal-content-bridge' ),
					'type'        => 'string',
					'pattern'     => '^[a-fA-F0-9]{64}$',
				),
			)
		);

		$this->register_write_route( '/proposals/posts', array( $this, 'create_post_proposal' ), array( $this, 'authorize_post_proposal' ), $fields );
		$this->register_write_route( '/proposals/posts/(?P<id>[\\d]+)', array( $this, 'update_post_proposal' ), array( $this, 'authorize_post_proposal' ), $update_args );
		$this->register_write_route( '/proposals/pages', array( $this, 'create_page_proposal' ), array( $this, 'authorize_page_proposal' ), $fields );
		$this->register_write_route( '/proposals/pages/(?P<id>[\\d]+)', array( $this, 'update_page_proposal' ), array( $this, 'authorize_page_proposal' ), $update_args );

		register_rest_route(
			'khushal-content-bridge/v1',
			'/proposals',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_proposals' ),
				'permission_callback' => array( $this, 'authorize_proposal_list' ),
				'args'                => array(
					'status'   => array( 'type' => 'string', 'enum' => Khushal_Content_Bridge_Proposals::STATUSES ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => Khushal_Content_Bridge_Proposals::MAX_PER_PAGE ),
				),
			)
		);
		register_rest_route(
			'khushal-content-bridge/v1',
			'/proposals/(?P<id>[\\d]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_proposal' ),
				'permission_callback' => array( $this, 'authorize_proposal_read' ),
				'args'                => $id_args,
			)
		);
		$this->register_write_route( '/proposals/(?P<id>[\\d]+)/approve', array( $this, 'approve_proposal' ), array( $this, 'authorize_admin_mutation' ), $id_args );
		$this->register_write_route( '/proposals/(?P<id>[\\d]+)/reject', array( $this, 'reject_proposal' ), array( $this, 'authorize_admin_mutation' ), array_merge( $id_args, array( 'note' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field' ) ) ) );
	}

	/** Registers an authenticated proposal mutation route. */
	private function register_write_route( $route, $callback, $permission_callback, array $args ) {
		register_rest_route(
			'khushal-content-bridge/v1',
			$route,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => $callback,
				'permission_callback' => $permission_callback,
				'args'                => $args,
			)
		);
	}

	/** Creates a post proposal. */
	public function create_post_proposal( WP_REST_Request $request ) {
		return $this->submit_proposal( 'post', 0, $request );
	}

	/** Creates a post update proposal. */
	public function update_post_proposal( WP_REST_Request $request ) {
		return $this->submit_proposal( 'post', (int) $request['id'], $request );
	}

	/** Creates a page proposal. */
	public function create_page_proposal( WP_REST_Request $request ) {
		return $this->submit_proposal( 'page', 0, $request );
	}

	/** Creates a page update proposal. */
	public function update_page_proposal( WP_REST_Request $request ) {
		return $this->submit_proposal( 'page', (int) $request['id'], $request );
	}

	/** Lists the calling client's own proposals. Read-only. */
	public function list_proposals( WP_REST_Request $request ) {
		$result = $this->proposals->list_for_client( $this->client_key(), (string) $request->get_param( 'status' ), (int) $request->get_param( 'page' ), (int) $request->get_param( 'per_page' ) );
		return rest_ensure_response(
			array(
				'items'      => $result['items'],
				'pagination' => array(
					'page'        => $result['page'],
					'per_page'    => $result['per_page'],
					'total_items' => $result['total'],
					'total_pages' => $result['total_pages'],
				),
			)
		);
	}

	/** Retrieves one of the calling client's own proposals. Read-only. */
	public function get_proposal( WP_REST_Request $request ) {
		return $this->proposal_response( $this->proposals->get_for_client( (int) $request['id'], $this->client_key() ) );
	}

	/** Approves a proposal from an authenticated administrator browser session. */
	public function approve_proposal( WP_REST_Request $request ) {
		return $this->proposal_response( $this->proposals->approve( (int) $request['id'], get_current_user_id() ) );
	}

	/** Rejects a proposal from an authenticated administrator browser session. */
	public function reject_proposal( WP_REST_Request $request ) {
		return $this->proposal_response( $this->proposals->reject( (int) $request['id'], get_current_user_id(), (string) $request->get_param( 'note' ) ) );
	}

	/** Creates a proposal owned by the calling client and returns the client's view of it. */
	private function submit_proposal( $post_type, $target_id, WP_REST_Request $request ) {
		$proposal = $this->proposals->create( $post_type, $target_id, $request, Khushal_Content_Bridge_MCP_Server::audit_source(), $this->client_key() );
		return $this->proposal_response( is_wp_error( $proposal ) ? $proposal : Khushal_Content_Bridge_Proposals::client_view( $proposal ), 201 );
	}

	/** Key of the authenticated client: the signed-in app, or the connection token. */
	private function client_key() {
		return Khushal_Content_Bridge_MCP_Server::is_authorized_dispatch() ? Khushal_Content_Bridge_MCP_Server::client_key() : $this->auth->client_key();
	}

	/** A client may list proposals, limited to its own by list_proposals(). */
	public function authorize_proposal_list( WP_REST_Request $request ) {
		$authorized = $this->authorize_request( $request );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		if ( '' === $this->client_key() ) {
			return new WP_Error( 'khushal_content_bridge_forbidden', __( 'You are not allowed to read proposals.', 'khushal-content-bridge' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** A client may read a proposal only if it submitted that proposal. */
	public function authorize_proposal_read( WP_REST_Request $request ) {
		$authorized = $this->authorize_proposal_list( $request );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		$proposal = $this->proposals->get_for_client( (int) $request['id'], $this->client_key() );
		return is_wp_error( $proposal ) ? $proposal : true;
	}

	/** Wraps proposal results and preserves errors. */
	private function proposal_response( $result, $status = 200 ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = rest_ensure_response( $result );
		$response->set_status( $status );
		return $response;
	}

	/** Authorizes a post proposal, respecting a logged-in user's capabilities. */
	public function authorize_post_proposal( WP_REST_Request $request ) {
		return $this->authorize_proposal_creation( $request, 'edit_posts' );
	}

	/** Authorizes a page proposal, respecting a logged-in user's capabilities. */
	public function authorize_page_proposal( WP_REST_Request $request ) {
		return $this->authorize_proposal_creation( $request, 'edit_pages' );
	}

	/**
	 * Khushal Content Bridge tokens permit untrusted clients to submit proposals only. A logged-in
	 * WordPress user must additionally hold the relevant edit capability.
	 */
	private function authorize_proposal_creation( WP_REST_Request $request, $capability ) {
		$authorized = $this->authorize_request( $request );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		if ( is_user_logged_in() && ! current_user_can( $capability ) ) {
			return new WP_Error( 'khushal_content_bridge_forbidden', __( 'You are not allowed to create this proposal.', 'khushal-content-bridge' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Approval and rejection: a logged-in administrator (cookie session) with a valid
	 * REST nonce. The Khushal Content Bridge token is deliberately NOT sufficient, so an AI client
	 * can never approve its own proposals.
	 */
	public function authorize_admin_mutation( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'khushal_content_bridge_forbidden', __( 'Only a WordPress administrator can approve or reject proposals, from the Khushal Content Bridge screen in wp-admin.', 'khushal-content-bridge' ), array( 'status' => 403 ) );
		}
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'khushal_content_bridge_invalid_nonce', __( 'A valid WordPress REST nonce is required.', 'khushal-content-bridge' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** Registers authenticated, read-only content routes. */
	private function register_content_routes() {
		$collection_args = array(
			'search'   => array(
				'description'       => __( 'Search phrase.', 'khushal-content-bridge' ),
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'page'     => array(
				'description' => __( 'Current page of the collection.', 'khushal-content-bridge' ),
				'type'        => 'integer',
				'default'     => 1,
				'minimum'     => 1,
			),
			'per_page' => array(
				'description' => __( 'Maximum items to return.', 'khushal-content-bridge' ),
				'type'        => 'integer',
				'default'     => Khushal_Content_Bridge_Content::DEFAULT_PER_PAGE,
				'minimum'     => 1,
				'maximum'     => Khushal_Content_Bridge_Content::MAX_PER_PAGE,
			),
		);

		$post_args             = $collection_args;
		$post_args['category'] = array(
			'description' => __( 'Category ID.', 'khushal-content-bridge' ),
			'type'        => 'integer',
			'minimum'     => 1,
		);

		$id_args = array(
			'id' => array(
				'description' => __( 'Content ID.', 'khushal-content-bridge' ),
				'type'        => 'integer',
				'required'    => true,
				'minimum'     => 1,
			),
		);

		$this->register_read_route( '/posts', array( $this->content, 'get_posts' ), $post_args );
		$this->register_read_route( '/posts/(?P<id>[\\d]+)', array( $this->content, 'get_post' ), $id_args );
		$this->register_read_route( '/pages', array( $this->content, 'get_pages' ), $collection_args );
		$this->register_read_route( '/pages/(?P<id>[\\d]+)', array( $this->content, 'get_page' ), $id_args );

		$category_args                        = $collection_args;
		$category_args['per_page']['default'] = 100;
		$category_args['per_page']['maximum'] = 100;
		$this->register_read_route( '/categories', array( $this->content, 'get_categories' ), $category_args );
		$this->register_read_route( '/media', array( $this->content, 'get_media' ), $collection_args );
	}

	/**
	 * Registers an authenticated read-only route.
	 *
	 * @param string   $route Route expression.
	 * @param callable $callback Route callback.
	 * @param array    $args Route parameters.
	 */
	private function register_read_route( $route, $callback, array $args ) {
		register_rest_route(
			'khushal-content-bridge/v1',
			$route,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => $callback,
				'permission_callback' => array( $this, 'authorize_request' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * Validates the Khushal Content Bridge header.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return true|WP_Error
	 */
	public function authorize_request( WP_REST_Request $request ) {
		// Tool calls from the MCP endpoint, which has already authenticated the client.
		if ( Khushal_Content_Bridge_MCP_Server::is_authorized_dispatch() ) {
			return true;
		}
		$token = $request->get_header( 'X-Khushal-Content-Bridge-Token' );
		if ( $this->auth->validate_token( $token ) ) {
			return true;
		}

		return new WP_Error(
			'khushal_content_bridge_invalid_token',
			__( 'A valid Khushal Content Bridge token is required.', 'khushal-content-bridge' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Returns safe public site metadata only.
	 *
	 * @return WP_REST_Response
	 */
	public function get_site() {
		$theme = wp_get_theme();

		return rest_ensure_response(
			array(
				'site_name'           => get_bloginfo( 'name' ),
				'site_url'            => home_url( '/' ),
				'wordpress_version'   => get_bloginfo( 'version' ),
				'php_version'         => PHP_VERSION,
				'active_theme'        => array(
					'name'    => $theme->get( 'Name' ),
					'version' => $theme->get( 'Version' ),
				),
				'timezone'            => wp_timezone_string(),
				'permalink_structure' => get_option( 'permalink_structure' ),
			)
		);
	}
}
