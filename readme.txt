=== Khushal Content Bridge for AI ===
Contributors: khushal1995
Tags: mcp, ai, oauth, rest-api, content
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.5.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, ChatGPT, Cursor and other AI apps to WordPress with a built-in MCP server. AI suggests, you approve.

== Description ==

Khushal Content Bridge for AI turns your WordPress site into a secure **Model Context Protocol (MCP) server**. Paste one URL into your AI app, sign in, click Allow, and the AI can read your published posts and pages and suggest new content or edits.

Nothing changes on your site until an administrator approves it. AI apps can never approve, publish, delete, run code or SQL, edit files, or read drafts, private content, users or settings.

**No extra software.** The MCP server is built into the plugin. There is nothing to install on your computer.

= Works with =

Any app that supports remote MCP servers, for example:

* Claude (claude.ai, Claude Desktop, Claude mobile, Claude Code)
* ChatGPT (developer mode connectors)
* Cursor, VS Code (GitHub Copilot), Windsurf
* OpenAI Codex, Gemini CLI

Apps connect by **signing in** (OAuth 2.1 with PKCE: you approve the app on a consent screen in wp-admin) or with a **connection token** sent in the `Authorization: Bearer` header. The **How to use** tab shows ready-to-copy settings for each app.

= What the AI can do =

* Read site info and published, non-password-protected posts and pages (search, pagination, categories).
* Propose new posts and pages. Approved proposals become **drafts**; you publish them yourself.
* Propose changes to the title, content, excerpt or slug of published content.
* Set tags, categories (existing ones) and a featured image (an image already in the Media Library) on new and existing posts, and a featured image on pages.
* List categories and Media Library images to pick from.
* Check the status of its own proposals. Proposals from other connected apps are not visible to it.

= You stay in control =

* Every proposal is reviewed in **Khushal Content Bridge → Content Proposals** with a before/after comparison.
* Updates are checked for conflicts: if the content changed after the AI read it, nothing is applied.
* A backup is saved before every update, and you can restore it with one click.
* Every step is recorded in an audit history.
* See and disconnect signed-in apps in **Connected apps**, or turn sign-in connections off entirely.

== Installation ==

1. Install and activate Khushal Content Bridge for AI from **Plugins → Add New**, or upload the `khushal-content-bridge` folder to `/wp-content/plugins/`.
2. Make sure your site uses HTTPS and that permalinks are not set to "Plain".
3. Open **Khushal Content Bridge → How to use**, copy your MCP server URL, and follow the steps for your AI app.

== Frequently Asked Questions ==

= What is my MCP server URL? =

`https://your-site.com/wp-json/khushal-content-bridge/v1/mcp`. It is also shown on the Khushal Content Bridge dashboard with a Copy button.

= Can the AI publish or delete content? =

No. The AI can only submit proposals. Only an administrator can approve them, in wp-admin. Approved new content is always created as a draft.

= Who can connect an app? =

Only administrators can allow an app on the sign-in screen or create the connection token.

= Does it work on localhost? =

Desktop and IDE apps (Claude Code, Cursor, VS Code, Codex, Gemini CLI) can connect to a local site. Hosted apps such as claude.ai and ChatGPT need a site that is reachable on the internet over HTTPS.

= My security plugin or firewall blocks the connection =

Allow requests to `/wp-json/khushal-content-bridge/` and the `Authorization` header. With the connection token you can also use the `X-Khushal-Content-Bridge-Token` header.

= Does Khushal Content Bridge send my data anywhere? =

No. Khushal Content Bridge does not contact any external service. Data is only sent to the AI apps you connect, when they request it.

== Screenshots ==

1. Dashboard: connection status, connected apps and content proposals.
2. How to use: how the plugin works and your MCP server URL.
3. Step-by-step sign-in setup for Claude, ChatGPT, Cursor, VS Code and other apps.
4. Setup with a connection token, and example prompts to test it.

== Privacy ==

Khushal Content Bridge does not call external services and does not track users. It stores, in your WordPress database:

* Content proposals and their audit history (who approved, when).
* Registered apps (the name and return address the app supplies) and hashed sign-in tokens, with the user who allowed them and when they were last used.
* A hash of the connection token.

Secrets (tokens, codes, client secrets) are stored only as keyed hashes. Uninstalling Khushal Content Bridge (deleting it from the Plugins screen) removes all of this data.

== Security ==

* Connection tokens and OAuth tokens are created from cryptographically secure random bytes; only keyed hashes are stored.
* OAuth 2.1: PKCE (S256) required, single-use authorization codes, 1-hour access tokens, rotating refresh tokens with reuse detection, exact redirect URI matching.
* Sign-in tokens stop working immediately when the app is disconnected, sign-in is turned off, or the approving user loses administrator rights.
* Browser requests from other websites are refused.

== Developers ==

MCP endpoint: `POST /wp-json/khushal-content-bridge/v1/mcp` (Streamable HTTP, JSON responses, stateless; protocol versions 2024-11-05 to 2025-11-25).

OAuth discovery: `/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server` and `/wp-json/khushal-content-bridge/v1/oauth/protected-resource`.

Token-protected REST routes (header `X-Khushal-Content-Bridge-Token`): `/wp-json/khushal-content-bridge/v1/site`, `/posts`, `/posts/{id}`, `/pages`, `/pages/{id}`, `/categories`, `/media`, `/proposals`, `/proposals/{id}` (own proposals only), `POST /proposals/posts`, `/proposals/posts/{id}`, `/proposals/pages`, `/proposals/pages/{id}`.

Filters:

* `khushal_content_bridge_max_pending_proposals` – maximum number of pending proposals (default 50).
* `khushal_content_bridge_allowed_origins` – browser origins allowed to call the MCP endpoint (default: this site).

== Changelog ==

= 0.5.3 =
* Security: a sign-in code or refresh token can now be exchanged only once, even when several requests use it at the same moment.

= 0.5.2 =
* First public release under the name Khushal Content Bridge for AI.
* AI apps connect with a sign-in (OAuth 2.1 with PKCE) or a connection token, read published content and submit proposals that an administrator reviews.
* Each connected app can only see the proposals it submitted itself.
