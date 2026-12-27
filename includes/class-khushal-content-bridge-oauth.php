<?php
/**
 * OAuth 2.1 authorization server for the Khushal Content Bridge MCP endpoint.
 *
 * Lets apps such as claude.ai, Claude Desktop, ChatGPT, Cursor or VS Code connect by
 * URL: the app registers itself (RFC 7591), sends an administrator to a consent screen
 * in wp-admin, and exchanges a PKCE-protected code (S256 only) for short-lived tokens.
 * Tokens grant exactly what the Khushal Content Bridge connection token grants: reading published
 * content and submitting proposals. Approval always stays in wp-admin.
 *
 * Only keyed hashes of codes, tokens and client secrets are stored.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- OAuth clients and tokens live in Khushal Content Bridge's own tables; there is no WordPress API for them, every value is prepared, and token lookups must never be served from a cache.
class Khushal_Content_Bridge_OAuth {

	const DB_VERSION     = '1.0.0';
	const DB_OPTION      = 'khushal_content_bridge_oauth_db_version';
	const ENABLED_OPTION = 'khushal_content_bridge_oauth_enabled';
	const SCOPE          = 'khushal-content-bridge';
	const CODE_TTL       = 300;
	const ACCESS_TTL     = 3600;
	const REFRESH_TTL    = 2592000; // 30 days, renewed on every refresh.
	const MAX_CLIENTS    = 500;
	const AUTH_METHODS   = array( 'none', 'client_secret_post', 'client_secret_basic' );
	const PARAMS         = array( 'response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'scope', 'resource' );

	/* ----------------------------------------------------------------------
	 * Setup
	 * -------------------------------------------------------------------- */

	public static function clients_table() {
		global $wpdb;
		return $wpdb->prefix . 'khushal_content_bridge_oauth_clients';
	}

	public static function tokens_table() {
		global $wpdb;
		return $wpdb->prefix . 'khushal_content_bridge_oauth_tokens';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::clients_table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			client_id varchar(64) NOT NULL,
			client_name varchar(200) NOT NULL DEFAULT '',
			redirect_uris text NOT NULL,
			auth_method varchar(30) NOT NULL DEFAULT 'none',
			secret_hash char(64) NULL,
			created_at datetime NOT NULL,
			last_used_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY client_id (client_id)
		) $charset;"
		);
		dbDelta(
			'CREATE TABLE ' . self::tokens_table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_hash char(64) NOT NULL,
			token_type varchar(10) NOT NULL,
			grant_id char(32) NOT NULL,
			client_id varchar(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			data text NULL,
			revoked tinyint(1) NOT NULL DEFAULT 0,
			expires_at bigint(20) unsigned NOT NULL,
			granted_at datetime NOT NULL,
			created_at datetime NOT NULL,
			last_used_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY grant_id (grant_id),
			KEY expires_at (expires_at)
		) $charset;"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, true );
	}

	public static function maybe_upgrade() {
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/** Sign-in connections are on unless an administrator turns them off. */
	public static function is_enabled() {
		return '0' !== (string) get_option( self::ENABLED_OPTION, '1' );
	}

	/** Issuer identifier: the site address (RFC 8414). */
	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	public static function protected_resource_metadata_url() {
		return rest_url( 'khushal-content-bridge/v1/oauth/protected-resource' );
	}

	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'parse_request', array( $this, 'serve_well_known' ), 0 );
		add_filter( 'application_password_is_api_request', array( __CLASS__, 'skip_application_passwords' ) );
		add_action( 'admin_post_khushal_content_bridge_oauth_decision', array( $this, 'handle_decision' ) );
	}

	/**
	 * OAuth clients send "Authorization: Basic client:secret" to the token endpoint. Core
	 * would treat it as an Application Password and reject the request, so Khushal Content Bridge
	 * routes are excluded (they never accepted Application Passwords).
	 */
	public static function skip_application_passwords( $is_api_request ) {
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing check only.
		if ( false !== strpos( $uri, '/' . rest_get_url_prefix() . '/khushal-content-bridge/v1/' ) || 0 === strpos( $route, '/khushal-content-bridge/v1/' ) ) {
			return false;
		}
		return $is_api_request;
	}

	public function register_routes() {
		$routes = array(
			'/oauth/protected-resource' => array( 'GET', 'protected_resource_response' ),
			'/oauth/metadata'           => array( 'GET', 'metadata_response' ),
			'/oauth/jwks'               => array( 'GET', 'jwks_response' ),
			'/oauth/register'           => array( 'POST', 'register_client' ),
			'/oauth/authorize'          => array( 'GET', 'authorize_redirect' ),
			'/oauth/token'              => array( 'POST', 'token' ),
			'/oauth/revoke'             => array( 'POST', 'revoke' ),
		);
		foreach ( $routes as $route => $config ) {
			register_rest_route(
				'khushal-content-bridge/v1',
				$route,
				array(
					'methods'             => $config[0],
					'callback'            => array( $this, $config[1] ),
					// Public OAuth endpoints (RFC 6749/7591/8414/9728). Each one authenticates the client itself.
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/* ----------------------------------------------------------------------
	 * Discovery
	 * -------------------------------------------------------------------- */

	/** Protected Resource Metadata (RFC 9728). */
	public static function protected_resource_metadata() {
		return array(
			'resource'                 => Khushal_Content_Bridge_MCP_Server::url(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => array( self::SCOPE ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => 'Khushal Content Bridge – ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * Authorization Server Metadata (RFC 8414).
	 *
	 * @param bool $oidc_compatible Adds the fields OpenID discovery documents must contain.
	 *                              Sites in a subdirectory can only be discovered through
	 *                              {site}/.well-known/openid-configuration. No ID tokens are
	 *                              issued: no signing algorithms are listed and the key set is empty.
	 */
	public static function authorization_server_metadata( $oidc_compatible = false ) {
		$metadata = array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => rest_url( 'khushal-content-bridge/v1/oauth/authorize' ),
			'token_endpoint'                        => rest_url( 'khushal-content-bridge/v1/oauth/token' ),
			'registration_endpoint'                 => rest_url( 'khushal-content-bridge/v1/oauth/register' ),
			'revocation_endpoint'                   => rest_url( 'khushal-content-bridge/v1/oauth/revoke' ),
			'scopes_supported'                      => array( self::SCOPE ),
			'response_types_supported'              => array( 'code' ),
			'response_modes_supported'              => array( 'query' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_methods_supported' => self::AUTH_METHODS,
			'revocation_endpoint_auth_methods_supported' => self::AUTH_METHODS,
			'code_challenge_methods_supported'      => array( 'S256' ),
			'authorization_response_iss_parameter_supported' => true,
			'service_documentation'                 => admin_url( 'admin.php?page=khushal-content-bridge&tab=guide' ),
		);
		if ( $oidc_compatible ) {
			$metadata['jwks_uri']                              = rest_url( 'khushal-content-bridge/v1/oauth/jwks' );
			$metadata['subject_types_supported']               = array( 'public' );
			$metadata['id_token_signing_alg_values_supported'] = array();
		}
		return $metadata;
	}

	public function protected_resource_response() {
		return $this->discovery_response( self::protected_resource_metadata() );
	}

	public function metadata_response() {
		return $this->discovery_response( self::authorization_server_metadata() );
	}

	public function jwks_response() {
		return $this->discovery_response( array( 'keys' => array() ) );
	}

	private function discovery_response( array $data ) {
		if ( ! self::is_enabled() ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}

	/**
	 * Serves the well-known discovery documents at the site root, where clients look first.
	 *
	 * @param WP $wp Current request.
	 */
	public function serve_well_known( $wp ) {
		$path = trim( (string) $wp->request, '/' );
		if ( 0 !== strpos( $path, '.well-known/' ) || ! self::is_enabled() ) {
			return;
		}
		if ( '.well-known/oauth-protected-resource' === $path || 0 === strpos( $path, '.well-known/oauth-protected-resource/' ) ) {
			$data = self::protected_resource_metadata();
		} elseif ( '.well-known/oauth-authorization-server' === $path ) {
			$data = self::authorization_server_metadata();
		} elseif ( '.well-known/openid-configuration' === $path ) {
			$data = self::authorization_server_metadata( true );
		} else {
			return;
		}
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Cache-Control: public, max-age=300' );
		wp_send_json( $data, 200 );
	}

	/* ----------------------------------------------------------------------
	 * Dynamic client registration (RFC 7591)
	 * -------------------------------------------------------------------- */

	public function register_client( WP_REST_Request $request ) {
		if ( ! self::is_enabled() ) {
			return $this->oauth_error( 'access_denied', __( 'Sign-in connections are turned off on this site.', 'khushal-content-bridge' ), 403 );
		}
		if ( $this->over_limit( 'register', 60 ) ) {
			return $this->oauth_error( 'invalid_request', __( 'Too many registrations. Try again later.', 'khushal-content-bridge' ), 429 );
		}
		$this->hit( 'register', HOUR_IN_SECONDS );

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}

		$uris = isset( $body['redirect_uris'] ) ? $body['redirect_uris'] : null;
		if ( ! is_array( $uris ) || ! $uris || count( $uris ) > 10 ) {
			return $this->oauth_error( 'invalid_redirect_uri', __( 'Provide between 1 and 10 redirect_uris.', 'khushal-content-bridge' ) );
		}
		$uris = array_values( $uris );
		foreach ( $uris as $index => $uri ) {
			$uris[ $index ] = self::sanitize_redirect_uri( $uri );
			if ( '' === $uris[ $index ] ) {
				return $this->oauth_error( 'invalid_redirect_uri', __( 'Redirect URIs must use https, a loopback http address, or an app-specific scheme.', 'khushal-content-bridge' ) );
			}
		}

		$method = isset( $body['token_endpoint_auth_method'] ) ? (string) $body['token_endpoint_auth_method'] : 'client_secret_basic';
		if ( ! in_array( $method, self::AUTH_METHODS, true ) ) {
			return $this->oauth_error( 'invalid_client_metadata', __( 'Unsupported token_endpoint_auth_method.', 'khushal-content-bridge' ) );
		}
		if ( isset( $body['grant_types'] ) && ( ! is_array( $body['grant_types'] ) || ! in_array( 'authorization_code', $body['grant_types'], true ) || array_diff( $body['grant_types'], array( 'authorization_code', 'refresh_token' ) ) ) ) {
			return $this->oauth_error( 'invalid_client_metadata', __( 'Only the authorization_code and refresh_token grant types are supported.', 'khushal-content-bridge' ) );
		}
		if ( isset( $body['response_types'] ) && ( ! is_array( $body['response_types'] ) || array( 'code' ) !== array_values( $body['response_types'] ) ) ) {
			return $this->oauth_error( 'invalid_client_metadata', __( 'Only the "code" response type is supported.', 'khushal-content-bridge' ) );
		}

		$name = isset( $body['client_name'] ) && is_string( $body['client_name'] ) ? sanitize_text_field( $body['client_name'] ) : '';
		$name = '' !== $name ? mb_substr( $name, 0, 100 ) : __( 'Unnamed app', 'khushal-content-bridge' );

		global $wpdb;
		$this->prune_clients();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; table name is not user input.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::clients_table() ) );
		if ( $count >= self::MAX_CLIENTS ) {
			return $this->oauth_error( 'invalid_request', __( 'This site has too many registered apps. An administrator can remove unused ones.', 'khushal-content-bridge' ), 429 );
		}

		$client_id = 'khushal_content_bridge_c_' . bin2hex( random_bytes( 16 ) );
		$secret    = 'none' === $method ? '' : bin2hex( random_bytes( 32 ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->insert(
			self::clients_table(),
			array(
				'client_id'     => $client_id,
				'client_name'   => $name,
				'redirect_uris' => wp_json_encode( $uris ),
				'auth_method'   => $method,
				'secret_hash'   => '' === $secret ? null : self::hash( $secret ),
				'created_at'    => current_time( 'mysql', true ),
			)
		);

		$response = array(
			'client_id'                  => $client_id,
			'client_id_issued_at'        => time(),
			'client_name'                => $name,
			'redirect_uris'              => $uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $method,
			'scope'                      => self::SCOPE,
		);
		if ( '' !== $secret ) {
			$response['client_secret']            = $secret;
			$response['client_secret_expires_at'] = 0;
		}
		return $this->no_store( new WP_REST_Response( $response, 201 ) );
	}

	/**
	 * Allowed redirect URIs: https; http only on loopback (RFC 8252); app-specific schemes
	 * for desktop apps, except schemes that can run code or read files.
	 */
	public static function valid_redirect_uri( $uri ) {
		if ( ! is_string( $uri ) || '' === $uri || strlen( $uri ) > 2000 || preg_match( '/[\s<>"\'`\\\\]/', $uri ) ) {
			return false;
		}
		$parts = wp_parse_url( $uri );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' === $scheme ) {
			return ! empty( $parts['host'] );
		}
		if ( 'http' === $scheme ) {
			return ! empty( $parts['host'] ) && self::is_loopback( $parts['host'] );
		}
		if ( in_array( $scheme, array( 'javascript', 'data', 'vbscript', 'file', 'blob', 'about', 'filesystem', 'ftp', 'ws', 'wss', 'mailto', 'tel', 'sms' ), true ) ) {
			return false;
		}
		return (bool) preg_match( '/^[a-z][a-z0-9+.\-]{1,63}$/', $scheme );
	}

	/**
	 * Sanitizes a redirect URI. Desktop apps register their own schemes, so the scheme is
	 * validated first and then allowed explicitly.
	 *
	 * @param mixed $uri Redirect URI.
	 * @return string Empty when the URI is not allowed.
	 */
	private static function sanitize_redirect_uri( $uri ) {
		if ( ! self::valid_redirect_uri( $uri ) ) {
			return '';
		}
		return sanitize_url( $uri, array( strtolower( (string) wp_parse_url( $uri, PHP_URL_SCHEME ) ) ) );
	}

	private static function is_loopback( $host ) {
		return in_array( strtolower( trim( $host, '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	/** Exact match; for loopback redirects any port is accepted (RFC 8252, section 7.3). */
	private static function redirect_matches( $registered, $requested ) {
		if ( $registered === $requested ) {
			return true;
		}
		$a = wp_parse_url( $registered );
		$b = wp_parse_url( $requested );
		if ( ! is_array( $a ) || ! is_array( $b ) || empty( $a['host'] ) || empty( $b['host'] ) || 'http' !== strtolower( (string) ( $a['scheme'] ?? '' ) ) || 'http' !== strtolower( (string) ( $b['scheme'] ?? '' ) ) || ! self::is_loopback( $a['host'] ) ) {
			return false;
		}
		unset( $a['port'], $b['port'] );
		return $a == $b; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Array comparison of URL parts.
	}

	/** Removes registrations that never completed a sign-in within a day. */
	private function prune_clients() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_used_at IS NULL AND created_at < %s', self::clients_table(), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	}

	private function get_client( $client_id ) {
		global $wpdb;
		if ( ! is_string( $client_id ) || ! preg_match( '/^khushal_content_bridge_c_[a-f0-9]{32}$/', $client_id ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE client_id = %s', self::clients_table(), $client_id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['redirect_uris'] = json_decode( (string) $row['redirect_uris'], true );
		if ( ! is_array( $row['redirect_uris'] ) ) {
			$row['redirect_uris'] = array();
		}
		return $row;
	}

	/* ----------------------------------------------------------------------
	 * Authorization (consent in wp-admin)
	 * -------------------------------------------------------------------- */

	/** Public authorization endpoint: forwards the request to the wp-admin consent screen. */
	public function authorize_redirect( WP_REST_Request $request ) {
		$target = add_query_arg( self::encode( self::sanitize_params( $request->get_query_params() ) ), self::consent_url() );
		$response = new WP_REST_Response( null, 302 );
		$response->header( 'Location', $target );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	public static function consent_url() {
		return admin_url( 'admin.php?page=khushal-content-bridge-authorize' );
	}

	/**
	 * Keeps only known OAuth parameters and sanitizes each one for its own format.
	 *
	 * @param array $source Unslashed request parameters.
	 * @return array<string, string> Sanitized parameters. Empty values are left out.
	 */
	private static function sanitize_params( array $source ) {
		$params = array();
		foreach ( self::PARAMS as $key ) {
			if ( isset( $source[ $key ] ) && is_string( $source[ $key ] ) ) {
				$params[ $key ] = self::sanitize_param( $key, $source[ $key ] );
			}
		}
		return array_filter( $params, 'strlen' );
	}

	/**
	 * Sanitizes one OAuth parameter with the strictest rule its specification allows.
	 *
	 * @param string $key   Parameter name from self::PARAMS.
	 * @param string $value Unslashed value.
	 * @return string Empty when the value is not usable.
	 */
	private static function sanitize_param( $key, $value ) {
		if ( strlen( $value ) > 2000 ) {
			return '';
		}
		switch ( $key ) {
			case 'client_id':
			case 'response_type':
				return sanitize_key( $value );
			case 'redirect_uri':
				return self::sanitize_redirect_uri( $value );
			case 'resource':
				return sanitize_url( $value, array( 'http', 'https' ) );
			case 'scope':
				// The only scope there is; anything else the app asks for is dropped.
				return in_array( self::SCOPE, explode( ' ', sanitize_text_field( $value ) ), true ) ? self::SCOPE : '';
			case 'code_challenge':
				return (string) preg_replace( '/[^A-Za-z0-9._~-]/', '', $value );
			case 'state':
				// Opaque value that must go back to the app unchanged: printable ASCII only (RFC 6749, appendix A.5).
				return (string) preg_replace( '/[^\x20-\x7E]/', '', $value );
			default:
				return sanitize_text_field( $value );
		}
	}

	/** OAuth parameters of the consent screen URL. Display only: the decision form is nonce-protected. */
	private static function consent_params() {
		$params = array();
		foreach ( self::PARAMS as $key ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- An app sends the administrator here, so there is no nonce; nothing is changed.
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
				$params[ $key ] = self::sanitize_param( $key, wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_param() sanitizes per parameter.
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}
		return array_filter( $params, 'strlen' );
	}

	/** OAuth parameters of the Allow / Deny form. Call only after the nonce check. */
	private static function decision_params() {
		$params = array();
		foreach ( self::PARAMS as $key ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle_decision() verifies the nonce before calling this.
			if ( isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ) {
				$params[ $key ] = self::sanitize_param( $key, wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_param() sanitizes per parameter.
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
		}
		return array_filter( $params, 'strlen' );
	}

	private static function encode( array $params ) {
		return array_map( 'rawurlencode', $params );
	}

	/**
	 * Validates an authorization request.
	 *
	 * @return array|WP_Error Error data has "redirect" (URL) when the client may be told via redirect.
	 */
	public function validate_authorization_request( array $p ) {
		if ( ! self::is_enabled() ) {
			return new WP_Error( 'disabled', __( 'Sign-in connections are turned off on this site. An administrator can turn them on in Khushal Content Bridge → Dashboard.', 'khushal-content-bridge' ) );
		}
		$client = $this->get_client( isset( $p['client_id'] ) ? $p['client_id'] : '' );
		if ( ! $client ) {
			return new WP_Error( 'invalid_client', __( 'This app is not registered with this site. Start the connection again from the app.', 'khushal-content-bridge' ) );
		}

		$redirect = isset( $p['redirect_uri'] ) ? $p['redirect_uri'] : '';
		if ( '' === $redirect && 1 === count( $client['redirect_uris'] ) ) {
			$redirect = $client['redirect_uris'][0];
		}
		$matched = false;
		foreach ( $client['redirect_uris'] as $registered ) {
			if ( self::redirect_matches( $registered, $redirect ) ) {
				$matched = true;
				break;
			}
		}
		if ( ! $matched ) {
			return new WP_Error( 'invalid_redirect_uri', __( 'The app sent an unregistered return address. For your safety the connection was stopped.', 'khushal-content-bridge' ) );
		}

		$state = isset( $p['state'] ) ? $p['state'] : null;
		$fail  = function ( $code, $description ) use ( $redirect, $state ) {
			return new WP_Error( $code, $description, array( 'redirect' => self::error_redirect( $redirect, $code, $description, $state ) ) );
		};

		if ( ! isset( $p['response_type'] ) || 'code' !== $p['response_type'] ) {
			return $fail( 'unsupported_response_type', 'Only response_type=code is supported.' );
		}
		if ( empty( $p['code_challenge'] ) || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $p['code_challenge'] ) || ! isset( $p['code_challenge_method'] ) || 'S256' !== $p['code_challenge_method'] ) {
			return $fail( 'invalid_request', 'PKCE with code_challenge_method=S256 is required.' );
		}
		if ( ! empty( $p['resource'] ) && ! self::resource_matches( $p['resource'] ) ) {
			return $fail( 'invalid_target', 'Unknown resource.' );
		}

		return array(
			'client'         => $client,
			'redirect_uri'   => $redirect,
			'state'          => $state,
			'code_challenge' => $p['code_challenge'],
		);
	}

	private static function resource_matches( $resource ) {
		$normalize = static function ( $url ) {
			return strtolower( untrailingslashit( preg_replace( '/[?#].*$/', '', (string) $url ) ) );
		};
		return $normalize( $resource ) === $normalize( Khushal_Content_Bridge_MCP_Server::url() );
	}

	private static function error_redirect( $redirect_uri, $code, $description, $state ) {
		$args = array(
			'error'             => $code,
			'error_description' => $description,
			'iss'               => self::issuer(),
		);
		if ( null !== $state && '' !== $state ) {
			$args['state'] = $state;
		}
		return add_query_arg( self::encode( $args ), $redirect_uri );
	}

	/** Runs before the consent screen is printed: sends redirectable errors back to the app. */
	public function load_consent_page() {
		$GLOBALS['title'] = __( 'Connect an app to Khushal Content Bridge', 'khushal-content-bridge' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Title for a page that has no menu entry.
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			return;
		}
		$check = $this->validate_authorization_request( self::consent_params() );
		if ( is_wp_error( $check ) ) {
			$data = $check->get_error_data();
			if ( is_array( $data ) && ! empty( $data['redirect'] ) ) {
				wp_redirect( $data['redirect'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirect URI was matched against the app's registered URIs.
				exit;
			}
		}
	}

	public function render_consent_page() {
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			wp_die( esc_html__( 'Only an administrator can connect apps to Khushal Content Bridge.', 'khushal-content-bridge' ), 403 );
		}
		$params = self::consent_params();
		$check  = $this->validate_authorization_request( $params );
		$user   = wp_get_current_user();
		require KHUSHAL_CONTENT_BRIDGE_PATH . 'admin/views/authorize.php';
	}

	/** Handles the Allow / Deny form. */
	public function handle_decision() {
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			wp_die( esc_html__( 'Only an administrator can connect apps to Khushal Content Bridge.', 'khushal-content-bridge' ), 403 );
		}
		check_admin_referer( 'khushal_content_bridge_oauth_decision', 'khushal_content_bridge_oauth_nonce' );

		$params = self::decision_params();
		$check  = $this->validate_authorization_request( $params );
		if ( is_wp_error( $check ) ) {
			$data = $check->get_error_data();
			if ( is_array( $data ) && ! empty( $data['redirect'] ) ) {
				wp_redirect( $data['redirect'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Registered redirect URI.
				exit;
			}
			wp_die( esc_html( $check->get_error_message() ), 400 );
		}

		$allow = isset( $_POST['khushal_content_bridge_decision'] ) && 'allow' === sanitize_key( wp_unslash( $_POST['khushal_content_bridge_decision'] ) );
		$url   = $allow
			? $this->issue_code( $check, get_current_user_id() )
			: self::error_redirect( $check['redirect_uri'], 'access_denied', 'The administrator denied access.', $check['state'] );
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Registered redirect URI.
		exit;
	}

	/**
	 * Creates a single-use authorization code and returns the redirect URL carrying it.
	 *
	 * @param array $request Validated request from validate_authorization_request().
	 * @param int   $user_id Approving administrator.
	 */
	public function issue_code( array $request, $user_id ) {
		$code     = 'khushal_content_bridge_ac_' . bin2hex( random_bytes( 32 ) );
		$grant_id = bin2hex( random_bytes( 16 ) );
		$this->store_token(
			$code,
			'code',
			$grant_id,
			$request['client']['client_id'],
			$user_id,
			self::CODE_TTL,
			current_time( 'mysql', true ),
			array(
				'redirect_uri'   => $request['redirect_uri'],
				'code_challenge' => $request['code_challenge'],
			)
		);
		$args = array(
			'code' => $code,
			'iss'  => self::issuer(),
		);
		if ( null !== $request['state'] && '' !== $request['state'] ) {
			$args['state'] = $request['state'];
		}
		return add_query_arg( self::encode( $args ), $request['redirect_uri'] );
	}

	/* ----------------------------------------------------------------------
	 * Token endpoint
	 * -------------------------------------------------------------------- */

	public function token( WP_REST_Request $request ) {
		if ( ! self::is_enabled() ) {
			return $this->oauth_error( 'access_denied', __( 'Sign-in connections are turned off on this site.', 'khushal-content-bridge' ), 403 );
		}
		if ( $this->over_limit( 'token', 30 ) ) {
			return $this->oauth_error( 'invalid_request', __( 'Too many failed attempts. Try again later.', 'khushal-content-bridge' ), 429 );
		}
		$p = $request->get_body_params();
		if ( ! $p ) {
			$json = $request->get_json_params();
			$p    = is_array( $json ) ? $json : array();
		}

		$client = $this->authenticate_client( $request, $p );
		if ( is_wp_error( $client ) ) {
			$this->hit( 'token', 10 * MINUTE_IN_SECONDS );
			return $this->oauth_error( 'invalid_client', $client->get_error_message(), 401 );
		}

		$grant_type = isset( $p['grant_type'] ) ? (string) $p['grant_type'] : '';
		if ( 'authorization_code' === $grant_type ) {
			$result = $this->exchange_code( $client, $p );
		} elseif ( 'refresh_token' === $grant_type ) {
			$result = $this->exchange_refresh_token( $client, $p );
		} else {
			return $this->oauth_error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
		}

		if ( is_wp_error( $result ) ) {
			$this->hit( 'token', 10 * MINUTE_IN_SECONDS );
			return $this->oauth_error( $result->get_error_code(), $result->get_error_message() );
		}
		$this->touch_client( $client['client_id'] );
		return $this->no_store( new WP_REST_Response( $result, 200 ) );
	}

	/** Client authentication: none (public, PKCE), client_secret_post or client_secret_basic. */
	private function authenticate_client( WP_REST_Request $request, array $p ) {
		$client_id = isset( $p['client_id'] ) ? (string) $p['client_id'] : '';
		$secret    = isset( $p['client_secret'] ) ? (string) $p['client_secret'] : '';
		$header    = (string) $request->get_header( 'authorization' );
		if ( preg_match( '/^Basic\s+([A-Za-z0-9+\/=]+)$/i', trim( $header ), $m ) ) {
			$decoded = base64_decode( $m[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic client authentication (RFC 6749, 2.3.1).
			if ( false !== $decoded && false !== strpos( $decoded, ':' ) ) {
				list( $basic_id, $basic_secret ) = explode( ':', $decoded, 2 );
				$client_id = rawurldecode( $basic_id );
				$secret    = rawurldecode( $basic_secret );
			}
		}

		$client = $this->get_client( $client_id );
		if ( ! $client ) {
			return new WP_Error( 'invalid_client', 'Unknown client.' );
		}
		if ( 'none' !== $client['auth_method'] ) {
			if ( '' === $secret || empty( $client['secret_hash'] ) || ! hash_equals( $client['secret_hash'], self::hash( $secret ) ) ) {
				return new WP_Error( 'invalid_client', 'Client authentication failed.' );
			}
		}
		return $client;
	}

	private function exchange_code( array $client, array $p ) {
		$code     = isset( $p['code'] ) ? (string) $p['code'] : '';
		$verifier = isset( $p['code_verifier'] ) ? (string) $p['code_verifier'] : '';
		$row      = $this->find_token( $code, 'code' );
		if ( ! $row || $row['client_id'] !== $client['client_id'] ) {
			return new WP_Error( 'invalid_grant', 'Invalid authorization code.' );
		}
		if ( (int) $row['revoked'] ) {
			// A code used twice may have been intercepted: revoke everything it issued.
			$this->revoke_grant( $row['grant_id'] );
			return new WP_Error( 'invalid_grant', 'Authorization code already used.' );
		}
		$valid = $this->check_code( $row, $p, $verifier );
		if ( is_wp_error( $valid ) ) {
			// A failed attempt also uses up the code.
			$this->claim_token( (int) $row['id'] );
			return $valid;
		}
		return $this->redeem( $row, 'Authorization code already used.' );
	}

	/** Checks an unused authorization code against the request. Returns true or a WP_Error. */
	private function check_code( array $row, array $p, $verifier ) {
		if ( (int) $row['expires_at'] < time() ) {
			return new WP_Error( 'invalid_grant', 'Authorization code expired.' );
		}

		$data = json_decode( (string) $row['data'], true );
		if ( ! is_array( $data ) || empty( $data['code_challenge'] ) ) {
			return new WP_Error( 'invalid_grant', 'Invalid authorization code.' );
		}
		if ( isset( $p['redirect_uri'] ) && ! self::redirect_matches( (string) $data['redirect_uri'], self::sanitize_redirect_uri( $p['redirect_uri'] ) ) ) {
			return new WP_Error( 'invalid_grant', 'redirect_uri does not match.' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier ) || ! hash_equals( (string) $data['code_challenge'], self::pkce_challenge( $verifier ) ) ) {
			return new WP_Error( 'invalid_grant', 'PKCE verification failed.' );
		}
		if ( ! self::user_may_connect( (int) $row['user_id'] ) ) {
			return new WP_Error( 'invalid_grant', 'The approving user can no longer connect apps.' );
		}
		return true;
	}

	private function exchange_refresh_token( array $client, array $p ) {
		$row = $this->find_token( isset( $p['refresh_token'] ) ? (string) $p['refresh_token'] : '', 'refresh' );
		if ( ! $row || $row['client_id'] !== $client['client_id'] ) {
			return new WP_Error( 'invalid_grant', 'Invalid refresh token.' );
		}
		if ( (int) $row['revoked'] ) {
			// Reuse of a rotated refresh token: treat the whole connection as compromised.
			$this->revoke_grant( $row['grant_id'] );
			return new WP_Error( 'invalid_grant', 'Refresh token was already used or revoked.' );
		}
		if ( (int) $row['expires_at'] < time() || ! self::user_may_connect( (int) $row['user_id'] ) ) {
			return new WP_Error( 'invalid_grant', 'Refresh token expired.' );
		}
		return $this->redeem( $row, 'Refresh token was already used or revoked.' );
	}

	/**
	 * Exchanges a single-use code or refresh token for new tokens. Of several simultaneous
	 * requests, only the one that claims the credential gets tokens.
	 *
	 * The new tokens are stored before the claim on purpose: a request that loses the claim then
	 * always finds the winner's tokens when it revokes the grant, so none can outlive the revocation.
	 *
	 * @param array  $row           Token row of the code or refresh token.
	 * @param string $reuse_message Error for a credential that was already used.
	 * @return array|WP_Error Token response.
	 */
	private function redeem( array $row, $reuse_message ) {
		$tokens = $this->issue_tokens( $row['client_id'], (int) $row['user_id'], $row['grant_id'], $row['granted_at'] );
		if ( ! $this->claim_token( (int) $row['id'] ) ) {
			$this->revoke_grant( $row['grant_id'] );
			return new WP_Error( 'invalid_grant', $reuse_message );
		}
		return $tokens;
	}

	public static function pkce_challenge( $verifier ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 (RFC 7636) requires base64url.
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	private static function user_may_connect( $user_id ) {
		return $user_id > 0 && user_can( $user_id, 'manage_options' );
	}

	private function issue_tokens( $client_id, $user_id, $grant_id, $granted_at ) {
		$access  = 'khushal_content_bridge_at_' . bin2hex( random_bytes( 32 ) );
		$refresh = 'khushal_content_bridge_rt_' . bin2hex( random_bytes( 32 ) );
		$this->store_token( $access, 'access', $grant_id, $client_id, $user_id, self::ACCESS_TTL, $granted_at );
		$this->store_token( $refresh, 'refresh', $grant_id, $client_id, $user_id, self::REFRESH_TTL, $granted_at );
		$this->delete_expired();
		return array(
			'access_token'  => $access,
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TTL,
			'refresh_token' => $refresh,
			'scope'         => self::SCOPE,
		);
	}

	/* ----------------------------------------------------------------------
	 * Revocation (RFC 7009) and validation
	 * -------------------------------------------------------------------- */

	public function revoke( WP_REST_Request $request ) {
		$p      = $request->get_body_params();
		$client = $this->authenticate_client( $request, is_array( $p ) ? $p : array() );
		if ( is_wp_error( $client ) ) {
			return $this->oauth_error( 'invalid_client', $client->get_error_message(), 401 );
		}
		$token = isset( $p['token'] ) ? (string) $p['token'] : '';
		foreach ( array( 'access', 'refresh' ) as $type ) {
			$row = $this->find_token( $token, $type );
			if ( $row && $row['client_id'] === $client['client_id'] ) {
				$this->revoke_grant( $row['grant_id'] );
			}
		}
		return $this->no_store( new WP_REST_Response( new stdClass(), 200 ) );
	}

	/**
	 * Validates an OAuth access token for the MCP endpoint.
	 *
	 * @param string $token Bearer token.
	 * @return array|false Token row.
	 */
	public function validate_access_token( $token ) {
		if ( ! self::is_enabled() || ! is_string( $token ) || 0 !== strpos( $token, 'khushal_content_bridge_at_' ) ) {
			return false;
		}
		$row = $this->find_token( $token, 'access' );
		if ( ! $row || (int) $row['revoked'] || (int) $row['expires_at'] < time() || ! self::user_may_connect( (int) $row['user_id'] ) || ! $this->get_client( $row['client_id'] ) ) {
			return false;
		}
		if ( empty( $row['last_used_at'] ) || strtotime( $row['last_used_at'] . ' UTC' ) < time() - 5 * MINUTE_IN_SECONDS ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
			$wpdb->update( self::tokens_table(), array( 'last_used_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $row['id'] ) );
		}
		return $row;
	}

	/* ----------------------------------------------------------------------
	 * Connected apps (admin)
	 * -------------------------------------------------------------------- */

	/** Active connections, one row per sign-in. */
	public function list_connections() {
		global $wpdb;
		$tokens  = self::tokens_table();
		$clients = self::clients_table();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.grant_id, t.client_id, t.user_id, MIN(t.granted_at) AS granted_at, MAX(t.last_used_at) AS last_used_at, c.client_name, c.redirect_uris
				FROM %i t LEFT JOIN %i c ON c.client_id = t.client_id
				WHERE t.token_type IN ('access', 'refresh')
				AND t.grant_id IN ( SELECT grant_id FROM %i WHERE token_type = 'refresh' AND revoked = 0 AND expires_at > %d )
				GROUP BY t.grant_id, t.client_id, t.user_id, c.client_name, c.redirect_uris
				ORDER BY granted_at DESC LIMIT 100",
				$tokens,
				$clients,
				$tokens,
				time()
			),
			ARRAY_A
		);
	}

	public function revoke_grant( $grant_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		return $wpdb->update( self::tokens_table(), array( 'revoked' => 1 ), array( 'grant_id' => (string) $grant_id ) );
	}

	public function revoke_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		return $wpdb->query( $wpdb->prepare( 'UPDATE %i SET revoked = 1 WHERE revoked = 0', self::tokens_table() ) );
	}

	/* ----------------------------------------------------------------------
	 * Storage helpers
	 * -------------------------------------------------------------------- */

	private static function hash( $value ) {
		return hash_hmac( 'sha256', (string) $value, wp_salt( 'khushal_content_bridge_oauth' ) );
	}

	private function store_token( $token, $type, $grant_id, $client_id, $user_id, $ttl, $granted_at, array $data = array() ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->insert(
			self::tokens_table(),
			array(
				'token_hash' => self::hash( $token ),
				'token_type' => $type,
				'grant_id'   => $grant_id,
				'client_id'  => $client_id,
				'user_id'    => (int) $user_id,
				'data'       => $data ? wp_json_encode( $data ) : null,
				'expires_at' => time() + (int) $ttl,
				'granted_at' => $granted_at,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}

	private function find_token( $token, $type ) {
		global $wpdb;
		$prefix = array(
			'code'    => 'khushal_content_bridge_ac_',
			'access'  => 'khushal_content_bridge_at_',
			'refresh' => 'khushal_content_bridge_rt_',
		);
		if ( ! is_string( $token ) || ! preg_match( '/^' . $prefix[ $type ] . '[a-f0-9]{64}$/', $token ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s AND token_type = %s', self::tokens_table(), self::hash( $token ), $type ), ARRAY_A );
		return $row ? $row : null;
	}

	/** Marks an unused credential as used in one atomic step. True only for the request that did it. */
	private function claim_token( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET revoked = 1 WHERE id = %d AND revoked = 0', self::tokens_table(), $id ) );
	}

	private function touch_client( $client_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->update( self::clients_table(), array( 'last_used_at' => current_time( 'mysql', true ) ), array( 'client_id' => $client_id ) );
	}

	/** Expired rows are kept one extra day so reuse of a rotated token is still detected. */
	private function delete_expired() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at < %d', self::tokens_table(), time() - DAY_IN_SECONDS ) );
	}

	/* ----------------------------------------------------------------------
	 * Responses and rate limits
	 * -------------------------------------------------------------------- */

	private function oauth_error( $code, $description, $status = 400 ) {
		return $this->no_store(
			new WP_REST_Response(
				array(
					'error'             => $code,
					'error_description' => $description,
				),
				$status
			)
		);
	}

	private function no_store( WP_REST_Response $response ) {
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	private function limit_key( $bucket ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'khushal_content_bridge_rl_' . $bucket . '_' . substr( self::hash( $ip ), 0, 24 );
	}

	private function over_limit( $bucket, $limit ) {
		return (int) get_transient( $this->limit_key( $bucket ) ) >= $limit;
	}

	private function hit( $bucket, $window ) {
		$key = $this->limit_key( $bucket );
		set_transient( $key, (int) get_transient( $key ) + 1, $window );
	}
}
