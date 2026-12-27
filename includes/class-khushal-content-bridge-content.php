<?php
/**
 * Read-only WordPress content queries and response formatting.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

class Khushal_Content_Bridge_Content {

	const DEFAULT_PER_PAGE = 10;
	const MAX_PER_PAGE     = 20;

	/**
	 * Retrieves a paginated collection of public posts.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response
	 */
	public function get_posts( WP_REST_Request $request ) {
		$query_args = $this->get_collection_query_args( $request, 'post' );
		if ( $request->has_param( 'category' ) ) {
			$query_args['cat'] = (int) $request->get_param( 'category' );
		}

		$query = new WP_Query( $query_args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = $this->prepare_post( $post );
		}
		wp_reset_postdata();

		return $this->prepare_collection_response( $items, $query, $request );
	}

	/**
	 * Retrieves one public post.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_post( WP_REST_Request $request ) {
		$post = $this->get_public_content( (int) $request['id'], 'post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return rest_ensure_response( $this->with_raw( $this->prepare_post( $post ), $post ) );
	}

	/**
	 * Retrieves a paginated collection of public pages.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response
	 */
	public function get_pages( WP_REST_Request $request ) {
		$query = new WP_Query( $this->get_collection_query_args( $request, 'page' ) );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = $this->prepare_page( $post );
		}
		wp_reset_postdata();

		return $this->prepare_collection_response( $items, $query, $request );
	}

	/**
	 * Retrieves one public page.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_page( WP_REST_Request $request ) {
		$page = $this->get_public_content( (int) $request['id'], 'page' );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		return rest_ensure_response( $this->with_raw( $this->prepare_page( $page ), $page ) );
	}

	/**
	 * Adds the stored (unrendered) fields and a content hash to a single-item response.
	 *
	 * Update proposals must be written against `raw`, never the rendered `content`,
	 * otherwise block markup and shortcodes would be replaced by rendered HTML. Send
	 * `content_hash` back as `base_hash` to have stale proposals rejected.
	 *
	 * @param array<string, mixed> $data Prepared item.
	 * @param WP_Post              $post Post object.
	 * @return array<string, mixed>
	 */
	private function with_raw( array $data, WP_Post $post ) {
		$data['raw']          = array(
			'title'   => $post->post_title,
			'content' => $post->post_content,
			'excerpt' => $post->post_excerpt,
		);
		$data['content_hash'] = Khushal_Content_Bridge_Proposals::snapshot_hash( Khushal_Content_Bridge_Proposals::snapshot( $post ) );
		return $data;
	}

	/**
	 * Builds a safe collection query.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @param string          $post_type Post type.
	 * @return array<string, mixed>
	 */
	private function get_collection_query_args( WP_REST_Request $request, $post_type ) {
		$args = array(
			'post_type'           => $post_type,
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => (int) $request->get_param( 'per_page' ),
			'paged'               => (int) $request->get_param( 'page' ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
			'orderby'             => 'date',
			'order'               => 'DESC',
		);

		if ( $request->has_param( 'search' ) ) {
			$args['s'] = sanitize_text_field( (string) $request->get_param( 'search' ) );
		}

		return $args;
	}

	/**
	 * Ensures a requested item is public and intended for the requested endpoint.
	 *
	 * Draft, private, pending, future, password-protected, and wrong-type objects
	 * deliberately return a generic 404 so their existence is not disclosed.
	 *
	 * @param int    $id Requested object ID.
	 * @param string $post_type Expected post type.
	 * @return WP_Post|WP_Error
	 */
	private function get_public_content( $id, $post_type ) {
		$content = get_post( $id );
		if ( ! $content instanceof WP_Post || $post_type !== $content->post_type || 'publish' !== $content->post_status || ! empty( $content->post_password ) ) {
			return new WP_Error(
				'khushal_content_bridge_content_not_found',
				__( 'The requested content was not found.', 'khushal-content-bridge' ),
				array( 'status' => 404 )
			);
		}

		return $content;
	}

	/**
	 * Formats one post with only the supported safe fields.
	 *
	 * @param WP_Post $post Post object.
	 * @return array<string, mixed>
	 */
	private function prepare_post( WP_Post $post ) {
		return array(
			'id'                => $post->ID,
			'title'             => get_the_title( $post ),
			'content'           => apply_filters( 'the_content', $post->post_content ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			'excerpt'           => apply_filters( 'the_excerpt', $post->post_excerpt ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			'status'            => $post->post_status,
			'slug'              => $post->post_name,
			'author_id'         => (int) $post->post_author,
			'date'              => get_post_time( DATE_ATOM, true, $post ),
			'modified'          => get_post_modified_time( DATE_ATOM, true, $post ),
			'categories'        => array_map( 'intval', wp_get_post_categories( $post->ID ) ),
			'tags'              => $this->tag_names( $post->ID ),
			'featured_image_id' => (int) get_post_thumbnail_id( $post->ID ),
		);
	}

	/** @return string[] Tag names of a post. */
	private function tag_names( $post_id ) {
		$names = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'names' ) );
		return is_wp_error( $names ) ? array() : array_values( array_map( 'strval', $names ) );
	}

	/**
	 * Lists categories so clients can pick existing category IDs for proposals.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response
	 */
	public function get_categories( WP_REST_Request $request ) {
		$per_page = (int) $request->get_param( 'per_page' );
		$page     = (int) $request->get_param( 'page' );
		$args     = array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);
		if ( $request->has_param( 'search' ) ) {
			$args['search'] = sanitize_text_field( (string) $request->get_param( 'search' ) );
		}
		$total = (int) wp_count_terms( $args );
		$terms = get_terms( array_merge( $args, array( 'number' => $per_page, 'offset' => ( $page - 1 ) * $per_page ) ) );
		$items = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$items[] = array(
				'id'     => (int) $term->term_id,
				'name'   => $term->name,
				'slug'   => $term->slug,
				'parent' => (int) $term->parent,
				'count'  => (int) $term->count,
			);
		}
		return $this->paged_response( $items, $total, $page, $per_page );
	}

	/**
	 * Lists Media Library images that are safe to show: unattached, or attached to
	 * published, non-password-protected content. Images of drafts and private
	 * content are never listed.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response
	 */
	public function get_media( WP_REST_Request $request ) {
		global $wpdb;
		$per_page = (int) $request->get_param( 'per_page' );
		$page     = (int) $request->get_param( 'page' );
		$where    = $wpdb->prepare(
			"a.post_type = 'attachment' AND a.post_mime_type LIKE %s AND a.post_status IN ('inherit', 'publish') AND ( a.post_parent = 0 OR p.ID IS NULL OR ( p.post_status = 'publish' AND p.post_password = '' ) )",
			'image/%'
		);
		if ( $request->has_param( 'search' ) ) {
			$like   = '%' . $wpdb->esc_like( sanitize_text_field( (string) $request->get_param( 'search' ) ) ) . '%';
			$where .= $wpdb->prepare( ' AND ( a.post_title LIKE %s OR a.post_name LIKE %s )', $like, $like );
		}
		$from  = "{$wpdb->posts} a LEFT JOIN {$wpdb->posts} p ON p.ID = a.post_parent";
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$from} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- parts prepared above; WP_Query cannot filter attachments by their parent post status.
		// $where already went through prepare() and may contain literal % signs, so it is not prepared twice.
		$limit = ' LIMIT ' . absint( $per_page ) . ' OFFSET ' . absint( ( $page - 1 ) * $per_page );
		$ids   = $wpdb->get_col( "SELECT a.ID FROM {$from} WHERE {$where} ORDER BY a.post_date DESC, a.ID DESC{$limit}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- see above.

		$items = array();
		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$meta = wp_get_attachment_metadata( $id );
			$items[] = array(
				'id'            => $id,
				'title'         => get_the_title( $id ),
				'alt'           => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'url'           => (string) wp_get_attachment_url( $id ),
				'thumbnail_url' => (string) wp_get_attachment_image_url( $id, 'medium' ),
				'width'         => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0,
				'height'        => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0,
				'mime_type'     => (string) get_post_mime_type( $id ),
				'date'          => get_post_time( DATE_ATOM, true, $id ),
			);
		}
		return $this->paged_response( $items, $total, $page, $per_page );
	}

	/**
	 * True for an image attachment that may be shown to and used by AI clients.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function is_public_image( $id ) {
		$attachment = get_post( (int) $id );
		if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type || ! in_array( $attachment->post_status, array( 'inherit', 'publish' ), true ) || ! wp_attachment_is_image( $attachment ) ) {
			return false;
		}
		if ( ! $attachment->post_parent ) {
			return true;
		}
		$parent = get_post( $attachment->post_parent );
		return ! $parent instanceof WP_Post || ( 'publish' === $parent->post_status && empty( $parent->post_password ) );
	}

	/** Pagination envelope for non-WP_Query collections. */
	private function paged_response( array $items, $total, $page, $per_page ) {
		$total_pages = max( 1, (int) ceil( $total / max( 1, $per_page ) ) );
		$response    = rest_ensure_response(
			array(
				'items'      => $items,
				'pagination' => array(
					'page'        => $page,
					'per_page'    => $per_page,
					'total_items' => $total,
					'total_pages' => $total_pages,
				),
			)
		);
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );
		return $response;
	}

	/**
	 * Formats one page with only the supported safe fields.
	 *
	 * @param WP_Post $page Page object.
	 * @return array<string, mixed>
	 */
	private function prepare_page( WP_Post $page ) {
		return array(
			'id'       => $page->ID,
			'title'    => get_the_title( $page ),
			'content'  => apply_filters( 'the_content', $page->post_content ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			'excerpt'  => apply_filters( 'the_excerpt', $page->post_excerpt ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			'status'   => $page->post_status,
			'slug'     => $page->post_name,
			'date'     => get_post_time( DATE_ATOM, true, $page ),
			'modified' => get_post_modified_time( DATE_ATOM, true, $page ),
			'parent_id' => (int) $page->post_parent,
			'featured_image_id' => (int) get_post_thumbnail_id( $page->ID ),
		);
	}

	/**
	 * Adds predictable pagination metadata to a collection response.
	 *
	 * @param array<int, array<string, mixed>> $items Items.
	 * @param WP_Query                         $query Query instance.
	 * @param WP_REST_Request                  $request Request instance.
	 * @return WP_REST_Response
	 */
	private function prepare_collection_response( array $items, WP_Query $query, WP_REST_Request $request ) {
		$per_page    = (int) $request->get_param( 'per_page' );
		$current_page = (int) $request->get_param( 'page' );
		$total_pages = max( 1, (int) $query->max_num_pages );
		$response    = rest_ensure_response(
			array(
				'items'      => $items,
				'pagination' => array(
					'page'        => $current_page,
					'per_page'    => $per_page,
					'total_items' => (int) $query->found_posts,
					'total_pages' => $total_pages,
				),
			)
		);
		$response->header( 'X-WP-Total', (string) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );

		return $response;
	}
}
