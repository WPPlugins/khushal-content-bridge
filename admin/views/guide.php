<?php
/**
 * "How to use" guide tab. Expects $khushal_content_bridge_has_token, $oauth_enabled and $mcp_url from the admin page.
 * No secret is ever printed here: token examples use the YOUR_TOKEN placeholder.
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

$khushal_content_bridge_site_url    = untrailingslashit( home_url() );
$khushal_content_bridge_site_host   = (string) wp_parse_url( $khushal_content_bridge_site_url, PHP_URL_HOST );
$khushal_content_bridge_is_local    = in_array( $khushal_content_bridge_site_host, array( 'localhost', '127.0.0.1', '::1' ), true ) || str_ends_with( $khushal_content_bridge_site_host, '.localhost' ) || str_ends_with( $khushal_content_bridge_site_host, '.test' );
$khushal_content_bridge_https_issue = 0 !== strpos( $khushal_content_bridge_site_url, 'https://' ) && ! $khushal_content_bridge_is_local;
$khushal_content_bridge_plain_links = '' === (string) get_option( 'permalink_structure' );
$khushal_content_bridge_json_flags  = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES;

/**
 * Prints a copyable code block.
 *
 * @param string $id   Unique element ID.
 * @param string $code Code to show.
 */
$khushal_content_bridge_snippet = static function ( $id, $code ) {
	?>
	<div class="khushal-content-bridge-snippet-wrap">
		<pre><code id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $code ); ?></code></pre>
		<button type="button" class="button button-small khushal-content-bridge-snippet-copy" data-khushal-content-bridge-copy="#<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy', 'khushal-content-bridge' ); ?></button>
	</div>
	<?php
};

// Option 1: connect by URL and sign in (OAuth).
$khushal_content_bridge_signin = array(
	array(
		'name'  => __( 'Claude (claude.ai, Claude Desktop, Claude mobile)', 'khushal-content-bridge' ),
		'steps' => array(
			__( 'Open Settings → Connectors → Add custom connector.', 'khushal-content-bridge' ),
			__( 'Name: Khushal Content Bridge. URL: paste the MCP server URL above. Click Add.', 'khushal-content-bridge' ),
			__( 'Click Connect. Your WordPress site opens: log in if asked, then click Allow.', 'khushal-content-bridge' ),
		),
		'note'  => __( 'Custom connectors are available on Claude plans that support them. Your site must be reachable on the internet over HTTPS.', 'khushal-content-bridge' ),
	),
	array(
		'name'  => 'ChatGPT',
		'steps' => array(
			__( 'Open Settings → Apps & Connectors → Advanced settings and turn on Developer mode.', 'khushal-content-bridge' ),
			__( 'Click Create (or Add connector). Paste the MCP server URL and choose OAuth as authentication.', 'khushal-content-bridge' ),
			__( 'Your WordPress site opens: log in if asked, then click Allow.', 'khushal-content-bridge' ),
		),
		'note'  => __( 'Developer mode is available on ChatGPT plans that support it. Your site must be reachable on the internet over HTTPS.', 'khushal-content-bridge' ),
	),
	array(
		'name'  => 'Claude Code',
		'code'  => 'claude mcp add --transport http khushal-content-bridge ' . $mcp_url,
		'steps' => array(
			__( 'Run the command above in a terminal.', 'khushal-content-bridge' ),
			__( 'Start Claude Code, type /mcp, select khushal-content-bridge and choose Authenticate. Allow the connection in the browser.', 'khushal-content-bridge' ),
		),
	),
	array(
		'name'  => 'Cursor',
		'code'  => wp_json_encode( array( 'mcpServers' => array( 'khushal-content-bridge' => array( 'url' => $mcp_url ) ) ), $khushal_content_bridge_json_flags ),
		'steps' => array(
			__( 'Add this to ~/.cursor/mcp.json (or Cursor Settings → MCP → Add new MCP server).', 'khushal-content-bridge' ),
			__( 'In Cursor Settings → MCP, click the sign-in (Login) button next to khushal-content-bridge and allow the connection.', 'khushal-content-bridge' ),
		),
	),
	array(
		'name'  => __( 'VS Code (GitHub Copilot)', 'khushal-content-bridge' ),
		'code'  => wp_json_encode(
			array(
				'servers' => array(
					'khushal-content-bridge' => array(
						'type' => 'http',
						'url'  => $mcp_url,
					),
				),
			),
			$khushal_content_bridge_json_flags
		),
		'steps' => array(
			__( 'Save this as .vscode/mcp.json in your project (or run "MCP: Add Server" from the Command Palette).', 'khushal-content-bridge' ),
			__( 'Click Start above the server entry and allow the sign-in. Then use Copilot Chat in Agent mode.', 'khushal-content-bridge' ),
		),
	),
	array(
		'name'  => __( 'OpenAI Codex (CLI / IDE)', 'khushal-content-bridge' ),
		'code'  => "[mcp_servers.khushal-content-bridge]\nurl = \"{$mcp_url}\"",
		'steps' => array(
			__( 'Add this to ~/.codex/config.toml.', 'khushal-content-bridge' ),
			__( 'Run "codex mcp login khushal-content-bridge" in a terminal and allow the connection in the browser.', 'khushal-content-bridge' ),
		),
	),
	array(
		'name'  => 'Gemini CLI',
		'code'  => wp_json_encode( array( 'mcpServers' => array( 'khushal-content-bridge' => array( 'httpUrl' => $mcp_url ) ) ), $khushal_content_bridge_json_flags ),
		'steps' => array(
			__( 'Add this to ~/.gemini/settings.json (merge it with existing settings).', 'khushal-content-bridge' ),
			__( 'In Gemini CLI run "/mcp auth khushal-content-bridge" and allow the connection in the browser.', 'khushal-content-bridge' ),
		),
	),
	array(
		'name'  => 'Windsurf',
		'code'  => wp_json_encode( array( 'mcpServers' => array( 'khushal-content-bridge' => array( 'serverUrl' => $mcp_url ) ) ), $khushal_content_bridge_json_flags ),
		'steps' => array(
			__( 'Add this in Windsurf Settings → Cascade → MCP servers → View raw config, then refresh.', 'khushal-content-bridge' ),
			__( 'If the app does not offer sign-in, use Option 2 below.', 'khushal-content-bridge' ),
		),
	),
);

