<?php
/**
 * Removes Khushal Content Bridge data during a deliberate uninstall.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'khushal_content_bridge_token' );
delete_option( 'khushal_content_bridge_proposals_db_version' );
delete_option( 'khushal_content_bridge_oauth_db_version' );
delete_option( 'khushal_content_bridge_oauth_enabled' );

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Removing the plugin's own tables on uninstall.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'khushal_content_bridge_oauth_tokens' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'khushal_content_bridge_oauth_clients' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'khushal_content_bridge_proposal_logs' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'khushal_content_bridge_proposals' ) );
