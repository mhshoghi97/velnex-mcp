=== Velnex MCP ===
Contributors: velnex
Tags: mcp, ai, chatgpt, rest-api, cli
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Secure REST bridge for the Velnex MCP server — manage WordPress from ChatGPT, Cursor, and other AI clients.

== Description ==

Velnex MCP exposes authenticated `/wp-json/velnex/v1/*` endpoints for site info, content edit/search, media sideload, WP-CLI-style commands, draft theme editing, approvals, and WPCode snippets.

Pair with the Velnex MCP Node server running locally or on your machine.

== Installation ==

1. Upload the `velnex-mcp` folder to `/wp-content/plugins/`
2. Activate the plugin
3. Create an Application Password for an Administrator
4. Configure the MCP server with site URL, username, and app password

== Changelog ==

= 1.0.0 =
* Initial release