// Option 2: connection token in a header.
$khushal_content_bridge_bearer  = 'Bearer YOUR_TOKEN';
$khushal_content_bridge_headers = array(
	array(
		'name' => 'Claude Code',
		'code' => 'claude mcp add --transport http khushal-content-bridge ' . $mcp_url . ' --header "Authorization: Bearer YOUR_TOKEN"',
	),
	array(
		'name' => 'Cursor',
		'code' => wp_json_encode(
			array(
				'mcpServers' => array(
					'khushal-content-bridge' => array(
						'url'     => $mcp_url,
						'headers' => array( 'Authorization' => $khushal_content_bridge_bearer ),
					),
				),
			),
			$khushal_content_bridge_json_flags
		),
	),
	array(
		'name' => __( 'VS Code (asks for the token, does not save it in the file)', 'khushal-content-bridge' ),
		'code' => wp_json_encode(
			array(
				'inputs'  => array(
					array(
						'type'        => 'promptString',
						'id'          => 'khushal-content-bridge-token',
						'description' => 'Khushal Content Bridge connection token',
						'password'    => true,
					),
				),
				'servers' => array(
					'khushal-content-bridge' => array(
						'type'    => 'http',
						'url'     => $mcp_url,
						'headers' => array( 'Authorization' => 'Bearer ${input:khushal-content-bridge-token}' ),
					),
				),
			),
			$khushal_content_bridge_json_flags
		),
	),
	array(
		'name' => __( 'OpenAI Codex (reads the token from the KHUSHAL_CONTENT_BRIDGE_TOKEN environment variable)', 'khushal-content-bridge' ),
		'code' => "[mcp_servers.khushal-content-bridge]\nurl = \"{$mcp_url}\"\nbearer_token_env_var = \"KHUSHAL_CONTENT_BRIDGE_TOKEN\"",
	),
	array(
		'name' => 'Gemini CLI',
		'code' => wp_json_encode(
			array(
				'mcpServers' => array(
					'khushal-content-bridge' => array(
						'httpUrl' => $mcp_url,
						'headers' => array( 'Authorization' => $khushal_content_bridge_bearer ),
					),
				),
			),
			$khushal_content_bridge_json_flags
		),
	),
	array(
		'name' => 'Windsurf',
		'code' => wp_json_encode(
			array(
				'mcpServers' => array(
					'khushal-content-bridge' => array(
						'serverUrl' => $mcp_url,
						'headers'   => array( 'Authorization' => $khushal_content_bridge_bearer ),
					),
				),
			),
			$khushal_content_bridge_json_flags
		),
	),
);

