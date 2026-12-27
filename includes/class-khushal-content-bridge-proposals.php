<?php
/**
 * Proposal storage, approval workflow, backups, and audit logging.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Khushal Content Bridge stores proposals and audit logs in its own tables (created in install()); there is no WordPress API for them, every value is prepared, and results must not be cached because approval state changes between requests.
class Khushal_Content_Bridge_Proposals {

	const DB_VERSION          = '1.2.0';
	const DB_VERSION_OPTION   = 'khushal_content_bridge_proposals_db_version';
	const MAX_CONTENT_SIZE    = 1048576;
	const DEFAULT_MAX_PENDING = 50;
	const MAX_PER_PAGE        = 50;
	const STATUSES            = array( 'pending', 'approved', 'rejected', 'applied', 'failed', 'conflicted', 'restored' );
	const TEXT_FIELDS         = array( 'title', 'content', 'excerpt', 'slug' );
	const META_FIELDS         = array( 'tags', 'categories', 'featured_media' );
	const MAX_TAGS            = 20;
	const MAX_TAG_LENGTH      = 100;
	const MAX_CATEGORIES      = 10;

	/** Creates or upgrades proposal tables. */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();
		$proposals       = self::table_name();
		$logs            = self::log_table_name();

		$sql = "CREATE TABLE {$proposals} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			action_type varchar(20) NOT NULL,
			target_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_type varchar(20) NOT NULL,
			proposed_fields longtext NOT NULL,
			previous_snapshot longtext NULL,
			previous_hash char(64) NULL,
			backup_snapshot longtext NULL,
			applied_hash char(64) NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			client_key varchar(100) NOT NULL DEFAULT '',
			reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
			reviewed_at datetime NULL,
			approval_note text NULL,
			applied_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY target_post_id (target_post_id),
			KEY created_by (created_by),
			KEY client_key (client_key)
		) {$charset_collate};
		CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			proposal_id bigint(20) unsigned NOT NULL,
			event_type varchar(30) NOT NULL,
			target_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(20) NOT NULL DEFAULT '',
			note text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY proposal_id (proposal_id),
			KEY event_type (event_type)
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/** Runs a safe schema upgrade when the schema version changes. */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install();
		}
	}

	/** @return string */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'khushal_content_bridge_proposals';
	}

	/** @return string */
	public static function log_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'khushal_content_bridge_proposal_logs';
	}

	/**
	 * Returns the editable fields of a post used for conflict detection and backups.
	 *
	 * @param WP_Post $post Post object.
	 * @return array<string, string>
	 */
	public static function snapshot( WP_Post $post ) {
		return array(
			'title'   => (string) $post->post_title,
			'content' => (string) $post->post_content,
			'excerpt' => (string) $post->post_excerpt,
			'slug'    => (string) $post->post_name,
		);
	}

	/**
	 * Taxonomy and featured-image fields a post type supports in proposals.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	public static function supported_meta_fields( $post_type ) {
		$fields = array();
		if ( is_object_in_taxonomy( $post_type, 'post_tag' ) ) {
			$fields[] = 'tags';
		}
		if ( is_object_in_taxonomy( $post_type, 'category' ) ) {
			$fields[] = 'categories';
		}
		if ( post_type_supports( $post_type, 'thumbnail' ) ) {
			$fields[] = 'featured_media';
		}
		return $fields;
	}

	/**
	 * Current tags, categories and featured image of a post.
	 *
	 * Kept out of snapshot() on purpose: content_hash covers the text fields only, so
	 * hashes stay stable for clients. Taxonomy and image changes are conflict-checked
	 * per field when a proposal is applied.
	 *
	 * @param WP_Post $post Post object.
	 * @return array<string, mixed>
	 */
	public static function meta_snapshot( WP_Post $post ) {
		$fields   = self::supported_meta_fields( $post->post_type );
		$snapshot = array();
		if ( in_array( 'tags', $fields, true ) ) {
			$names            = wp_get_post_terms( $post->ID, 'post_tag', array( 'fields' => 'names' ) );
			$snapshot['tags'] = is_wp_error( $names ) ? array() : array_values( array_map( 'strval', $names ) );
		}
		if ( in_array( 'categories', $fields, true ) ) {
			$snapshot['categories'] = array_values( array_map( 'intval', wp_get_post_categories( $post->ID ) ) );
		}
		if ( in_array( 'featured_media', $fields, true ) ) {
			$snapshot['featured_media'] = (int) get_post_thumbnail_id( $post->ID );
		}
		return $snapshot;
	}

	/** Compares two values of a proposal field, ignoring order and case for tags. */
	public static function field_equals( $field, $a, $b ) {
		if ( in_array( $field, self::META_FIELDS, true ) ) {
			return self::normalize_meta( $field, $a ) === self::normalize_meta( $field, $b );
		}
		return (string) $a === (string) $b;
	}

	/**
	 * Lowercases a tag for comparison. WordPress has no fallback for mb_strtolower(),
	 * and some hosts run PHP without the mbstring extension.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private static function lowercase( $value ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/** @return array|int Comparable form of a taxonomy or featured-image value. */
	private static function normalize_meta( $field, $value ) {
		if ( 'featured_media' === $field ) {
			return (int) $value;
		}
		$values = is_array( $value ) ? $value : array();
		if ( 'tags' === $field ) {
			$values = array_map(
				static function ( $tag ) {
					return self::lowercase( trim( (string) $tag ) );
				},
				$values
			);
		} else {
			$values = array_map( 'intval', $values );
		}
		$values = array_values( array_unique( $values ) );
		sort( $values );
		return $values;
	}

	/**
	 * Hashes a snapshot. Exposed to API clients as `content_hash`.
	 *
	 * @param array<string, string> $snapshot Snapshot.
	 * @return string
	 */
	public static function snapshot_hash( array $snapshot ) {
		return hash( 'sha256', (string) wp_json_encode( $snapshot ) );
	}

	/** @return int Maximum number of simultaneously pending proposals. */
	public static function max_pending() {
		return max( 1, (int) apply_filters( 'khushal_content_bridge_max_pending_proposals', self::DEFAULT_MAX_PENDING ) );
	}

	/** @return string Admin review screen URL for a proposal. */
	public static function review_url( $proposal_id ) {
		return add_query_arg(
			array(
				'page'        => 'khushal-content-bridge',
				'proposal_id' => (int) $proposal_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Creates a proposal without modifying WordPress content.
	 *
	 * @param string          $post_type post or page.
	 * @param int             $target_id Existing object ID, or zero for creates.
	 * @param WP_REST_Request $request Request instance.
	 * @param string          $source Request source recorded in the audit log.
	 * @param string          $client_key Client that owns the proposal. Only this client can read it back.
	 * @return array|WP_Error
	 */
	public function create( $post_type, $target_id, WP_REST_Request $request, $source = 'token', $client_key = '' ) {
		$is_update = $target_id > 0;
		$fields    = $this->sanitize_fields( $request, ! $is_update, $post_type );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		if ( $this->count_pending() >= self::max_pending() ) {
			return new WP_Error( 'khushal_content_bridge_proposal_limit', __( 'Too many proposals are waiting for review. Ask an administrator to review pending proposals first.', 'khushal-content-bridge' ), array( 'status' => 429 ) );
		}

		$snapshot = null;
		$hash     = null;
		if ( $is_update ) {
			$target = $this->get_editable_target( $target_id, $post_type );
			if ( is_wp_error( $target ) ) {
				return $target;
			}
			$text_snapshot = self::snapshot( $target );
			$hash          = self::snapshot_hash( $text_snapshot );
			$snapshot      = array_merge( $text_snapshot, self::meta_snapshot( $target ) );

			$base_hash = $request->get_param( 'base_hash' );
			if ( is_string( $base_hash ) && '' !== $base_hash && ! hash_equals( $hash, strtolower( $base_hash ) ) ) {
				return new WP_Error( 'khushal_content_bridge_proposal_conflict', __( 'The content changed since it was read. Read it again and resubmit the proposal.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
			}

			$changed = false;
			foreach ( $fields as $field => $value ) {
				if ( ! array_key_exists( $field, $snapshot ) || ! self::field_equals( $field, $snapshot[ $field ], $value ) ) {
					$changed = true;
					break;
				}
			}
			if ( ! $changed ) {
				return new WP_Error( 'khushal_content_bridge_invalid_proposal', __( 'The proposal does not change any field.', 'khushal-content-bridge' ), array( 'status' => 400 ) );
			}
		}

		$action_type = ( $is_update ? 'update_' : 'create_' ) . $post_type;
		$user_id     = get_current_user_id();
		$now         = current_time( 'mysql', true );
		global $wpdb;
		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'action_type'       => $action_type,
				'target_post_id'    => $target_id,
				'post_type'         => $post_type,
				'proposed_fields'   => wp_json_encode( $fields ),
				'previous_snapshot' => $snapshot ? wp_json_encode( $snapshot ) : null,
				'previous_hash'     => $hash,
				'status'            => 'pending',
				'created_by'        => $user_id,
				'client_key'        => $client_key,
				'created_at'        => $now,
				'updated_at'        => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			return new WP_Error( 'khushal_content_bridge_proposal_create_failed', __( 'The proposal could not be saved.', 'khushal-content-bridge' ), array( 'status' => 500 ) );
		}

		$proposal = $this->get( (int) $wpdb->insert_id );
		$this->log( $proposal['id'], 'created', $target_id, $user_id, $source );
		return $proposal;
	}

	/** Returns a proposal or 404. */
	public function get( $proposal_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table_name(), $proposal_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'khushal_content_bridge_proposal_not_found', __( 'The requested proposal was not found.', 'khushal-content-bridge' ), array( 'status' => 404 ) );
		}
		return $this->prepare( $row );
	}

	/**
	 * Returns a proposal only when it belongs to the client. Proposals of other clients
	 * give the same 404 as missing ones, so their IDs cannot be probed.
	 *
	 * @param int    $proposal_id Proposal ID.
	 * @param string $client_key  Client key.
	 * @return array|WP_Error
	 */
	public function get_for_client( $proposal_id, $client_key ) {
		global $wpdb;
		$row = null;
		if ( '' !== $client_key ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND client_key = %s', self::table_name(), $proposal_id, $client_key ), ARRAY_A );
		}
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'khushal_content_bridge_proposal_not_found', __( 'The requested proposal was not found.', 'khushal-content-bridge' ), array( 'status' => 404 ) );
		}
		return self::client_view( $this->prepare( $row ) );
	}

	/**
	 * Returns one client's own proposals, newest first.
	 *
	 * @param string $client_key Client key.
	 * @param string $status     Optional status filter.
	 * @param int    $page       Page number.
	 * @param int    $per_page   Items per page.
	 * @return array{items: array, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function list_for_client( $client_key, $status = '', $page = 1, $per_page = 20 ) {
		global $wpdb;
		$page     = max( 1, (int) $page );
		$per_page = min( self::MAX_PER_PAGE, max( 1, (int) $per_page ) );
		$table    = self::table_name();
		$offset   = ( $page - 1 ) * $per_page;
		$total    = 0;
		$rows     = array();
		if ( '' !== $client_key ) {
			if ( $status && in_array( $status, self::STATUSES, true ) ) {
				$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE client_key = %s AND status = %s', $table, $client_key, $status ) );
				$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE client_key = %s AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $client_key, $status, $per_page, $offset ), ARRAY_A );
			} else {
				$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE client_key = %s', $table, $client_key ) );
				$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE client_key = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $client_key, $per_page, $offset ), ARRAY_A );
			}
		}
		$items = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$items[] = self::client_view( $this->prepare( $row ) );
		}
		return array(
			'items'       => $items,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Fields an AI client may see of its own proposal.
	 *
	 * Content snapshots are left out: the content may have become private since they were
	 * taken. So are the WordPress user IDs of reviewers.
	 *
	 * @param array $proposal Prepared proposal.
	 * @return array
	 */
	public static function client_view( array $proposal ) {
		$visible = array( 'id', 'action_type', 'target_post_id', 'post_type', 'proposed_fields', 'status', 'approval_note', 'applied_post_id', 'reviewed_at', 'created_at', 'updated_at', 'change_summary', 'review_url' );
		return array_intersect_key( $proposal, array_flip( $visible ) );
	}

	/**
	 * Returns a filtered, paginated proposal collection. For wp-admin only.
	 *
	 * @param string $status   Optional status filter.
	 * @param int    $page     Page number.
	 * @param int    $per_page Items per page.
	 * @return array{items: array, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function list( $status = '', $page = 1, $per_page = 20 ) {
		global $wpdb;
		$page     = max( 1, (int) $page );
		$per_page = min( self::MAX_PER_PAGE, max( 1, (int) $per_page ) );
		$table    = self::table_name();
		$offset   = ( $page - 1 ) * $per_page;
		if ( $status && in_array( $status, self::STATUSES, true ) ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $status, $per_page, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
		}
		return array(
			'items'       => array_map( array( $this, 'prepare' ), is_array( $rows ) ? $rows : array() ),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/** @return int */
	public function count_pending() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', self::table_name(), 'pending' ) );
	}

	/**
	 * Approves and applies a proposal exactly once.
	 *
	 * @param int $proposal_id Proposal ID.
	 * @param int $user_id Approving administrator ID.
	 * @return array|WP_Error
	 */
	public function approve( $proposal_id, $user_id ) {
		global $wpdb;
		$proposal = $this->get( $proposal_id );
		if ( is_wp_error( $proposal ) ) {
			return $proposal;
		}
		if ( 'pending' !== $proposal['status'] ) {
			return $this->processed_error();
		}
		$allowed = $this->user_can_apply( $proposal, $user_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$now     = current_time( 'mysql', true );
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'approved', reviewed_by = %d, reviewed_at = %s, updated_at = %s WHERE id = %d AND status = 'pending'",
				self::table_name(),
				$user_id,
				$now,
				$now,
				$proposal_id
			)
		);
		if ( 1 !== $updated ) {
			return $this->processed_error();
		}
		$this->log( $proposal_id, 'approved', (int) $proposal['target_post_id'], $user_id, 'admin' );

		try {
			$result = $this->apply( $proposal, $user_id );
		} catch ( Throwable $exception ) {
			$result = new WP_Error( 'khushal_content_bridge_proposal_apply_failed', __( 'The proposal could not be applied.', 'khushal-content-bridge' ), array( 'status' => 500 ) );
		}

		if ( is_wp_error( $result ) ) {
			$status = 'khushal_content_bridge_proposal_conflict' === $result->get_error_code() ? 'conflicted' : 'failed';
			$this->set_status( $proposal_id, $status, $user_id, $result->get_error_message() );
			$this->log( $proposal_id, 'application_failed', (int) $proposal['target_post_id'], $user_id, 'admin', $result->get_error_code() );
			return $result;
		}

		$this->set_status( $proposal_id, 'applied', $user_id, '', $result );
		$this->log( $proposal_id, 'applied', $result, $user_id, 'admin' );
		return $this->get( $proposal_id );
	}

	/** Rejects a pending proposal exactly once. */
	public function reject( $proposal_id, $user_id, $note = '' ) {
		global $wpdb;
		$note    = sanitize_textarea_field( $note );
		$now     = current_time( 'mysql', true );
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'rejected', reviewed_by = %d, reviewed_at = %s, approval_note = %s, updated_at = %s WHERE id = %d AND status = 'pending'",
				self::table_name(),
				$user_id,
				$now,
				$note,
				$now,
				$proposal_id
			)
		);
		if ( 1 !== $updated ) {
			$existing = $this->get( $proposal_id );
			return is_wp_error( $existing ) ? $existing : $this->processed_error();
		}
		$proposal = $this->get( $proposal_id );
		$this->log( $proposal_id, 'rejected', (int) $proposal['target_post_id'], $user_id, 'admin', $note );
		return $proposal;
	}

	/**
	 * Restores the pre-update backup of an applied update proposal.
	 *
	 * Refuses when the content changed after the proposal was applied, so later
	 * edits are never silently overwritten.
	 *
	 * @param int $proposal_id Proposal ID.
	 * @param int $user_id Administrator ID.
	 * @return array|WP_Error
	 */
	public function restore( $proposal_id, $user_id ) {
		global $wpdb;
		$proposal = $this->get( $proposal_id );
		if ( is_wp_error( $proposal ) ) {
			return $proposal;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT applied_hash FROM %i WHERE id = %d', self::table_name(), $proposal_id ), ARRAY_A );
		$applied_hash = is_array( $row ) ? (string) $row['applied_hash'] : '';
		if ( 'applied' !== $proposal['status'] || 0 === $proposal['target_post_id'] || ! is_array( $proposal['backup_snapshot'] ) || '' === $applied_hash ) {
			return new WP_Error( 'khushal_content_bridge_restore_unavailable', __( 'No backup can be restored for this proposal.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
		}
		if ( ! user_can( $user_id, 'edit_post', $proposal['target_post_id'] ) ) {
			return $this->forbidden_error();
		}
		$target = get_post( $proposal['target_post_id'] );
		if ( ! $target instanceof WP_Post || $proposal['post_type'] !== $target->post_type ) {
			return new WP_Error( 'khushal_content_bridge_restore_unavailable', __( 'No backup can be restored for this proposal.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
		}
		if ( ! hash_equals( $applied_hash, self::snapshot_hash( self::snapshot( $target ) ) ) ) {
			return new WP_Error( 'khushal_content_bridge_restore_conflict', __( 'The content changed after this proposal was applied. Restore it manually from the post revisions.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
		}
		// Tags, categories and the featured image must still be as the proposal set them.
		$proposed     = is_array( $proposal['proposed_fields'] ) ? $proposal['proposed_fields'] : array();
		$current_meta = self::meta_snapshot( $target );
		$restore_meta = array();
		foreach ( self::META_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $proposed ) ) {
				continue;
			}
			if ( ! array_key_exists( $field, $current_meta ) || ! array_key_exists( $field, $proposal['backup_snapshot'] ) || ! self::field_equals( $field, $proposed[ $field ], $current_meta[ $field ] ) ) {
				return new WP_Error( 'khushal_content_bridge_restore_conflict', __( 'The tags, categories or featured image changed after this proposal was applied. Restore them manually.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
			}
			$restore_meta[ $field ] = $proposal['backup_snapshot'][ $field ];
		}

		$updated = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'restored', updated_at = %s WHERE id = %d AND status = 'applied'", self::table_name(), current_time( 'mysql', true ), $proposal_id ) );
		if ( 1 !== $updated ) {
			return $this->processed_error();
		}

		$postarr = array( 'ID' => $target->ID );
		$this->map_fields( $postarr, $proposal['backup_snapshot'] );
		$result = wp_update_post( wp_slash( $postarr ), true );
		if ( ! is_wp_error( $result ) && $result && $restore_meta ) {
			$meta_result = $this->apply_meta( $target->ID, $restore_meta );
			$result      = is_wp_error( $meta_result ) ? $meta_result : $result;
		}
		if ( is_wp_error( $result ) || ! $result ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'applied' WHERE id = %d AND status = 'restored'", self::table_name(), $proposal_id ) );
			$this->log( $proposal_id, 'restore_failed', $target->ID, $user_id, 'admin' );
			return new WP_Error( 'khushal_content_bridge_restore_failed', __( 'The backup could not be restored.', 'khushal-content-bridge' ), array( 'status' => 500 ) );
		}

		$this->log( $proposal_id, 'restored', $target->ID, $user_id, 'admin' );
		return $this->get( $proposal_id );
	}

	/**
	 * Returns recent audit log entries.
	 *
	 * @param int $proposal_id Optional proposal filter.
	 * @param int $limit Maximum entries.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_logs( $proposal_id = 0, $limit = 20 ) {
		global $wpdb;
		$table = self::log_table_name();
		$limit = min( 100, max( 1, (int) $limit ) );
		if ( $proposal_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE proposal_id = %d ORDER BY id DESC LIMIT %d', $table, $proposal_id, $limit ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, $limit ), ARRAY_A );
		}
		return is_array( $rows ) ? $rows : array();
	}

	/** Checks the approving user's capabilities for the concrete change. */
	private function user_can_apply( array $proposal, $user_id ) {
		if ( ! user_can( $user_id, 'manage_options' ) ) {
			return $this->forbidden_error();
		}
		if ( $proposal['target_post_id'] > 0 ) {
			return user_can( $user_id, 'edit_post', $proposal['target_post_id'] ) ? true : $this->forbidden_error();
		}
		$type = get_post_type_object( $proposal['post_type'] );
		return ( $type && user_can( $user_id, $type->cap->create_posts ) ) ? true : $this->forbidden_error();
	}

	/** @return WP_Error */
	private function forbidden_error() {
		return new WP_Error( 'khushal_content_bridge_forbidden', __( 'You are not allowed to apply this change.', 'khushal-content-bridge' ), array( 'status' => 403 ) );
	}

	/** @return WP_Error */
	private function processed_error() {
		return new WP_Error( 'khushal_content_bridge_proposal_processed', __( 'This proposal has already been processed.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
	}

	/** Sanitizes and validates proposal fields. */
	private function sanitize_fields( WP_REST_Request $request, $is_create, $post_type ) {
		$fields = array();
		foreach ( self::TEXT_FIELDS as $field ) {
			if ( $request->has_param( $field ) ) {
				$value = $request->get_param( $field );
				if ( ! is_string( $value ) ) {
					return new WP_Error( 'khushal_content_bridge_invalid_proposal', __( 'Proposal fields must be strings.', 'khushal-content-bridge' ), array( 'status' => 400 ) );
				}
				$fields[ $field ] = $this->sanitize_field( $field, $value );
			}
		}
		$supported = self::supported_meta_fields( $post_type );
		foreach ( self::META_FIELDS as $field ) {
			if ( ! $request->has_param( $field ) ) {
				continue;
			}
			if ( ! in_array( $field, $supported, true ) ) {
				/* translators: %s: field name. */
				return new WP_Error( 'khushal_content_bridge_invalid_proposal', sprintf( __( 'This content type does not support "%s".', 'khushal-content-bridge' ), $field ), array( 'status' => 400 ) );
			}
			$value = $this->sanitize_meta_field( $field, $request->get_param( $field ) );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$fields[ $field ] = $value;
		}
		if ( $is_create &&( ! array_key_exists( 'title', $fields ) || ! array_key_exists( 'content', $fields ) || '' === $fields['title'] ) ) {
			return new WP_Error( 'khushal_content_bridge_invalid_proposal', __( 'New content proposals require a title and content.', 'khushal-content-bridge' ), array( 'status' => 400 ) );
		}
		if ( ! $is_create && empty( $fields ) ) {
			return new WP_Error( 'khushal_content_bridge_invalid_proposal', __( 'Update proposals require at least one editable field.', 'khushal-content-bridge' ), array( 'status' => 400 ) );
		}
		if ( ! $is_create && isset( $fields['title'] ) && '' === $fields['title'] ) {
			return new WP_Error( 'khushal_content_bridge_invalid_proposal', __( 'The title cannot be empty.', 'khushal-content-bridge' ), array( 'status' => 400 ) );
		}
		if ( ( isset( $fields['title'] ) && strlen( $fields['title'] ) > 255 ) || ( isset( $fields['slug'] ) && strlen( $fields['slug'] ) > 200 ) || ( isset( $fields['content'] ) && strlen( $fields['content'] ) > self::MAX_CONTENT_SIZE ) || ( isset( $fields['excerpt'] ) && strlen( $fields['excerpt'] ) > 65535 ) ) {
			return new WP_Error( 'khushal_content_bridge_invalid_proposal', __( 'One or more proposal fields are too long.', 'khushal-content-bridge' ), array( 'status' => 400 ) );
		}
		return $fields;
	}

	/**
	 * Validates tags (names), categories (existing IDs) and featured_media (a public image ID, or 0 to remove).
	 *
	 * @return array|int|WP_Error
	 */
	private function sanitize_meta_field( $field, $value ) {
		$invalid = static function ( $message ) {
			return new WP_Error( 'khushal_content_bridge_invalid_proposal', $message, array( 'status' => 400 ) );
		};

		if ( 'featured_media' === $field ) {
			if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
				return $invalid( __( 'featured_media must be an attachment ID, or 0 to remove the featured image.', 'khushal-content-bridge' ) );
			}
			$media_id = (int) $value;
			if ( $media_id > 0 && ! Khushal_Content_Bridge_Content::is_public_image( $media_id ) ) {
				return $invalid( __( 'featured_media must be the ID of an image in the Media Library. Use wp_list_media to find one.', 'khushal-content-bridge' ) );
			}
			return $media_id;
		}

		if ( ! is_array( $value ) || ! wp_is_numeric_array( $value ) ) {
			/* translators: %s: field name. */
			return $invalid( sprintf( __( '%s must be a list.', 'khushal-content-bridge' ), $field ) );
		}

		if ( 'tags' === $field ) {
			if ( count( $value ) > self::MAX_TAGS ) {
				/* translators: %d: maximum number of tags. */
				return $invalid( sprintf( __( 'A proposal can set at most %d tags.', 'khushal-content-bridge' ), self::MAX_TAGS ) );
			}
			$tags = array();
			$seen = array();
			foreach ( $value as $tag ) {
				if ( ! is_string( $tag ) ) {
					return $invalid( __( 'Tags must be strings.', 'khushal-content-bridge' ) );
				}
				$tag = trim( sanitize_text_field( $tag ) );
				if ( '' === $tag || mb_strlen( $tag ) > self::MAX_TAG_LENGTH || false !== strpos( $tag, ',' ) ) {
					/* translators: %d: maximum tag length. */
					return $invalid( sprintf( __( 'Each tag must be 1-%d characters and must not contain a comma.', 'khushal-content-bridge' ), self::MAX_TAG_LENGTH ) );
				}
				$key = self::lowercase( $tag );
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$tags[]       = $tag;
				}
			}
			return $tags;
		}

		// Categories: existing category IDs only. AI clients cannot create categories.
		if ( count( $value ) < 1 || count( $value ) > self::MAX_CATEGORIES ) {
			/* translators: %d: maximum number of categories. */
			return $invalid( sprintf( __( 'Provide 1-%d category IDs.', 'khushal-content-bridge' ), self::MAX_CATEGORIES ) );
		}
		$categories = array();
		foreach ( $value as $category_id ) {
			if ( ! is_int( $category_id ) && ! ( is_string( $category_id ) && ctype_digit( $category_id ) ) ) {
				return $invalid( __( 'Category IDs must be integers.', 'khushal-content-bridge' ) );
			}
			$term = get_term( (int) $category_id, 'category' );
			if ( ! $term instanceof WP_Term ) {
				/* translators: %d: category ID. */
				return $invalid( sprintf( __( 'Category %d does not exist. Use wp_list_categories to find category IDs.', 'khushal-content-bridge' ), (int) $category_id ) );
			}
			$categories[ $term->term_id ] = (int) $term->term_id;
		}
		return array_values( $categories );
	}

	/** Re-checks taxonomy and image references right before they are applied. */
	private function validate_meta_for_apply( array $fields ) {
		if ( isset( $fields['categories'] ) ) {
			foreach ( (array) $fields['categories'] as $category_id ) {
				if ( ! get_term( (int) $category_id, 'category' ) instanceof WP_Term ) {
					return new WP_Error( 'khushal_content_bridge_proposal_conflict', __( 'A proposed category no longer exists.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
				}
			}
		}
		if ( ! empty( $fields['featured_media'] ) && ! Khushal_Content_Bridge_Content::is_public_image( (int) $fields['featured_media'] ) ) {
			return new WP_Error( 'khushal_content_bridge_proposal_conflict', __( 'The proposed featured image is no longer available.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/** Sets tags, categories and the featured image that are present in $fields. */
	private function apply_meta( $post_id, array $fields ) {
		if ( array_key_exists( 'tags', $fields ) ) {
			$result = wp_set_post_terms( $post_id, array_values( (array) $fields['tags'] ), 'post_tag', false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( array_key_exists( 'categories', $fields ) ) {
			$result = wp_set_post_categories( $post_id, array_map( 'intval', (array) $fields['categories'] ), false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( array_key_exists( 'featured_media', $fields ) ) {
			if ( (int) $fields['featured_media'] > 0 ) {
				set_post_thumbnail( $post_id, (int) $fields['featured_media'] );
			} else {
				delete_post_thumbnail( $post_id );
			}
		}
		return true;
	}

	/** @return string */
	private function sanitize_field( $field, $value ) {
		if ( 'title' === $field ) {
			return sanitize_text_field( $value );
		}
		if ( 'content' === $field ) {
			return wp_kses_post( $value );
		}
		if ( 'excerpt' === $field ) {
			return sanitize_textarea_field( $value );
		}
		return sanitize_title( $value );
	}

	/** Retrieves an update target without exposing non-public content. */
	private function get_editable_target( $target_id, $post_type ) {
		$target = get_post( $target_id );
		if ( ! $target instanceof WP_Post || $post_type !== $target->post_type || 'publish' !== $target->post_status || ! empty( $target->post_password ) ) {
			return new WP_Error( 'khushal_content_bridge_proposal_target_not_found', __( 'The requested content was not found.', 'khushal-content-bridge' ), array( 'status' => 404 ) );
		}
		return $target;
	}

	/** Applies only supported fields after a final validation. */
	private function apply( array $proposal, $user_id ) {
		global $wpdb;
		$fields = $proposal['proposed_fields'];
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return new WP_Error( 'khushal_content_bridge_proposal_invalid', __( 'The proposal contains invalid fields.', 'khushal-content-bridge' ), array( 'status' => 400 ) );
		}
		$meta_valid = $this->validate_meta_for_apply( $fields );
		if ( is_wp_error( $meta_valid ) ) {
			return $meta_valid;
		}
		if ( 0 === (int) $proposal['target_post_id'] ) {
			// New content is always a draft. Publishing remains a separate, manual WordPress action.
			$postarr = array(
				'post_type'   => $proposal['post_type'],
				'post_status' => 'draft',
				'post_author' => (int) $user_id,
			);
			$this->map_fields( $postarr, $fields );
			$post_id = wp_insert_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			$meta_result = $this->apply_meta( (int) $post_id, $fields );
			return is_wp_error( $meta_result ) ? $meta_result : (int) $post_id;
		}

		$target = $this->get_editable_target( (int) $proposal['target_post_id'], $proposal['post_type'] );
		if ( is_wp_error( $target ) ) {
			return new WP_Error( 'khushal_content_bridge_proposal_conflict', __( 'The proposed content is no longer available for update.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
		}
		// previous_hash is internal and stripped by prepare(), so read it from the row.
		$previous_hash = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT previous_hash FROM %i WHERE id = %d', self::table_name(), $proposal['id'] ) );
		$current       = self::snapshot( $target );
		if ( '' === $previous_hash || ! hash_equals( $previous_hash, self::snapshot_hash( $current ) ) ) {
			return new WP_Error( 'khushal_content_bridge_proposal_conflict', __( 'The original content changed after this proposal was created.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
		}

		// Proposed taxonomy/image fields must still be as they were when the proposal was made.
		$current_meta = self::meta_snapshot( $target );
		$previous     = is_array( $proposal['previous_snapshot'] ) ? $proposal['previous_snapshot'] : array();
		foreach ( self::META_FIELDS as $field ) {
			if ( array_key_exists( $field, $fields ) && ( ! array_key_exists( $field, $previous ) || ! array_key_exists( $field, $current_meta ) || ! self::field_equals( $field, $previous[ $field ], $current_meta[ $field ] ) ) ) {
				return new WP_Error( 'khushal_content_bridge_proposal_conflict', __( 'The tags, categories or featured image changed after this proposal was created.', 'khushal-content-bridge' ), array( 'status' => 409 ) );
			}
		}

		$this->save_backup( $proposal['id'], array_merge( $current, $current_meta ) );
		$post_id = $target->ID;
		if ( array_intersect( self::TEXT_FIELDS, array_keys( $fields ) ) ) {
			$postarr = array( 'ID' => $target->ID );
			$this->map_fields( $postarr, $fields );
			$post_id = wp_update_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			if ( ! $post_id ) {
				return new WP_Error( 'khushal_content_bridge_proposal_apply_failed', __( 'The proposal could not be applied.', 'khushal-content-bridge' ), array( 'status' => 500 ) );
			}
		}
		$meta_result = $this->apply_meta( $target->ID, $fields );
		if ( is_wp_error( $meta_result ) ) {
			return $meta_result;
		}

		$applied = get_post( $target->ID );
		if ( $applied instanceof WP_Post ) {
			$wpdb->update( self::table_name(), array( 'applied_hash' => self::snapshot_hash( self::snapshot( $applied ) ) ), array( 'id' => $proposal['id'] ), array( '%s' ), array( '%d' ) );
		}
		return (int) $post_id;
	}

	/** Maps permitted proposal fields to wp_insert_post/wp_update_post keys. */
	private function map_fields( array &$postarr, array $fields ) {
		$map = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'slug'    => 'post_name',
		);
		foreach ( $map as $field => $key ) {
			if ( array_key_exists( $field, $fields ) ) {
				$postarr[ $key ] = $fields[ $field ];
			}
		}
	}

	/** Saves a point-in-time backup snapshot before an update. */
	private function save_backup( $proposal_id, array $snapshot ) {
		global $wpdb;
		$wpdb->update( self::table_name(), array( 'backup_snapshot' => wp_json_encode( $snapshot ) ), array( 'id' => $proposal_id ), array( '%s' ), array( '%d' ) );
	}

	/** Updates final proposal state and records review metadata. */
	private function set_status( $proposal_id, $status, $user_id, $note = '', $applied_post_id = 0 ) {
		global $wpdb;
		$wpdb->update(
			self::table_name(),
			array(
				'status'          => $status,
				'reviewed_by'     => $user_id,
				'approval_note'   => sanitize_textarea_field( $note ),
				'applied_post_id' => (int) $applied_post_id,
				'updated_at'      => current_time( 'mysql', true ),
			),
			array( 'id' => $proposal_id ),
			array( '%s', '%d', '%s', '%d', '%s' ),
			array( '%d' )
		);
	}

	/** Writes an audit event without payloads or credentials. */
	private function log( $proposal_id, $event, $target_id, $user_id, $source = '', $note = '' ) {
		global $wpdb;
		$wpdb->insert(
			self::log_table_name(),
			array(
				'proposal_id'    => $proposal_id,
				'event_type'     => $event,
				'target_post_id' => $target_id,
				'user_id'        => $user_id,
				'source'         => sanitize_key( $source ),
				'note'           => '' === $note ? null : sanitize_textarea_field( $note ),
				'created_at'     => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	/** Formats a database row for safe review. Internal hashes are never exposed. */
	private function prepare( array $row ) {
		$row['id']                = (int) $row['id'];
		$row['target_post_id']    = (int) $row['target_post_id'];
		$row['applied_post_id']   = (int) $row['applied_post_id'];
		$row['created_by']        = (int) $row['created_by'];
		$row['reviewed_by']       = (int) $row['reviewed_by'];
		$row['proposed_fields']   = json_decode( $row['proposed_fields'], true );
		$row['previous_snapshot'] = $row['previous_snapshot'] ? json_decode( $row['previous_snapshot'], true ) : null;
		$row['backup_snapshot']   = $row['backup_snapshot'] ? json_decode( $row['backup_snapshot'], true ) : null;
		$row['change_summary']    = implode( ', ', array_keys( is_array( $row['proposed_fields'] ) ? $row['proposed_fields'] : array() ) );
		$row['can_restore']       = 'applied' === $row['status'] && $row['target_post_id'] > 0 && is_array( $row['backup_snapshot'] ) && ! empty( $row['applied_hash'] );
		$row['review_url']        = self::review_url( $row['id'] );
		unset( $row['previous_hash'], $row['applied_hash'], $row['client_key'] );
		return $row;
	}
}
