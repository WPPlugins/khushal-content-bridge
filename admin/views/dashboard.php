<?php
/**
 * Khushal Content Bridge dashboard view.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

$khushal_content_bridge_theme    = wp_get_theme();
$khushal_content_bridge_has_token = $auth->has_token();
$khushal_content_bridge_is_ready  = $khushal_content_bridge_has_token || $oauth_enabled;
?>
<div class="wrap khushal-content-bridge-wrap">
	<div class="khushal-content-bridge-header">
		<span class="khushal-content-bridge-logo dashicons dashicons-networking" aria-hidden="true"></span>
		<div class="khushal-content-bridge-header-text">
			<h1><?php esc_html_e( 'Khushal Content Bridge for AI', 'khushal-content-bridge' ); ?> <span class="khushal-content-bridge-version">v<?php echo esc_html( KHUSHAL_CONTENT_BRIDGE_VERSION ); ?></span></h1>
			<p><?php esc_html_e( 'Connect AI apps to WordPress. AI suggests, you approve.', 'khushal-content-bridge' ); ?></p>
		</div>
	</div>
	<?php // WordPress moves admin notices (ours and other plugins') here instead of into the header after its <h1>. ?>
	<hr class="wp-header-end">

	<nav class="nav-tab-wrapper khushal-content-bridge-tabs" aria-label="<?php esc_attr_e( 'Khushal Content Bridge sections', 'khushal-content-bridge' ); ?>">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=khushal-content-bridge' ) ); ?>" class="nav-tab <?php echo 'guide' === $active_tab ? '' : 'nav-tab-active'; ?>"><?php esc_html_e( 'Dashboard', 'khushal-content-bridge' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=khushal-content-bridge&tab=guide' ) ); ?>" class="nav-tab <?php echo 'guide' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'How to use', 'khushal-content-bridge' ); ?></a>
	</nav>

	<?php settings_errors( 'khushal-content-bridge' ); ?>

	<?php
	if ( 'guide' === $active_tab ) {
		require KHUSHAL_CONTENT_BRIDGE_PATH . 'admin/views/guide.php';
		echo '</div>';
		return;
	}
	?>

	<?php if ( ! empty( $new_token ) ) : ?>
		<div class="khushal-content-bridge-token-reveal" role="alert">
			<strong><?php esc_html_e( 'Your new connection token', 'khushal-content-bridge' ); ?></strong>
			<p><?php esc_html_e( 'Store it in your AI client now. For your security, Khushal Content Bridge cannot show it again.', 'khushal-content-bridge' ); ?></p>
			<div class="khushal-content-bridge-copy-row">
				<code id="khushal-content-bridge-token" class="khushal-content-bridge-token-value"><?php echo esc_html( $new_token ); ?></code>
				<button type="button" class="button button-secondary" data-khushal-content-bridge-copy="#khushal-content-bridge-token"><?php esc_html_e( 'Copy token', 'khushal-content-bridge' ); ?></button>
			</div>
		</div>
	<?php endif; ?>

	<div class="khushal-content-bridge-grid">
		<section class="khushal-content-bridge-card khushal-content-bridge-card-wide">
			<div class="khushal-content-bridge-card-heading"><h2><?php esc_html_e( 'Connection', 'khushal-content-bridge' ); ?></h2><span class="khushal-content-bridge-status <?php echo $khushal_content_bridge_is_ready ? 'is-active' : 'is-inactive'; ?>"><?php echo $khushal_content_bridge_is_ready ? esc_html__( 'Ready', 'khushal-content-bridge' ) : esc_html__( 'Not connected', 'khushal-content-bridge' ); ?></span></div>
			<dl class="khushal-content-bridge-details">
				<div><dt><?php esc_html_e( 'MCP server URL', 'khushal-content-bridge' ); ?></dt><dd><span class="khushal-content-bridge-copy-row"><code id="khushal-content-bridge-mcp-url"><?php echo esc_html( $mcp_url ); ?></code> <button type="button" class="button button-small" data-khushal-content-bridge-copy="#khushal-content-bridge-mcp-url"><?php esc_html_e( 'Copy', 'khushal-content-bridge' ); ?></button></span></dd></div>
				<div><dt><?php esc_html_e( 'Sign-in connections (OAuth)', 'khushal-content-bridge' ); ?></dt><dd><?php echo $oauth_enabled ? esc_html__( 'On — apps connect with the URL and your approval', 'khushal-content-bridge' ) : esc_html__( 'Off', 'khushal-content-bridge' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Connection token', 'khushal-content-bridge' ); ?></dt><dd><?php echo $khushal_content_bridge_has_token ? esc_html__( 'Active (stored securely)', 'khushal-content-bridge' ) : esc_html__( 'No active token', 'khushal-content-bridge' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Connect an AI client', 'khushal-content-bridge' ); ?></dt><dd><a href="<?php echo esc_url( admin_url( 'admin.php?page=khushal-content-bridge&tab=guide' ) ); ?>"><?php esc_html_e( 'Open the step-by-step setup guide →', 'khushal-content-bridge' ); ?></a></dd></div>
			</dl>
			<form method="post" class="khushal-content-bridge-actions">
				<?php wp_nonce_field( 'khushal_content_bridge_manage_token', 'khushal_content_bridge_nonce' ); ?>
				<?php if ( $khushal_content_bridge_has_token ) : ?>
					<button class="button button-primary" type="submit" name="khushal_content_bridge_action" value="regenerate"><?php esc_html_e( 'Regenerate token', 'khushal-content-bridge' ); ?></button>
					<button class="button button-link-delete" type="submit" name="khushal_content_bridge_action" value="revoke" data-khushal-content-bridge-confirm="<?php esc_attr_e( 'Revoke the current token? Connected clients will immediately lose access.', 'khushal-content-bridge' ); ?>"><?php esc_html_e( 'Revoke token', 'khushal-content-bridge' ); ?></button>
				<?php else : ?>
					<button class="button button-primary" type="submit" name="khushal_content_bridge_action" value="generate"><?php esc_html_e( 'Generate connection token', 'khushal-content-bridge' ); ?></button>
				<?php endif; ?>
			</form>
		</section>

		<section class="khushal-content-bridge-card">
			<div class="khushal-content-bridge-card-heading"><h2><?php esc_html_e( 'Environment', 'khushal-content-bridge' ); ?></h2></div>
			<dl class="khushal-content-bridge-details">
				<div><dt><?php esc_html_e( 'Plugin version', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( KHUSHAL_CONTENT_BRIDGE_VERSION ); ?></dd></div>
				<div><dt><?php esc_html_e( 'WordPress', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( get_bloginfo( 'version' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'PHP', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( PHP_VERSION ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Active theme', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( $khushal_content_bridge_theme->get( 'Name' ) . ' ' . $khushal_content_bridge_theme->get( 'Version' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Site URL', 'khushal-content-bridge' ); ?></dt><dd><a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( home_url( '/' ) ); ?></a></dd></div>
			</dl>
		</section>
	</div>

	<section class="khushal-content-bridge-card khushal-content-bridge-connections" id="khushal-content-bridge-connections">
		<div class="khushal-content-bridge-card-heading"><h2><?php esc_html_e( 'Connected apps', 'khushal-content-bridge' ); ?></h2><span class="khushal-content-bridge-status <?php echo $oauth_enabled ? 'is-active' : 'is-inactive'; ?>"><?php echo $oauth_enabled ? esc_html__( 'Sign-in on', 'khushal-content-bridge' ) : esc_html__( 'Sign-in off', 'khushal-content-bridge' ); ?></span></div>
		<p class="khushal-content-bridge-muted"><?php esc_html_e( 'Apps you allowed by signing in (for example claude.ai, ChatGPT, Cursor or VS Code). Apps using the connection token are not listed: regenerate or revoke the token to disconnect them.', 'khushal-content-bridge' ); ?></p>
		<?php if ( $connections ) : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'App', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Returns to', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Allowed by', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Connected', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Last used', 'khushal-content-bridge' ); ?></th><th></th></tr></thead>
				<tbody>
					<?php foreach ( $connections as $khushal_content_bridge_connection ) : ?>
						<?php
						$khushal_content_bridge_uris = json_decode( (string) $khushal_content_bridge_connection['redirect_uris'], true );
						$khushal_content_bridge_host = is_array( $khushal_content_bridge_uris ) && $khushal_content_bridge_uris ? wp_parse_url( (string) $khushal_content_bridge_uris[0], PHP_URL_HOST ) : '';
						$khushal_content_bridge_by   = get_userdata( (int) $khushal_content_bridge_connection['user_id'] );
						?>
						<tr>
							<td><strong><?php echo esc_html( $khushal_content_bridge_connection['client_name'] ? $khushal_content_bridge_connection['client_name'] : __( 'Unknown app', 'khushal-content-bridge' ) ); ?></strong></td>
							<td><?php echo esc_html( $khushal_content_bridge_host ? $khushal_content_bridge_host : '—' ); ?></td>
							<td><?php echo esc_html( $khushal_content_bridge_by ? $khushal_content_bridge_by->display_name : '—' ); ?></td>
							<td><?php echo esc_html( get_date_from_gmt( $khushal_content_bridge_connection['granted_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							<td><?php echo $khushal_content_bridge_connection['last_used_at'] ? esc_html( human_time_diff( strtotime( $khushal_content_bridge_connection['last_used_at'] . ' UTC' ) ) . ' ' . __( 'ago', 'khushal-content-bridge' ) ) : esc_html__( 'Not yet', 'khushal-content-bridge' ); ?></td>
							<td>
								<form method="post">
									<?php wp_nonce_field( 'khushal_content_bridge_manage_connections', 'khushal_content_bridge_connections_nonce' ); ?>
									<input type="hidden" name="khushal_content_bridge_grant_id" value="<?php echo esc_attr( $khushal_content_bridge_connection['grant_id'] ); ?>">
									<button class="button button-link-delete" type="submit" name="khushal_content_bridge_connection_action" value="revoke" data-khushal-content-bridge-confirm="<?php esc_attr_e( 'Disconnect this app? It loses access immediately.', 'khushal-content-bridge' ); ?>"><?php esc_html_e( 'Disconnect', 'khushal-content-bridge' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p><?php esc_html_e( 'No apps are connected by sign-in.', 'khushal-content-bridge' ); ?></p>
		<?php endif; ?>
		<form method="post" class="khushal-content-bridge-actions">
			<?php wp_nonce_field( 'khushal_content_bridge_manage_connections', 'khushal_content_bridge_connections_nonce' ); ?>
			<?php if ( $oauth_enabled ) : ?>
				<button class="button" type="submit" name="khushal_content_bridge_connection_action" value="disable" data-khushal-content-bridge-confirm="<?php esc_attr_e( 'Turn off sign-in connections? Apps connected by sign-in stop working, and new apps cannot connect by URL.', 'khushal-content-bridge' ); ?>"><?php esc_html_e( 'Turn off sign-in connections', 'khushal-content-bridge' ); ?></button>
			<?php else : ?>
				<button class="button button-primary" type="submit" name="khushal_content_bridge_connection_action" value="enable"><?php esc_html_e( 'Turn on sign-in connections', 'khushal-content-bridge' ); ?></button>
			<?php endif; ?>
			<?php if ( $connections ) : ?>
				<button class="button button-link-delete" type="submit" name="khushal_content_bridge_connection_action" value="revoke_all" data-khushal-content-bridge-confirm="<?php esc_attr_e( 'Disconnect all signed-in apps?', 'khushal-content-bridge' ); ?>"><?php esc_html_e( 'Disconnect all', 'khushal-content-bridge' ); ?></button>
			<?php endif; ?>
		</form>
	</section>

	<p class="khushal-content-bridge-note"><?php esc_html_e( 'AI clients can read published content and submit proposals. They cannot approve proposals, publish, edit files, execute code, run SQL, install plugins, or perform destructive operations.', 'khushal-content-bridge' ); ?></p>

	<section class="khushal-content-bridge-card khushal-content-bridge-proposals">
		<div class="khushal-content-bridge-card-heading"><h2><?php esc_html_e( 'Content Proposals', 'khushal-content-bridge' ); ?></h2></div>
		<p><?php esc_html_e( 'Only an administrator can approve or reject proposals, here in wp-admin. New content is always created as a draft. Approved updates change the existing content immediately, and a backup is kept so they can be restored.', 'khushal-content-bridge' ); ?></p>

		<ul class="subsubsub khushal-content-bridge-filters">
			<?php
			$khushal_content_bridge_filter_links = array_merge( array( '' ), Khushal_Content_Bridge_Proposals::STATUSES );
			$khushal_content_bridge_filter_count = count( $khushal_content_bridge_filter_links );
			foreach ( $khushal_content_bridge_filter_links as $khushal_content_bridge_index => $khushal_content_bridge_filter ) :
				$khushal_content_bridge_filter_url = add_query_arg( array( 'page' => 'khushal-content-bridge', 'status' => $khushal_content_bridge_filter ), admin_url( 'admin.php' ) );
				$khushal_content_bridge_filter_url = '' === $khushal_content_bridge_filter ? remove_query_arg( 'status', $khushal_content_bridge_filter_url ) : $khushal_content_bridge_filter_url;
				?>
				<li><a href="<?php echo esc_url( $khushal_content_bridge_filter_url ); ?>" class="<?php echo $status_filter === $khushal_content_bridge_filter ? 'current' : ''; ?>"><?php echo '' === $khushal_content_bridge_filter ? esc_html__( 'All', 'khushal-content-bridge' ) : esc_html( ucfirst( $khushal_content_bridge_filter ) ); ?></a><?php echo $khushal_content_bridge_index < $khushal_content_bridge_filter_count - 1 ? ' |' : ''; ?></li>
			<?php endforeach; ?>
		</ul>

		<?php if ( empty( $proposals ) ) : ?>
			<p class="khushal-content-bridge-empty"><?php esc_html_e( 'No proposals found.', 'khushal-content-bridge' ); ?></p>
		<?php else : ?>
			<table class="widefat striped khushal-content-bridge-proposal-table">
				<thead><tr><th><?php esc_html_e( 'ID', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Action', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Target', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Status', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Changes', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Created (UTC)', 'khushal-content-bridge' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $proposals as $khushal_content_bridge_proposal ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( Khushal_Content_Bridge_Proposals::review_url( $khushal_content_bridge_proposal['id'] ) . '#khushal-content-bridge-proposal-detail' ); ?>">#<?php echo esc_html( $khushal_content_bridge_proposal['id'] ); ?></a></td>
							<td><?php echo esc_html( $khushal_content_bridge_proposal['action_type'] ); ?></td>
							<td><?php echo $khushal_content_bridge_proposal['target_post_id'] ? esc_html( get_the_title( $khushal_content_bridge_proposal['target_post_id'] ) . ' (#' . $khushal_content_bridge_proposal['target_post_id'] . ')' ) : '&mdash;'; ?></td>
							<td><span class="khushal-content-bridge-badge is-<?php echo esc_attr( $khushal_content_bridge_proposal['status'] ); ?>"><?php echo esc_html( $khushal_content_bridge_proposal['status'] ); ?></span></td>
							<td><?php echo esc_html( $khushal_content_bridge_proposal['change_summary'] ); ?></td>
							<td><?php echo esc_html( $khushal_content_bridge_proposal['created_at'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $proposal_list['total_pages'] > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $proposal_list['page'],
								'total'   => $proposal_list['total_pages'],
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( is_array( $selected_proposal ) ) : ?>
			<?php $khushal_content_bridge_is_update = $selected_proposal['target_post_id'] > 0; ?>
			<div class="khushal-content-bridge-proposal-detail" id="khushal-content-bridge-proposal-detail">
				<h3>
					<?php
					/* translators: %d: proposal ID. */
					printf( esc_html__( 'Proposal #%d', 'khushal-content-bridge' ), (int) $selected_proposal['id'] );
					?>
				</h3>
				<dl class="khushal-content-bridge-details">
					<div><dt><?php esc_html_e( 'Status', 'khushal-content-bridge' ); ?></dt><dd><span class="khushal-content-bridge-badge is-<?php echo esc_attr( $selected_proposal['status'] ); ?>"><?php echo esc_html( $selected_proposal['status'] ); ?></span></dd></div>
					<div><dt><?php esc_html_e( 'Action', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( $selected_proposal['action_type'] ); ?></dd></div>
					<?php if ( $khushal_content_bridge_is_update ) : ?>
						<div><dt><?php esc_html_e( 'Target', 'khushal-content-bridge' ); ?></dt><dd><a href="<?php echo esc_url( get_permalink( $selected_proposal['target_post_id'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( get_the_title( $selected_proposal['target_post_id'] ) ); ?></a> (#<?php echo esc_html( $selected_proposal['target_post_id'] ); ?>)</dd></div>
					<?php endif; ?>
					<?php if ( $selected_proposal['applied_post_id'] ) : ?>
						<div><dt><?php esc_html_e( 'Result', 'khushal-content-bridge' ); ?></dt><dd><a href="<?php echo esc_url( (string) get_edit_post_link( $selected_proposal['applied_post_id'] ) ); ?>"><?php esc_html_e( 'Open in editor', 'khushal-content-bridge' ); ?></a> (#<?php echo esc_html( $selected_proposal['applied_post_id'] ); ?>)</dd></div>
					<?php endif; ?>
					<?php if ( ! empty( $selected_proposal['approval_note'] ) ) : ?>
						<div><dt><?php esc_html_e( 'Note', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( $selected_proposal['approval_note'] ); ?></dd></div>
					<?php endif; ?>
				</dl>
				<div class="khushal-content-bridge-comparison">
					<div><h4><?php esc_html_e( 'Before', 'khushal-content-bridge' ); ?></h4><pre><?php echo $khushal_content_bridge_is_update ? esc_html( wp_json_encode( $selected_proposal['previous_snapshot'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) : esc_html__( '(new content)', 'khushal-content-bridge' ); ?></pre></div>
					<div><h4><?php esc_html_e( 'Proposed', 'khushal-content-bridge' ); ?></h4><pre><?php echo esc_html( wp_json_encode( $selected_proposal['proposed_fields'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre></div>
				</div>

				<?php
				$khushal_content_bridge_proposed = is_array( $selected_proposal['proposed_fields'] ) ? $selected_proposal['proposed_fields'] : array();
				$khushal_content_bridge_before   = $khushal_content_bridge_is_update && is_array( $selected_proposal['previous_snapshot'] ) ? $selected_proposal['previous_snapshot'] : array();
				$khushal_content_bridge_meta     = array_intersect( Khushal_Content_Bridge_Proposals::META_FIELDS, array_keys( $khushal_content_bridge_proposed ) );
				?>
				<?php if ( $khushal_content_bridge_meta ) : ?>
					<table class="widefat striped khushal-content-bridge-meta-preview">
						<thead><tr><th><?php esc_html_e( 'Field', 'khushal-content-bridge' ); ?></th><?php if ( $khushal_content_bridge_is_update ) : ?><th><?php esc_html_e( 'Before', 'khushal-content-bridge' ); ?></th><?php endif; ?><th><?php esc_html_e( 'Proposed', 'khushal-content-bridge' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $khushal_content_bridge_meta as $khushal_content_bridge_field ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( 'featured_media' === $khushal_content_bridge_field ? __( 'Featured image', 'khushal-content-bridge' ) : ( 'tags' === $khushal_content_bridge_field ? __( 'Tags', 'khushal-content-bridge' ) : __( 'Categories', 'khushal-content-bridge' ) ) ); ?></th>
									<?php
									$khushal_content_bridge_columns = $khushal_content_bridge_is_update ? array( $khushal_content_bridge_before[ $khushal_content_bridge_field ] ?? null, $khushal_content_bridge_proposed[ $khushal_content_bridge_field ] ) : array( $khushal_content_bridge_proposed[ $khushal_content_bridge_field ] );
									foreach ( $khushal_content_bridge_columns as $khushal_content_bridge_value ) :
										?>
										<td>
											<?php
											if ( 'featured_media' === $khushal_content_bridge_field ) {
												$khushal_content_bridge_media = (int) $khushal_content_bridge_value;
												if ( $khushal_content_bridge_media > 0 && wp_attachment_is_image( $khushal_content_bridge_media ) ) {
													echo wp_get_attachment_image( $khushal_content_bridge_media, 'thumbnail' );
													echo '<br>' . esc_html( get_the_title( $khushal_content_bridge_media ) . ' (#' . $khushal_content_bridge_media . ')' );
												} else {
													echo $khushal_content_bridge_media > 0 ? esc_html( '#' . $khushal_content_bridge_media ) : esc_html__( '(none)', 'khushal-content-bridge' );
												}
											} elseif ( 'categories' === $khushal_content_bridge_field ) {
												$khushal_content_bridge_names = array();
												foreach ( (array) $khushal_content_bridge_value as $khushal_content_bridge_cat ) {
													$khushal_content_bridge_term    = get_term( (int) $khushal_content_bridge_cat, 'category' );
													$khushal_content_bridge_names[] = $khushal_content_bridge_term instanceof WP_Term ? $khushal_content_bridge_term->name . ' (#' . $khushal_content_bridge_term->term_id . ')' : '#' . (int) $khushal_content_bridge_cat;
												}
												echo $khushal_content_bridge_names ? esc_html( implode( ', ', $khushal_content_bridge_names ) ) : esc_html__( '(none)', 'khushal-content-bridge' );
											} else {
												$khushal_content_bridge_tags = array_map( 'strval', (array) $khushal_content_bridge_value );
												echo $khushal_content_bridge_tags ? esc_html( implode( ', ', $khushal_content_bridge_tags ) ) : esc_html__( '(none)', 'khushal-content-bridge' );
											}
											?>
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php if ( 'pending' === $selected_proposal['status'] ) : ?>
					<form method="post" class="khushal-content-bridge-actions">
						<?php wp_nonce_field( 'khushal_content_bridge_review_proposal_' . $selected_proposal['id'], 'khushal_content_bridge_proposal_nonce' ); ?>
						<input type="hidden" name="khushal_content_bridge_proposal_id" value="<?php echo esc_attr( $selected_proposal['id'] ); ?>">
						<?php if ( $khushal_content_bridge_is_update ) : ?>
							<button class="button button-primary" type="submit" name="khushal_content_bridge_proposal_action" value="approve" data-khushal-content-bridge-confirm="<?php esc_attr_e( 'Apply these changes to the live content now? A backup will be kept.', 'khushal-content-bridge' ); ?>"><?php esc_html_e( 'Approve and apply to live content', 'khushal-content-bridge' ); ?></button>
						<?php else : ?>
							<button class="button button-primary" type="submit" name="khushal_content_bridge_proposal_action" value="approve"><?php esc_html_e( 'Approve and create draft', 'khushal-content-bridge' ); ?></button>
						<?php endif; ?>
						<label><span class="screen-reader-text"><?php esc_html_e( 'Rejection note', 'khushal-content-bridge' ); ?></span><input type="text" name="khushal_content_bridge_rejection_note" maxlength="500" placeholder="<?php esc_attr_e( 'Optional rejection note', 'khushal-content-bridge' ); ?>"></label>
						<button class="button button-secondary" type="submit" name="khushal_content_bridge_proposal_action" value="reject"><?php esc_html_e( 'Reject', 'khushal-content-bridge' ); ?></button>
					</form>
				<?php elseif ( ! empty( $selected_proposal['can_restore'] ) ) : ?>
					<form method="post" class="khushal-content-bridge-actions">
						<?php wp_nonce_field( 'khushal_content_bridge_review_proposal_' . $selected_proposal['id'], 'khushal_content_bridge_proposal_nonce' ); ?>
						<input type="hidden" name="khushal_content_bridge_proposal_id" value="<?php echo esc_attr( $selected_proposal['id'] ); ?>">
						<button class="button button-secondary" type="submit" name="khushal_content_bridge_proposal_action" value="restore" data-khushal-content-bridge-confirm="<?php esc_attr_e( 'Restore the content as it was before this proposal was applied?', 'khushal-content-bridge' ); ?>"><?php esc_html_e( 'Restore backup', 'khushal-content-bridge' ); ?></button>
					</form>
				<?php endif; ?>

				<?php if ( ! empty( $selected_logs ) ) : ?>
					<h4><?php esc_html_e( 'History', 'khushal-content-bridge' ); ?></h4>
					<?php $khushal_content_bridge_logs = $selected_logs; require KHUSHAL_CONTENT_BRIDGE_PATH . 'admin/views/audit-log.php'; ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</section>

	<section class="khushal-content-bridge-card khushal-content-bridge-audit">
		<div class="khushal-content-bridge-card-heading"><h2><?php esc_html_e( 'Recent activity', 'khushal-content-bridge' ); ?></h2></div>
		<?php if ( empty( $recent_logs ) ) : ?>
			<p class="khushal-content-bridge-empty"><?php esc_html_e( 'No activity yet.', 'khushal-content-bridge' ); ?></p>
		<?php else : ?>
			<?php $khushal_content_bridge_logs = $recent_logs; require KHUSHAL_CONTENT_BRIDGE_PATH . 'admin/views/audit-log.php'; ?>
		<?php endif; ?>
	</section>
</div>
