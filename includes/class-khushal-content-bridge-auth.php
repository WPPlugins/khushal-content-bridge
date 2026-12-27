<?php
/**
 * Token authentication service.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

class Khushal_Content_Bridge_Auth {

	const OPTION_NAME = 'khushal_content_bridge_token';

	/**
	 * Generates a new token, persisting only its keyed hash.
	 *
	 * @return string Raw token. This value must be displayed once and never persisted or logged.
	 * @throws Exception When secure entropy is unavailable.
	 */
	public function generate_token() {
		$token = bin2hex( random_bytes( 32 ) );

		update_option(
			self::OPTION_NAME,
			array(
				'hash'       => $this->hash_token( $token ),
				'created_at' => time(),
			),
			false
		);

		return $token;
	}

	/**
	 * Revokes the current token.
	 *
	 * @return bool
	 */
	public function revoke_token() {
		return delete_option( self::OPTION_NAME );
	}

	/**
	 * Determines whether a token is configured.
	 *
	 * @return bool
	 */
	public function has_token() {
		$token = get_option( self::OPTION_NAME, array() );
		return is_array( $token ) && ! empty( $token['hash'] ) && is_string( $token['hash'] );
	}

	/**
	 * Validates a raw token with a timing-safe comparison.
	 *
	 * @param mixed $token Raw token received from an API client.
	 * @return bool
	 */
	public function validate_token( $token ) {
		$stored = get_option( self::OPTION_NAME, array() );

		if ( ! is_string( $token ) || ! is_array( $stored ) || empty( $stored['hash'] ) || ! is_string( $stored['hash'] ) ) {
			return false;
		}

		$token = trim( $token );
		if ( 64 !== strlen( $token ) || ! ctype_xdigit( $token ) ) {
			return false;
		}

		return hash_equals( $stored['hash'], $this->hash_token( $token ) );
	}

	/**
	 * Identifies the client behind the current connection token. A new token is a new client.
	 *
	 * @return string Empty when no token is configured.
	 */
	public function client_key() {
		$stored = get_option( self::OPTION_NAME, array() );
		return $this->has_token() ? 'token:' . substr( $stored['hash'], 0, 32 ) : '';
	}

	/**
	 * Creates a non-reversible keyed token hash.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	private function hash_token( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'khushal_content_bridge_token' ) );
	}
}
