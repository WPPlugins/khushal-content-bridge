<?php
/**
 * OAuth consent screen. Expects $params, $check and $user from Khushal_Content_Bridge_OAuth::render_consent_page().
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

$khushal_content_bridge_redirect_host = '';
if ( ! is_wp_error( $check ) ) {
	$khushal_content_bridge_parts         = wp_parse_url( $check['redirect_uri'] );
	$khushal_content_bridge_redirect_host = ! empty( $khushal_content_bridge_parts['host'] ) ? $khushal_content_bridge_parts['host'] : ( isset( $khushal_content_bridge_parts['scheme'] ) ? $khushal_content_bridge_parts['scheme'] . '://' : '' );
}
?>
<div class="wrap khushal-content-bridge-wrap">
	<?php // Keeps other plugins' admin notices above the consent card instead of inside it. ?>
	<hr class="wp-header-end">
	<div class="khushal-content-bridge-consent">
		<p class="khushal-content-bridge-eyebrow"><?php esc_html_e( 'Khushal Content Bridge', 'khushal-content-bridge' ); ?></p>

		<?php if ( is_wp_error( $check ) ) : ?>
			<h1><?php esc_html_e( 'This connection cannot continue', 'khushal-content-bridge' ); ?></h1>
			<div class="notice notice-error inline"><p><?php echo esc_html( $check->get_error_message() ); ?></p></div>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=khushal-content-bridge' ) ); ?>"><?php esc_html_e( 'Go to Khushal Content Bridge', 'khushal-content-bridge' ); ?></a></p>
		<?php else : ?>
			<h1>
				<?php
				/* translators: %s: app name supplied by the app. */
				printf( esc_html__( 'Allow “%s” to connect to this site?', 'khushal-content-bridge' ), esc_html( $check['client']['client_name'] ) );
				?>
			</h1>
			<p class="khushal-content-bridge-muted"><?php esc_html_e( 'The app chose this name itself. Only continue if you just started connecting this site from an AI app.', 'khushal-content-bridge' ); ?></p>

			<dl class="khushal-content-bridge-details">
				<div><dt><?php esc_html_e( 'Site', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( home_url( '/' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'After you allow, you return to', 'khushal-content-bridge' ); ?></dt><dd><strong><?php echo esc_html( $khushal_content_bridge_redirect_host ); ?></strong></dd></div>
				<div><dt><?php esc_html_e( 'Approved by', 'khushal-content-bridge' ); ?></dt><dd><?php echo esc_html( $user->display_name ); ?></dd></div>
			</dl>

			<div class="khushal-content-bridge-consent-columns">
				<div>
					<h2><?php esc_html_e( 'The app will be able to', 'khushal-content-bridge' ); ?></h2>
					<ul class="khushal-content-bridge-list">
						<li><?php esc_html_e( 'Read published posts and pages and basic site information', 'khushal-content-bridge' ); ?></li>
						<li><?php esc_html_e( 'Suggest new content and changes, which wait for your approval', 'khushal-content-bridge' ); ?></li>
						<li><?php esc_html_e( 'Check the status of its own suggestions', 'khushal-content-bridge' ); ?></li>
					</ul>
				</div>
				<div>
					<h2><?php esc_html_e( 'It will never be able to', 'khushal-content-bridge' ); ?></h2>
					<ul class="khushal-content-bridge-list">
						<li><?php esc_html_e( 'Approve, publish or delete anything', 'khushal-content-bridge' ); ?></li>
						<li><?php esc_html_e( 'Read drafts, private content, users or settings', 'khushal-content-bridge' ); ?></li>
						<li><?php esc_html_e( 'Run code or change files, plugins or themes', 'khushal-content-bridge' ); ?></li>
					</ul>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="khushal-content-bridge-actions">
				<input type="hidden" name="action" value="khushal_content_bridge_oauth_decision">
				<?php wp_nonce_field( 'khushal_content_bridge_oauth_decision', 'khushal_content_bridge_oauth_nonce' ); ?>
				<?php foreach ( $params as $khushal_content_bridge_key => $khushal_content_bridge_value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $khushal_content_bridge_key ); ?>" value="<?php echo esc_attr( $khushal_content_bridge_value ); ?>">
				<?php endforeach; ?>
				<button type="submit" class="button button-primary button-hero" name="khushal_content_bridge_decision" value="allow"><?php esc_html_e( 'Allow', 'khushal-content-bridge' ); ?></button>
				<button type="submit" class="button button-hero" name="khushal_content_bridge_decision" value="deny"><?php esc_html_e( 'Deny', 'khushal-content-bridge' ); ?></button>
			</form>
			<p class="khushal-content-bridge-muted"><?php esc_html_e( 'You can disconnect the app at any time in Khushal Content Bridge → Dashboard → Connected apps.', 'khushal-content-bridge' ); ?></p>
		<?php endif; ?>
	</div>
</div>
