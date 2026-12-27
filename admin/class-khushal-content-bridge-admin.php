<?php
/**
 * Admin dashboard and proposal review.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

class Khushal_Content_Bridge_Admin {

	/** @var Khushal_Content_Bridge_Auth */
	private $auth;
	/** @var string */
	private $page_hook = '';
	/** @var string */
	private $new_token = '';
	/** @var Khushal_Content_Bridge_Proposals */
	private $proposals;
	/** @var Khushal_Content_Bridge_OAuth */
	private $oauth;
	/** @var string */
	private $consent_hook = '';

	public function __construct( Khushal_Content_Bridge_Auth $auth, Khushal_Content_Bridge_OAuth $oauth ) {
		$this->auth      = $auth;
		$this->oauth     = $oauth;
		$this->proposals = new Khushal_Content_Bridge_Proposals();
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_filter( 'plugin_action_links_' . KHUSHAL_CONTENT_BRIDGE_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/** Adds Dashboard and How to use links on the Plugins screen. */
	public function plugin_action_links( $links ) {
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			return $links;
		}
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=khushal-content-bridge' ) ) . '">' . esc_html__( 'Dashboard', 'khushal-content-bridge' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=khushal-content-bridge&tab=guide' ) ) . '">' . esc_html__( 'How to use', 'khushal-content-bridge' ) . '</a>'
		);
		return $links;
	}

	public function register_menu() {
		$pending = $this->proposals->count_pending();
		$label   = __( 'Khushal Content Bridge', 'khushal-content-bridge' );
		if ( $pending > 0 ) {
			$label .= ' <span class="awaiting-mod"><span class="pending-count">' . (int) $pending . '</span></span>';
		}
		$this->page_hook = add_menu_page(
			__( 'Khushal Content Bridge for AI', 'khushal-content-bridge' ),
			$label,
			'manage_options',
			'khushal-content-bridge',
			array( $this, 'render_page' ),
			'dashicons-networking',
			80
		);
		add_action( 'load-' . $this->page_hook, array( $this, 'handle_token_action' ) );

		// OAuth consent screen. It has no menu entry: apps send the administrator here.
		$this->consent_hook = (string) add_submenu_page( '', __( 'Connect an app to Khushal Content Bridge', 'khushal-content-bridge' ), '', 'manage_options', 'khushal-content-bridge-authorize', array( $this->oauth, 'render_consent_page' ) );
		if ( $this->consent_hook ) {
			add_action( 'load-' . $this->consent_hook, array( $this->oauth, 'load_consent_page' ) );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function enqueue_assets( $hook ) {
		if ( $this->page_hook !== $hook && $this->consent_hook !== $hook ) {
			return;
		}
		wp_enqueue_style( 'khushal-content-bridge-admin', KHUSHAL_CONTENT_BRIDGE_URL . 'assets/css/admin.css', array(), KHUSHAL_CONTENT_BRIDGE_VERSION );
		wp_enqueue_script( 'khushal-content-bridge-admin', KHUSHAL_CONTENT_BRIDGE_URL . 'assets/js/admin.js', array(), KHUSHAL_CONTENT_BRIDGE_VERSION, true );
	}

	public function handle_token_action() {
		$this->handle_proposal_action();
		$this->handle_connection_action();
		$this->show_redirect_notice();
		if ( empty( $_POST['khushal_content_bridge_action'] ) ) {
			return;
		}
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to manage Khushal Content Bridge tokens.', 'khushal-content-bridge' ), 403 );
		}
		check_admin_referer( 'khushal_content_bridge_manage_token', 'khushal_content_bridge_nonce' );

		// No redirect here: a newly generated token must be shown exactly once in this response.
		$action = sanitize_key( wp_unslash( $_POST['khushal_content_bridge_action'] ) );
		if ( 'generate' === $action || 'regenerate' === $action ) {
			try {
				$this->new_token = $this->auth->generate_token();
				add_settings_error( 'khushal-content-bridge', 'khushal_content_bridge_token_created', __( 'A new token has been created. Copy it now: it will not be shown again.', 'khushal-content-bridge' ), 'updated' );
			} catch ( Exception $exception ) {
				add_settings_error( 'khushal-content-bridge', 'khushal_content_bridge_token_error', __( 'A secure token could not be generated. Please try again.', 'khushal-content-bridge' ), 'error' );
			}
		} elseif ( 'revoke' === $action ) {
			$this->auth->revoke_token();
			add_settings_error( 'khushal-content-bridge', 'khushal_content_bridge_token_revoked', __( 'The Khushal Content Bridge token has been revoked.', 'khushal-content-bridge' ), 'updated' );
		}
	}

	/** Handles nonce-protected approve, reject, and restore actions, then redirects (POST/Redirect/GET). */
	private function handle_proposal_action() {
		if ( empty( $_POST['khushal_content_bridge_proposal_action'] ) ) {
			return;
		}
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to review Khushal Content Bridge proposals.', 'khushal-content-bridge' ), 403 );
		}
		$proposal_id = isset( $_POST['khushal_content_bridge_proposal_id'] ) ? absint( $_POST['khushal_content_bridge_proposal_id'] ) : 0;
		if ( ! $proposal_id ) {
			wp_die( esc_html__( 'Invalid proposal.', 'khushal-content-bridge' ), 400 );
		}
		check_admin_referer( 'khushal_content_bridge_review_proposal_' . $proposal_id, 'khushal_content_bridge_proposal_nonce' );

		$action  = sanitize_key( wp_unslash( $_POST['khushal_content_bridge_proposal_action'] ) );
		$user_id = get_current_user_id();
		if ( 'approve' === $action ) {
			$result = $this->proposals->approve( $proposal_id, $user_id );
		} elseif ( 'reject' === $action ) {
			$note   = isset( $_POST['khushal_content_bridge_rejection_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['khushal_content_bridge_rejection_note'] ) ) : '';
			$result = $this->proposals->reject( $proposal_id, $user_id, $note );
		} elseif ( 'restore' === $action ) {
			$result = $this->proposals->restore( $proposal_id, $user_id );
		} else {
			return;
		}

		$done   = array( 'approve' => 'approved', 'reject' => 'rejected', 'restore' => 'restored' );
		$notice = is_wp_error( $result ) ? $result->get_error_code() : $done[ $action ];
		wp_safe_redirect( add_query_arg( 'khushal_content_bridge_notice', $notice, Khushal_Content_Bridge_Proposals::review_url( $proposal_id ) ) );
		exit;
	}

	/** Connected apps: revoke one, revoke all, turn sign-in connections on or off. */
	private function handle_connection_action() {
		if ( empty( $_POST['khushal_content_bridge_connection_action'] ) ) {
			return;
		}
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to manage Khushal Content Bridge connections.', 'khushal-content-bridge' ), 403 );
		}
		check_admin_referer( 'khushal_content_bridge_manage_connections', 'khushal_content_bridge_connections_nonce' );

		$action = sanitize_key( wp_unslash( $_POST['khushal_content_bridge_connection_action'] ) );
		$notice = 'connections_updated';
		if ( 'revoke' === $action && isset( $_POST['khushal_content_bridge_grant_id'] ) ) {
			$grant_id = preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['khushal_content_bridge_grant_id'] ) ) );
			$this->oauth->revoke_grant( $grant_id );
			$notice = 'connection_revoked';
		} elseif ( 'revoke_all' === $action ) {
			$this->oauth->revoke_all();
			$notice = 'connections_revoked';
		} elseif ( 'enable' === $action || 'disable' === $action ) {
			update_option( Khushal_Content_Bridge_OAuth::ENABLED_OPTION, 'enable' === $action ? '1' : '0', true );
			$notice = 'enable' === $action ? 'oauth_enabled' : 'oauth_disabled';
		}
		wp_safe_redirect( add_query_arg( 'khushal_content_bridge_notice', $notice, admin_url( 'admin.php?page=khushal-content-bridge' ) ) . '#khushal-content-bridge-connections' );
		exit;
	}

	/** Converts a redirect notice code to a message. Codes are mapped, never echoed. */
	private function show_redirect_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only: the code only selects a fixed message; nothing is changed.
		if ( empty( $_GET['khushal_content_bridge_notice'] ) ) {
			return;
		}
		$code     = sanitize_key( wp_unslash( $_GET['khushal_content_bridge_notice'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'approved'                          => array( __( 'Proposal approved and applied. New content is saved as a draft.', 'khushal-content-bridge' ), 'updated' ),
			'rejected'                          => array( __( 'Proposal rejected.', 'khushal-content-bridge' ), 'updated' ),
			'connection_revoked'                => array( __( 'The app was disconnected.', 'khushal-content-bridge' ), 'updated' ),
			'connections_revoked'               => array( __( 'All signed-in apps were disconnected.', 'khushal-content-bridge' ), 'updated' ),
			'oauth_enabled'                     => array( __( 'Sign-in connections are turned on.', 'khushal-content-bridge' ), 'updated' ),
			'oauth_disabled'                    => array( __( 'Sign-in connections are turned off. Apps connected by sign-in stop working until you turn them on again.', 'khushal-content-bridge' ), 'updated' ),
			'connections_updated'               => array( __( 'Connections updated.', 'khushal-content-bridge' ), 'updated' ),
			'restored'                          => array( __( 'The backup was restored.', 'khushal-content-bridge' ), 'updated' ),
			'khushal_content_bridge_proposal_processed'        => array( __( 'This proposal has already been processed.', 'khushal-content-bridge' ), 'error' ),
			'khushal_content_bridge_proposal_conflict'         => array( __( 'Conflict: the original content changed after this proposal was created. Nothing was changed.', 'khushal-content-bridge' ), 'error' ),
			'khushal_content_bridge_proposal_target_not_found' => array( __( 'The target content is no longer available.', 'khushal-content-bridge' ), 'error' ),
			'khushal_content_bridge_forbidden'                 => array( __( 'You are not allowed to apply this change.', 'khushal-content-bridge' ), 'error' ),
			'khushal_content_bridge_restore_conflict'          => array( __( 'The content changed after this proposal was applied. Restore it manually from the post revisions.', 'khushal-content-bridge' ), 'error' ),
			'khushal_content_bridge_restore_unavailable'       => array( __( 'No backup can be restored for this proposal.', 'khushal-content-bridge' ), 'error' ),
			'khushal_content_bridge_proposal_not_found'        => array( __( 'The requested proposal was not found.', 'khushal-content-bridge' ), 'error' ),
		);
		$message = isset( $messages[ $code ] ) ? $messages[ $code ] : array( __( 'The action could not be completed.', 'khushal-content-bridge' ), 'error' );
		add_settings_error( 'khushal-content-bridge', 'khushal_content_bridge_notice', $message[0], $message[1] );
	}

	public function render_page() {
		if ( ! Khushal_Content_Bridge_Permissions::can_manage() ) {
			return;
		}
		$auth          = $this->auth;
		$new_token     = $this->new_token;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view parameters (tab, filter, page, selected proposal); every change goes through a nonce-checked POST.
		$active_tab    =( isset( $_GET['tab'] ) && 'guide' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) ? 'guide' : 'dashboard';
		$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( ! in_array( $status_filter, Khushal_Content_Bridge_Proposals::STATUSES, true ) ) {
			$status_filter = '';
		}
		$current_page      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$proposal_list     = $this->proposals->list( $status_filter, $current_page, 20 );
		$proposals         = $proposal_list['items'];
		$selected_proposal = isset( $_GET['proposal_id'] ) ? $this->proposals->get( absint( $_GET['proposal_id'] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( is_wp_error( $selected_proposal ) ) {
			$selected_proposal = null;
		}
		$selected_logs = is_array( $selected_proposal ) ? $this->proposals->get_logs( $selected_proposal['id'], 50 ) : array();
		$recent_logs   = $this->proposals->get_logs( 0, 20 );
		$oauth_enabled = Khushal_Content_Bridge_OAuth::is_enabled();
		$connections   = $this->oauth->list_connections();
		$mcp_url       = Khushal_Content_Bridge_MCP_Server::url();
		require KHUSHAL_CONTENT_BRIDGE_PATH . 'admin/views/dashboard.php';
	}
}
