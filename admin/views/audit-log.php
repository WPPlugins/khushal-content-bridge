<?php
/**
 * Audit log table partial. Expects $khushal_content_bridge_logs.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;
?>
<table class="widefat striped khushal-content-bridge-log-table">
	<thead><tr><th><?php esc_html_e( 'Time (UTC)', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Proposal', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Event', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'By', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Target', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Note', 'khushal-content-bridge' ); ?></th></tr></thead>
	<tbody>
		<?php foreach ( $khushal_content_bridge_logs as $khushal_content_bridge_log ) : ?>
			<?php
			$khushal_content_bridge_user = $khushal_content_bridge_log['user_id'] ? get_userdata( (int) $khushal_content_bridge_log['user_id'] ) : false;
			$khushal_content_bridge_by   = $khushal_content_bridge_user ? $khushal_content_bridge_user->display_name : ( in_array( $khushal_content_bridge_log['source'], array( 'token', 'mcp-token', 'mcp-oauth' ), true ) ? __( 'AI client', 'khushal-content-bridge' ) : __( 'System', 'khushal-content-bridge' ) );
			?>
			<tr>
				<td><?php echo esc_html( $khushal_content_bridge_log['created_at'] ); ?></td>
				<td><a href="<?php echo esc_url( Khushal_Content_Bridge_Proposals::review_url( $khushal_content_bridge_log['proposal_id'] ) ); ?>">#<?php echo esc_html( $khushal_content_bridge_log['proposal_id'] ); ?></a></td>
				<td><?php echo esc_html( $khushal_content_bridge_log['event_type'] ); ?></td>
				<td><?php echo esc_html( $khushal_content_bridge_by ); ?></td>
				<td><?php echo $khushal_content_bridge_log['target_post_id'] ? '#' . esc_html( $khushal_content_bridge_log['target_post_id'] ) : '&mdash;'; ?></td>
				<td><?php echo esc_html( (string) $khushal_content_bridge_log['note'] ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
