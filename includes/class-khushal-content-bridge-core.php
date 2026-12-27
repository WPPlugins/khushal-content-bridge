<?php
/**
 * Plugin bootstrap and lifecycle.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

class Khushal_Content_Bridge_Core {

	/** @var Khushal_Content_Bridge_Core|null */
	private static $instance = null;
	/** @var Khushal_Content_Bridge_Auth */
	private $auth;
	/** @var Khushal_Content_Bridge_OAuth */
	private $oauth;

	/** @return Khushal_Content_Bridge_Core */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->auth  = new Khushal_Content_Bridge_Auth();
		$this->oauth = new Khushal_Content_Bridge_OAuth();
		$this->oauth->hooks();
		add_action( 'plugins_loaded', array( 'Khushal_Content_Bridge_Proposals', 'maybe_upgrade' ) );
		add_action( 'plugins_loaded', array( 'Khushal_Content_Bridge_OAuth', 'maybe_upgrade' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_api' ) );
		if ( is_admin() ) {
			new Khushal_Content_Bridge_Admin( $this->auth, $this->oauth );
		}
	}

	public function register_rest_api() {
		$api = new Khushal_Content_Bridge_REST_API( $this->auth );
		$api->register_routes();
		$mcp = new Khushal_Content_Bridge_MCP_Server( $this->auth, $this->oauth );
		$mcp->register_routes();
	}

	public static function activate() {
		if ( version_compare( PHP_VERSION, '8.0', '<' ) || version_compare( get_bloginfo( 'version' ), '6.4', '<' ) ) {
			deactivate_plugins( KHUSHAL_CONTENT_BRIDGE_BASENAME );
			wp_die( esc_html__( 'Khushal Content Bridge requires WordPress 6.4+ and PHP 8.0+.', 'khushal-content-bridge' ) );
		}
		Khushal_Content_Bridge_Proposals::install();
		Khushal_Content_Bridge_OAuth::install();
	}

	public static function deactivate() {
		// Intentionally retains the token hash; deactivation must not revoke an integration unexpectedly.
	}
}