$khushal_content_bridge_tools = array(
	array( 'wp_get_site_info', __( 'Site name, URL, WordPress/PHP versions, theme, timezone.', 'khushal-content-bridge' ), __( 'Read', 'khushal-content-bridge' ) ),
	array( 'wp_list_posts / wp_list_pages', __( 'Published posts or pages with search and pagination (posts can filter by category).', 'khushal-content-bridge' ), __( 'Read', 'khushal-content-bridge' ) ),
	array( 'wp_get_post / wp_get_page', __( 'One published post or page, including its raw source and content_hash.', 'khushal-content-bridge' ), __( 'Read', 'khushal-content-bridge' ) ),
	array( 'wp_list_categories / wp_list_media', __( 'Category IDs and Media Library images the AI can use in proposals.', 'khushal-content-bridge' ), __( 'Read', 'khushal-content-bridge' ) ),
	array( 'wp_create_post_proposal / wp_create_page_proposal', __( 'Propose new content, with tags, categories and a featured image. Becomes a draft only after you approve it.', 'khushal-content-bridge' ), __( 'Proposal', 'khushal-content-bridge' ) ),
	array( 'wp_update_post_proposal / wp_update_page_proposal', __( 'Propose changes to the title, content, excerpt, slug, tags, categories or featured image of published content.', 'khushal-content-bridge' ), __( 'Proposal', 'khushal-content-bridge' ) ),
	array( 'wp_list_proposals / wp_get_proposal', __( 'Check proposal status and the review link.', 'khushal-content-bridge' ), __( 'Read', 'khushal-content-bridge' ) ),
	array( 'wp_approve_proposal / wp_reject_proposal', __( 'Never approve or reject. They return the wp-admin review link, because only you can decide.', 'khushal-content-bridge' ), __( 'Read', 'khushal-content-bridge' ) ),
);
?>
<div class="khushal-content-bridge-guide">

	<section class="khushal-content-bridge-card khushal-content-bridge-guide-intro">
		<h2><?php esc_html_e( 'How Khushal Content Bridge works', 'khushal-content-bridge' ); ?></h2>
		<ol class="khushal-content-bridge-flow">
			<li><strong><?php esc_html_e( 'AI reads', 'khushal-content-bridge' ); ?></strong><span><?php esc_html_e( 'Your AI assistant can read published posts and pages.', 'khushal-content-bridge' ); ?></span></li>
			<li><strong><?php esc_html_e( 'AI proposes', 'khushal-content-bridge' ); ?></strong><span><?php esc_html_e( 'It can suggest new content or edits. Nothing changes yet.', 'khushal-content-bridge' ); ?></span></li>
			<li><strong><?php esc_html_e( 'You decide', 'khushal-content-bridge' ); ?></strong><span><?php esc_html_e( 'You approve or reject each proposal here. New content is always a draft.', 'khushal-content-bridge' ); ?></span></li>
		</ol>
		<p class="khushal-content-bridge-muted"><?php esc_html_e( 'The AI can never publish, approve its own proposals, delete content, run code or SQL, or edit files. Nothing else needs to be installed: the MCP server is built into this plugin.', 'khushal-content-bridge' ); ?></p>
	</section>

	<?php if ( $khushal_content_bridge_https_issue || $khushal_content_bridge_plain_links ) : ?>
		<div class="notice notice-warning inline khushal-content-bridge-guide-warning">
			<?php if ( $khushal_content_bridge_https_issue ) : ?>
				<p><strong><?php esc_html_e( 'HTTPS required:', 'khushal-content-bridge' ); ?></strong> <?php esc_html_e( 'This site does not use https://. AI apps need HTTPS to connect securely. Enable HTTPS first.', 'khushal-content-bridge' ); ?></p>
			<?php endif; ?>
			<?php if ( $khushal_content_bridge_plain_links ) : ?>
				<p><strong><?php esc_html_e( 'Permalinks:', 'khushal-content-bridge' ); ?></strong> <?php esc_html_e( 'Your permalinks are set to "Plain", so the MCP URL does not work. Choose any other option in Settings → Permalinks.', 'khushal-content-bridge' ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<section class="khushal-content-bridge-card khushal-content-bridge-step">
		<span class="khushal-content-bridge-step-number">1</span>
		<div class="khushal-content-bridge-step-body">
			<h2><?php esc_html_e( 'Copy your MCP server URL', 'khushal-content-bridge' ); ?></h2>
			<p><?php esc_html_e( 'This is the only address any AI app needs:', 'khushal-content-bridge' ); ?></p>
			<?php $khushal_content_bridge_snippet( 'khushal-content-bridge-guide-url', $mcp_url ); ?>
		</div>
	</section>

	<section class="khushal-content-bridge-card khushal-content-bridge-step">
		<span class="khushal-content-bridge-step-number">2</span>
		<div class="khushal-content-bridge-step-body">
			<h2><?php esc_html_e( 'Option 1 (easiest): add the URL in your AI app and sign in', 'khushal-content-bridge' ); ?></h2>
			<?php if ( ! $oauth_enabled ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Sign-in connections are turned off. Turn them on in Dashboard → Connected apps, or use Option 2.', 'khushal-content-bridge' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'The app opens this site, you log in as an administrator and click Allow. No token to copy. You can disconnect any app later in Dashboard → Connected apps.', 'khushal-content-bridge' ); ?></p>
			<?php foreach ( $khushal_content_bridge_signin as $khushal_content_bridge_index => $khushal_content_bridge_client ) : ?>
				<details class="khushal-content-bridge-client" <?php echo esc_attr( 0 === $khushal_content_bridge_index ? 'open' : '' ); ?>>
					<summary><?php echo esc_html( $khushal_content_bridge_client['name'] ); ?></summary>
					<?php if ( ! empty( $khushal_content_bridge_client['code'] ) ) : ?>
						<?php $khushal_content_bridge_snippet( 'khushal-content-bridge-signin-' . $khushal_content_bridge_index, $khushal_content_bridge_client['code'] ); ?>
					<?php endif; ?>
					<ol>
						<?php foreach ( $khushal_content_bridge_client['steps'] as $khushal_content_bridge_step ) : ?>
							<li><?php echo esc_html( $khushal_content_bridge_step ); ?></li>
						<?php endforeach; ?>
					</ol>
					<?php if ( ! empty( $khushal_content_bridge_client['note'] ) ) : ?>
						<p class="khushal-content-bridge-muted"><?php echo esc_html( $khushal_content_bridge_client['note'] ); ?></p>
					<?php endif; ?>
				</details>
			<?php endforeach; ?>
			<p class="khushal-content-bridge-muted"><?php esc_html_e( 'Menu names in AI apps change often. Look for "Connectors", "MCP servers" or "Custom connector". Any app that supports remote MCP servers with sign-in works the same way.', 'khushal-content-bridge' ); ?></p>
		</div>
	</section>

	<section class="khushal-content-bridge-card khushal-content-bridge-step">
		<span class="khushal-content-bridge-step-number">3</span>
		<div class="khushal-content-bridge-step-body">
			<h2><?php esc_html_e( 'Option 2: connect with the connection token', 'khushal-content-bridge' ); ?></h2>
			<p><?php esc_html_e( 'For apps without sign-in, or for scripts. Generate a token on the Dashboard tab, then replace YOUR_TOKEN below with it.', 'khushal-content-bridge' ); ?></p>
			<?php if ( $khushal_content_bridge_has_token ) : ?>
				<p><span class="khushal-content-bridge-badge is-applied"><?php esc_html_e( 'Token active', 'khushal-content-bridge' ); ?></span> <?php esc_html_e( 'If you no longer have it, regenerate it on the Dashboard tab.', 'khushal-content-bridge' ); ?></p>
			<?php else : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=khushal-content-bridge' ) ); ?>"><?php esc_html_e( 'Generate a token on the Dashboard', 'khushal-content-bridge' ); ?></a></p>
			<?php endif; ?>
			<p><?php esc_html_e( 'Every app needs the same two things: the MCP server URL, and this header:', 'khushal-content-bridge' ); ?></p>
			<?php $khushal_content_bridge_snippet( 'khushal-content-bridge-header', 'Authorization: Bearer YOUR_TOKEN' ); ?>
			<?php foreach ( $khushal_content_bridge_headers as $khushal_content_bridge_index => $khushal_content_bridge_client ) : ?>
				<details class="khushal-content-bridge-client">
					<summary><?php echo esc_html( $khushal_content_bridge_client['name'] ); ?></summary>
					<?php $khushal_content_bridge_snippet( 'khushal-content-bridge-header-' . $khushal_content_bridge_index, $khushal_content_bridge_client['code'] ); ?>
				</details>
			<?php endforeach; ?>
			<p class="khushal-content-bridge-muted"><?php esc_html_e( 'A token saved in a config file stays on your computer. Treat it like a password: never paste it into a chat, email or screenshot. If it leaks, click "Regenerate token".', 'khushal-content-bridge' ); ?></p>
		</div>
	</section>

	<section class="khushal-content-bridge-card khushal-content-bridge-step">
		<span class="khushal-content-bridge-step-number">4</span>
		<div class="khushal-content-bridge-step-body">
			<h2><?php esc_html_e( 'Test it', 'khushal-content-bridge' ); ?></h2>
			<p><?php esc_html_e( 'Ask your AI assistant, for example:', 'khushal-content-bridge' ); ?></p>
			<ul class="khushal-content-bridge-prompts">
				<li>“<?php esc_html_e( 'Use Khushal Content Bridge to show my site info.', 'khushal-content-bridge' ); ?>”</li>
				<li>“<?php esc_html_e( 'List my 5 latest posts.', 'khushal-content-bridge' ); ?>”</li>
				<li>“<?php esc_html_e( 'Write a better excerpt for post 123 and submit it as a proposal.', 'khushal-content-bridge' ); ?>”</li>
				<li>“<?php esc_html_e( 'Create a draft proposal for a new post about website speed tips.', 'khushal-content-bridge' ); ?>”</li>
			</ul>
			<p class="khushal-content-bridge-muted"><?php esc_html_e( 'The first time, your app may ask permission to use the Khushal Content Bridge tools. Allow it.', 'khushal-content-bridge' ); ?></p>
		</div>
	</section>

	<section class="khushal-content-bridge-card khushal-content-bridge-step">
		<span class="khushal-content-bridge-step-number">5</span>
		<div class="khushal-content-bridge-step-body">
			<h2><?php esc_html_e( 'Review proposals', 'khushal-content-bridge' ); ?></h2>
			<p><?php esc_html_e( 'Every change waits for you in Dashboard → Content Proposals (the Khushal Content Bridge menu shows a count). Click a proposal to see Before and Proposed side by side.', 'khushal-content-bridge' ); ?></p>
			<ul class="khushal-content-bridge-list">
				<li><strong><?php esc_html_e( 'Approve and create draft', 'khushal-content-bridge' ); ?></strong> — <?php esc_html_e( 'new content is saved as a draft. Publish it yourself when ready.', 'khushal-content-bridge' ); ?></li>
				<li><strong><?php esc_html_e( 'Approve and apply to live content', 'khushal-content-bridge' ); ?></strong> — <?php esc_html_e( 'changes only the proposed fields of a published post or page, immediately. A backup is saved first.', 'khushal-content-bridge' ); ?></li>
				<li><strong><?php esc_html_e( 'Reject', 'khushal-content-bridge' ); ?></strong> — <?php esc_html_e( 'nothing changes. You can add a note.', 'khushal-content-bridge' ); ?></li>
				<li><strong><?php esc_html_e( 'Restore backup', 'khushal-content-bridge' ); ?></strong> — <?php esc_html_e( 'undoes an approved update, as long as nobody edited the content afterwards.', 'khushal-content-bridge' ); ?></li>
				<li><strong><?php esc_html_e( 'Conflicted', 'khushal-content-bridge' ); ?></strong> — <?php esc_html_e( 'the content changed after the proposal was made, so it was not applied. Ask the AI to read it again and resubmit.', 'khushal-content-bridge' ); ?></li>
			</ul>
		</div>
	</section>

	<section class="khushal-content-bridge-card">
		<h2><?php esc_html_e( 'Available tools', 'khushal-content-bridge' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Tool', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'What it does', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'Type', 'khushal-content-bridge' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $khushal_content_bridge_tools as $khushal_content_bridge_tool ) : ?>
					<tr><td><code><?php echo esc_html( $khushal_content_bridge_tool[0] ); ?></code></td><td><?php echo esc_html( $khushal_content_bridge_tool[1] ); ?></td><td><?php echo esc_html( $khushal_content_bridge_tool[2] ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>

	<section class="khushal-content-bridge-card">
		<h2><?php esc_html_e( 'Troubleshooting', 'khushal-content-bridge' ); ?></h2>
		<table class="widefat striped khushal-content-bridge-trouble">
			<thead><tr><th><?php esc_html_e( 'Problem', 'khushal-content-bridge' ); ?></th><th><?php esc_html_e( 'What to do', 'khushal-content-bridge' ); ?></th></tr></thead>
			<tbody>
				<tr><td><?php esc_html_e( 'The app cannot reach the URL', 'khushal-content-bridge' ); ?></td><td><?php esc_html_e( 'Open the URL in a browser: an "Authentication is required" message means it works. Hosted apps (claude.ai, ChatGPT) cannot reach localhost or sites behind a login or firewall.', 'khushal-content-bridge' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Sign-in page says "Sorry, you are not allowed"', 'khushal-content-bridge' ); ?></td><td><?php esc_html_e( 'Only administrators can allow apps. Log in with an administrator account.', 'khushal-content-bridge' ); ?></td></tr>
				<tr><td><?php esc_html_e( '"This app is not registered" on the sign-in page', 'khushal-content-bridge' ); ?></td><td><?php esc_html_e( 'Start the connection again from the app. Registrations that are not completed within a day are removed.', 'khushal-content-bridge' ); ?></td></tr>
				<tr><td><code>401</code> / <?php esc_html_e( 'token invalid', 'khushal-content-bridge' ); ?></td><td><?php esc_html_e( 'The token was regenerated or revoked, or the app was disconnected. Sign in again or use the new token.', 'khushal-content-bridge' ); ?></td></tr>
				<tr><td><code>403</code> / <?php esc_html_e( 'blocked request', 'khushal-content-bridge' ); ?></td><td><?php esc_html_e( 'A security plugin, firewall or CDN may block /wp-json/khushal-content-bridge/ or the Authorization header. Allow them. With the token, the X-Khushal-Content-Bridge-Token header also works.', 'khushal-content-bridge' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Tools do not appear', 'khushal-content-bridge' ); ?></td><td><?php esc_html_e( 'Restart or refresh the app after adding the server, and check that Khushal Content Bridge is enabled in the app\'s tool list.', 'khushal-content-bridge' ); ?></td></tr>
				<tr><td><?php esc_html_e( '"Too many proposals are waiting for review"', 'khushal-content-bridge' ); ?></td><td><?php esc_html_e( 'Approve or reject pending proposals. At most 50 can wait at once.', 'khushal-content-bridge' ); ?></td></tr>
			</tbody>
		</table>
	</section>

	<section class="khushal-content-bridge-card">
		<h2><?php esc_html_e( 'Security tips', 'khushal-content-bridge' ); ?></h2>
		<ul class="khushal-content-bridge-list">
			<li><?php esc_html_e( 'Only click Allow when you started the connection yourself. Check the app name and where it returns to.', 'khushal-content-bridge' ); ?></li>
			<li><?php esc_html_e( 'Read the Before and Proposed comparison before approving any update. Approving changes live content immediately.', 'khushal-content-bridge' ); ?></li>
			<li><?php esc_html_e( 'Disconnect apps you no longer use in Dashboard → Connected apps.', 'khushal-content-bridge' ); ?></li>
			<li><?php esc_html_e( 'Deactivating Khushal Content Bridge immediately disconnects every app. Your proposals and history are kept.', 'khushal-content-bridge' ); ?></li>
		</ul>
	</section>
</div>
