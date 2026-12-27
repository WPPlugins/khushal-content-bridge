<?php
/**
 * Authorization helpers.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

class Khushal_Content_Bridge_Permissions {

	/**
	 * Determines whether the current user can administer Khushal Content Bridge.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}
}
