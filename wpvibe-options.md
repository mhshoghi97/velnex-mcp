WPVibe
WPVibe connects ChatGPT to self-hosted WordPress sites so users can manage content, inspect plugins and themes, upload media, run safe WordPress admin commands, use plugin abilities, and build draft themes through conversation. It includes tested WordPress skills and playbooks for Gutenberg, Elementor, SeedProd, classic themes, editable fields, design, and SEO audits, plus one-click authorization, permission-checked tools, and draft-preview-publish workflows so changes are visible and reviewable before risky actions.
App

Write19
code_snippet
Create, update, turn off or delete a code snippet on a connected WordPress site via the WPCode plugin (free; WPCode must be installed and active on the site — if it is not, ask the user to install it themselves; that installation is their opt-in to snippet-based code). WPVibe checks for WPCode before asking the user for approval, and a site without it gets a clear refusal here rather than a failed approval. The snippet is always written disabled, and only the user can enable it, in wp-admin (WPCode runs its own fatal-error check when they do); you cannot activate or re-activate snippets. action="deactivate" turns off a snippet WPVibe created with no approval (turning it off loses nothing; the user can turn it back on in WPCode); a site that cannot do that yet returns an error, and the user turns it off in WPCode. action="delete" turns it off and moves it to WPCode's trash (restorable there) when its code is unchanged since WPVibe wrote it, after the user approves in the browser panel (unless the site owner turned on "Dangerously bypass approvals"). Both need only id, need WPVibe plugin 1.20.4 or newer, and are refused for snippets the user created. On sites with WPVibe plugin 1.19.2+, a create (up to 10 per site per 30 minutes) and an edit to a disabled snippet WPVibe created (unchanged since, same code_type) are saved immediately with no approval prompt, because enabling is the user's review: the result includes an enable_url, and you must give it to the user and tell them to review and enable the snippet. Every other write (an enabled snippet, a snippet the user wrote or edited, a code_type change, older plugins) needs the user's explicit approval in a browser panel that shows the exact code, type, and location; nothing is written until they approve, and the approved result (via check_approval_status) includes the enable_url. If the user ticked "remember for this session" when approving an edit to (or the create of) a snippet, further edits to that same snippet run without a new panel for the rest of the session; any other snippet still asks. code: exact snippet body. For code_type="php" do NOT include the <?php opening tag (WPCode adds the execution context); "universal" keeps its <?php ... ?> tags; html/js/css/text are raw markup (literal <script> tags are fine here, unlike run_wp_cli). location must be one of WPCode's registered location slugs — common Lite slugs: everywhere, frontend_only, admin_only, on_demand (shortcode-style), site_wide_header, site_wide_body, site_wide_footer, before_post, after_post, before_content, after_content, before_paragraph, after_paragraph, before_excerpt, after_excerpt, between_posts, archive_before_post, archive_after_post, admin_head, admin_footer. An invalid slug returns the site's valid list. insert_method="auto" runs the snippet at the location once enabled; "shortcode" returns a literal [wpcode id=N] to embed in content instead (pairs with location="on_demand"). action="update" edits an existing snippet (requires id and the full new code; when title, code_type or location is left out, those and insert_method keep their stored values) and can change code/title/type/location but never turns a snippet ON: html/js/css/text snippets keep their current on/off state, while an update to a php/universal snippet always lands disabled — the user must re-enable it via enable_url (WPCode re-checks the edited code then). code_type values blocks and scss require WPCode Pro and are not supported here.

connect_site
Connect a WordPress site. Call with just site_url first — returns a one-click authorization link the user opens in their browser to approve (like Jetpack). Only pass auth if the user explicitly provides credentials. After connecting, the site stays linked to the user account.

create_classic_theme
Create a new classic theme as a draft. Requires WPVibe plugin 1.17.2 or later, verified through a fresh authenticated safety check. Existing drafts are preserved: if one exists, continue editing it or ask the user how to handle it after saving a separate backup. Discarding or publishing a draft merely to make creation succeed loses that work. Use this standalone tool; batch creation is blocked.

Scaffolds style.css, index.php, functions.php, header.php, and footer.php into a draft directory: a complete, previewable starting point. Refine these and add single.php, page.php, etc. as needed. Use write_file/edit_file to build the theme, get_preview_url to preview, and publish_draft_theme to go live.

create_draft_theme
Clone the active theme into a sandboxed draft for safe editing. All file operations (read_file, edit_file, write_file, delete_file, search_files, list_files) are scoped to the draft.

Usage:

File operations need a draft to exist; without one they fail.
The live site is never touched until you explicitly call publish_draft_theme.
Only one draft can exist at a time per site.
delete_draft_theme
Delete the draft theme and discard all changes. The live theme is unaffected.

Usage:

Use this to cancel an editing session or start over.
This is irreversible — all draft changes are lost.
delete_file
Delete a file from the draft theme. Cannot delete files outside the draft theme directory.

Usage:

This is destructive and cannot be undone within the draft session.
Only deletes files in the draft — the live theme is never touched until you publish.
If you're unsure, use read_file to inspect the file first.
edit_file
Replace exact text in a draft theme file. The plugin runs str_replace server-side: send old_content + new_content and the file content stays on the server.

Usage:

If you already know the exact text to find (you wrote it this session, you're doing a known token swap, the user gave you the value), call edit_file directly. No read_file needed — the file content does not need to be in your context.
If you do not know the exact text, use search_files or a narrow read_file range first, then copy the exact current text into old_content.
old_content must match exactly once. On no_match, re-read or search for the current text before retrying. On multiple_matches, add surrounding context to make it unique.
When pulling text from a read_file response, preserve the exact indentation (tabs/spaces) as it appears AFTER the line number prefix (number + tab). Never include the line number prefix in old_content or new_content.
For creating new files or full rewrites, use write_file instead.
navigate
Navigate the user's browser to a specific URL on their WordPress site. ONLY use this when the user explicitly asks to go somewhere (e.g., "show me the homepage", "take me to the about page"). Not needed after creating or updating content: the live reload system automatically notifies the user of changes with a toast notification.

publish_draft_theme
Publish the draft theme. It is visible to all visitors immediately. What publishing does depends on the draft:

A draft of the live theme (create_draft_theme) replaces the live theme in place. The plugin backs up the previous live version first (theme files only, not the database), and the publish reply says where:
Newer plugins keep it as a zip under uploads, put back with run_wp_cli "theme restore-backup <slug>" when the user asks to undo the publish; running it again undoes the restore. A -wpvibe-backup folder that reply names is only the publish's temporary copy, not the backup.
Older plugins keep it as the <slug>-wpvibe-backup theme folder: the previous live version kept for rollback, replaced on the next publish; deleting it removes the rollback, so it stays unless the user asks for it to go.
A new theme made with create_classic_theme (classic or block) is installed under its own slug and activated. It replaces no theme and makes no backup: the previous theme stays installed, and rolling back is activating it again (run_wp_cli "theme activate <previous theme>").
Usage:

Publishing is the user's call: it follows their preview (via get_preview_url) AND their explicit publish / go live / ship it. "Build me a site" is not that approval, and "looks good" alone is not either; one question to the user settles it before this call.
Publishing is also preceded by the user confirming a recent backup. A known backup plugin among the active plugins (Duplicator, UpdraftPlus, BackWPup, Solid Backups, BlogVault) is the natural tool for a fresh one; without one, a host-level backup or a backup plugin the user installs. Installing a backup plugin is the user's step, not the assistant's. Whether to take one is the user's choice: a user who knowingly declines a backup (a new or test site, or a host backup not ready yet) and explicitly says to publish without one has made it. The classic-themes skill has the full pre-publish checklist.
Saved Site Editor customizations of the live theme (templates, template parts, global styles with real styles) for parts the draft also provides are not in the preview. Publish sets them aside by default (kept and restorable; the reply gives the restore commands), so they no longer override the published files. saved_customizations "keep" is for when the user asks to keep them. get_preview_url lists them ahead of time.
remove_site
Remove a WordPress site from your account. Deletes the stored credential and attempts to revoke the Application Password on the site. Use list_sites first to see your registered sites. Pass the site URL to remove.

request_upload
Give the user a first-party way to upload one or more images from their own device.

Use this when the user wants to use images they have locally (they dropped some in chat, or referred to "this photo / my logo / these screenshots") rather than ones found via search_images. Do NOT re-host the user's images on an external service to make URLs — that's unreliable and leaks their files. Call request_upload instead.

Flow:

Call request_upload. On hosts that support MCP Apps it shows an inline drag-and-drop panel; elsewhere it returns a link to share with the user.
The user picks their image(s). Poll check_upload with the returned upload_id until it reports the images are ready and gives you a staging URL for each.
Pass each staging URL to upload_media to add it to the WordPress media library.
One request handles a batch (up to several images). The link/panel expires in 30 minutes.

rest_api
Call any WordPress REST API endpoint on a connected site. Supports GET, POST, PUT, and DELETE. For GET list endpoints, content is excluded by default to save context. Set fields="all" to get the full response, or fields="id,title,content" to pick specific fields. TIP: If unsure which endpoints exist, first GET / to see available namespaces, then GET /wp/v2/types to see registered post types. Safety: DELETE always moves to trash (force=true is stripped). New posts/pages default to draft unless status is explicitly set. WooCommerce product and variation updates (PUT /wc/v3/products/{id}, variations, and batch update[] items) replace the whole attributes, categories, tags and images lists with whatever you send, so GET the product first and send the full list with your change merged in; a body that would drop existing entries is refused unless it carries "wpvibe_replace": true. Reference: https://developer.wordpress.org/rest-api/reference/

EDITING LARGE TEXT FIELDS: do NOT GET the whole field, edit it in your context, and PUT it all back; that round-trips the entire value through the conversation twice. Patch it server-side instead. POST /wpvibe/v1/content/edit with body {"target_type":"post"|"meta"|"option", ...locator, "old_content":"<exact snippet>","new_content":"<replacement>"}. The plugin runs a match-once str_replace and the value never enters your context. Locators. Post body: {"target_type":"post","post_id":123,"field":"post_content"} (or post_excerpt/post_title). Meta: {"target_type":"meta","post_id":123,"meta_key":"_key"}. Option: {"target_type":"option","option_name":"name"}. PAGE-BUILDER CONTENT: where a builder stores a page dictates the edit path. Elementor: visible text lives in postmeta _elementor_data (a JSON blob), not post_content — the meta locator works on it ({"target_type":"meta","post_id":123,"meta_key":"_elementor_data"}): Elementor authorizes its own keys for anyone who can edit the post, and on WPVibe plugin 1.17.3+ an Administrator account can read and edit any protected (underscore-prefixed) key this way. A meta_forbidden on an Administrator connection means the site runs an older plugin (update it) or the owning plugin refused the key through its auth callback (use that plugin's own write path); neither is a reason for raw SQL. Divi: layouts live in post_content (Divi 4 shortcodes or Divi 5 wp:divi/* blocks) — use the post locator for text edits; write NEW Divi content as Divi 4 shortcodes, never hand-authored wp:divi/* block JSON (Divi 5 converts shortcodes itself). Beaver Builder, Bricks, Breakdance: serialized/enveloped data with their own save routes (/wpvibe/v1/<builder>/save-page) — load that builder's skill; generic edits corrupt them. Search first: content/search snippets arrive correctly JSON-escaped, paste them verbatim as old_content and keep new_content escaped the same way (" for quotes, / for slashes) or the layout will corrupt. Builder content edited via run_wp_cli db query REPLACE or search-replace bypasses the builder's validation and every SQL statement needs a separate user approval; content/edit needs none. To find the exact old_content without reading the whole field, POST /wpvibe/v1/content/search with the same locator + {"pattern":"..."}; it returns only matching snippets. Snippets are prefixes cut at 400 chars (context lines at 200): paste them VERBATIM as old_content; never extend one from memory or stitch old_content from context lines. Search matches byte-literally (no curly-quote leniency), so a zero-result search may just mean quote-style mismatch: retry with a shorter fragment avoiding quotes/apostrophes. By default old_content must match exactly once (match-once safety). To change a string that appears many times, do NOT fall back to a full GET+PUT rewrite: add "replace_all":true to swap every occurrence in one call (the response reports how many were replaced), and add "whole_word":true to avoid substring hits (e.g. replace_all "blue" without touching "bluer"). On multiple_matches you therefore have two options: add surrounding context to target one, or set replace_all=true. On no_match, search again and paste a snippet verbatim; do not rebuild the text from memory or from rendered HTML. Requires the content_edit feature flag in site_info; if absent (older plugin) or the route returns rest_no_route, fall back to GET+edit+PUT and tell the user to update the WPVibe plugin. Serialized PHP values are refused; JSON and plain text are fine.

run_ability
Execute a WordPress Abilities API ability by name on a connected site. First use discover_abilities to see what is available, then run any ability. The HTTP method is derived from the ability's annotations: readonly => GET, destructive AND idempotent => DELETE, otherwise POST. The wrapper always fetches the ability metadata server-side to verify the annotations; the readonly/destructive/idempotent flags are optional fallback hints used only if that fetch fails. Abilities the author annotated destructive return a browser approval link instead of running: the user approves there and the ability executes on approval, so surface the link and do not retry the call while approval is pending.

run_wp_cli
Run a WP-CLI command on a connected WordPress site via native PHP APIs (no wp-cli binary needed). This is not a shell: do not use pipes, redirects, &&, ;, backticks, or command substitution. eval and eval-file are not available on any site or plugin version (the emulator never runs PHP); do not probe for them. For PHP that must run on the site use code_snippet. Quoting: single quotes keep every byte and an apostrophe inside them is written '''; inside double quotes " and \ are escapes and other backslashes are literal; an escaped space is not supported, so quote any value that contains spaces. Run "help" for the complete supported-command catalog (name, tier, usage) or "help <family>" to filter it; "cli info" identifies the emulator. Coverage highlights: plugin + theme management (list/install/update/activate/uninstall/delete, verify-checksums), posts + meta, terms (term create/update/delete; post term set/add/remove with --by=slug|id), menus (menu create; menu item add-custom/add-post/add-term/update/delete; menu location assign), options (get/pluck/update/patch for nested keys), users (list/get/create/update/delete, set-role/add-role/remove-role) + user meta (get/list/add/update/delete), roles & capabilities (cap add/remove, role create/delete/reset, user add-cap/remove-cap), theme mod set, rewrite structure, search-replace (serialized-data-aware), maintenance-mode status (core file, drop-in, and maintenance-plugin detection), cron (event list/run/delete, cron test), cache purge (auto-detects LiteSpeed, WP Rocket, W3TC, and other cache plugins), config get, core verify-checksums, db query. db query: SELECT runs immediately (use {prefix} for the table prefix and --limit=N, default 100, max 1000). Mutating SQL (UPDATE/DELETE/INSERT/etc.) is also supported but requires approval and previews the affected-row count first; it is single-statement only and bypasses WordPress hooks, caches, and the owning plugin's business logic (validation, timezone conversion, cache invalidation), so prefer the WP commands above (e.g. post update). Before writing data whose writes should run a plugin's own code, whether in its custom tables ({prefix}edd_* etc.) or in core tables (a plugin's CPTs, their meta, its options), call discover_abilities first: if the plugin exposes a matching ability, run_ability is the correct write path because it runs that logic. Reach for raw mutating SQL only when no WP command and no ability fits, such as unmanaged plugin tables or bulk cross-table cleanup. Bulk ops: post update, post delete, user delete, plugin uninstall, plugin update, theme delete, and cron event run/delete accept multiple IDs/slugs in one command (e.g. "post delete 12 15 33"); get IDs first with "post list --format=ids". plugin update also takes --all [--exclude=<slugs>] [--dry-run] to update everything with a pending update in one confirmed call (requires plugin 1.9.1+). Approval is gated on irreversibility, not count: reversible ops run freely at any scale (post delete = trash/restorable, post update = keeps a revision), while permanent or security-boundary ops confirm first — post delete --force, user delete, term delete, plugin uninstall, theme delete, option delete (except wpvibe_task_* temp options and transients), mutating db query, live search-replace, role & capability edits, user password/email/admin-role changes, and cron event run/delete. When such an op names several targets the approval screen enumerates them and offers a session bypass for repeated ops. All output is JSON. Two confirmation shapes: (1) plugin/theme install and update return requires_confirmation — retry the same command with confirm_write=true after the user agrees; (2) irreversible ops return a browser approval link — the user approves there, and confirm_write does not bypass it. search-replace --dry-run is a free read and needs no approval. Reference: https://developer.wordpress.org/cli/commands/

save_skill
Save, update, or delete one of the user's own WPVibe skills — reusable instructions that every future conversation can load via load_skill, on any AI app connected to their WPVibe account.

Save a skill when a conversation establishes something worth remembering: a workflow the user will repeat ("how we publish a weekly post"), a site convention ("our brand colors and tone"), or a correction they'd otherwise have to re-explain. When you notice one of these, offer to save it — don't wait to be asked, but do get a yes before saving.

Write the body as instructions to a future AI session: concrete steps, tool names, exact values. Include only what the user confirmed, not guesses.
description (max 200 chars) is how the skill gets found later — lead with the words the user would use.
Bulky reference material (a schema, a long template, a style guide) goes in resources, not the body: it loads only when a session asks for it by key.
Update by saving to the same name. Delete with delete: true. Max 100 skills per account.
start_fleet_job
THE tool for updating plugins, themes, or WordPress core across one or many connected sites, AND for large bulk deletions (more than ~25 users, posts, or comments) that would time out inline, AND for clearing all spam, trashed, or pending comments on one or many sites: it starts a background fleet job that runs server-side after this call returns (nothing blocks the chat). Strongly prefer this over looping run_wp_cli plugin/theme update per site, and over a single huge run_wp_cli user/post/comment delete - the job chunks the work, survives the relay timeout, and survives the conversation ending. Each site is processed one step at a time with a dry-run recheck before every update, a version verification after it, and per-site halt on failure so one broken site never stops the rest. Comment cleanup: {"kind":"bulk_cli","family":"comment_delete","status":"spam"} deletes every spam comment on each listed site (the job counts them itself with comment count, deletes oldest first, and shows the per-site count on the approval page); no ids needed, works across many sites in one job. Do not enumerate spam ids with comment list for this. Long mechanical write lists (meta updates, term assignments, option writes, flag-only post updates, product field updates; anything you have already fully authored): {"kind":"command_list","commands":["post meta update 12 _yoast_wpseo_title \"...\"", "..."]} runs them server-side one call each, survives the daily-cap pause and the conversation ending, and returns per-command receipts with the failed commands listed so you can retry those inline. One site per job, up to 2000 commands. Approval-gated commands (deletes with --force, mutating SQL, live search-replace, role changes) fail individually with needs_approval; run those inline instead, and never put five or more of them in a row: after 5 consecutive gated commands the rest of the list is skipped unrun. The same happens after 5 consecutive commands failing with the same error (including protected-meta refusals for different keys): fix the shape, then re-run the remainder. Lists also stop after 10 consecutive unsuccessful commands or 15 unsuccessful commands among the last 20 completed commands. Completed changes and receipts are preserved; review failures and verify unknown outcomes before submitting the remaining work as a new job. Not for authoring content one post at a time: write the content first, then list the commands. Two-phase: call once to get the plan + estimated call cost (each background step spends from the account's normal daily call allowance), then repeat with confirm=true to start. Jobs containing core_update steps pause for a browser approval before touching core; the job's status URL is where the user approves. Poll progress with check_approval_status({ op_id: "<fleet job id starting with fj_>" }), and the returned status URL belongs in the user-visible reply: it is the live progress page and works on every client. Sites already covered by an active fleet job are refused (per-site lock). Steps default to everything with an available update; pass explicit target slugs to update only those.

upload_media
Upload an image from a URL to the WordPress media library. Downloads the image server-side and adds it as a media attachment.

Usage:

Use this after search_images to permanently add images to WordPress (hotlinks may break).
Returns the attachment ID and local URL for use in posts, pages, or theme templates, plus a ready-to-paste core/image block. Paste that block as-is into block content: hand-written image blocks with extra <img> attributes (width, height, loading, srcset, extra classes) open as invalid in the editor.
Set alt_text for accessibility — it's used in the img alt attribute.
post_id sets the image as that post's featured image, works for any post type, and is verified before this tool reports success. It replaces whatever featured image the post had. Omit it for gallery or in-content images: passing the same post_id across several uploads leaves only the last one featured.
If the source URL refuses the download (401, 403, 404, 429, hotlink protection), do not retry it: use search_images for a real image, or request_upload so the user uploads the file from their device, or, for a file already on this site, its media library URL. If the host itself blocks or caps outbound downloads, use the original image URL temporarily or ask the user to upload the image in wp-admin.
SVG is accepted and sanitized before it is added (scripts, event handlers, external references and embedded HTML are removed); an SVG that cannot be cleaned is refused, so use PNG or WebP for it.
url must be a public http(s) URL. A file in your own sandbox (e.g. /mnt/data/...) or a data: URI cannot be fetched by WordPress: use request_upload for those.
use_usage_reset
Spend one of the user's banked WPVibe usage resets, which clears their rolling 24-hour usage count right away. Call only when the user asks to use a reset (for example "use my reset"). It acts on the signed-in account only. While the account has used less than 80% of its daily calls, it reports the usage, the limit and the banked balance and spends nothing, unless confirm is true.

write_file
Create a new file or fully overwrite an existing file in the draft theme. For surgical edits to existing files, use edit_file instead — it is more token-efficient and less error-prone.

Usage:

Allowed extensions: .php, .css, .js, .json, .html, .txt, .svg
SVG files are sanitized before saving (scripts, event handlers, external references and embedded HTML are removed, and the response says what was removed). An SVG that cannot be cleaned is refused; use PNG or WebP via upload_media instead.
PHP files are syntax-checked before saving — if syntax is invalid the write is rejected.
Overwriting an existing file replaces its whole content, so a read_file of the current content comes first; edit_file is the smaller change for small edits.

Read18
audit_page
Run a Google PageSpeed Insights (Lighthouse) audit on a public URL. Covers four categories — you choose which to run: performance (default), accessibility, best-practices, seo. Returns each category's score plus the actionable items to fix.

Pick categories based on what the user asked:

"why is my site slow / speed check" → performance (Core Web Vitals, field data, opportunities + diagnostics).
"accessibility / a11y / WCAG / screen-reader" → accessibility (missing alt text, form labels, contrast, heading order — all fixable via edit_file / rest_api_write / content edits).
"best practices / security / console errors" → best-practices.
"on-page SEO basics" → seo (for a deep SEO audit, use the seo-audit skill instead — this is only Lighthouse's shallow checks).
General "audit / health check my site" → run all four.
Each item carries a stable audit id, and most are fixable from here. Performance → theme <head> edits (render-blocking/preload), image re-upload, culprit plugin via site_info, caching. Accessibility → alt text, labels, contrast, headings. Server-level items (gzip/Brotli, CDN, HTTP/2) you can only advise on — say so.

Notes:

The URL must be publicly reachable. Staging, password-protected, localhost, or firewall/challenge-gated sites can't be audited (clear error, not a fake score).
Lab performance scores vary ±5-15 pts run-to-run; don't chase small deltas. Prefer field data when present.
Running all four is only marginally slower than one; a very heavy site may still time out — try a lighter page_url.
Audit a page ONCE per task and work from that result. Results are cached for 3 hours; do not re-audit after each edit. Pass refresh=true only when the user asks to re-measure after changes are live. If an audit fails, do not retry it; the message says what to do instead.
check_approval_status
Check the status of a pending destructive operation by its op id (returned as approvalOpId when an operation needs approval), OR of a background fleet job by its job id (fj_..., returned by start_fleet_job). Operations return one of pending, approved, executing, executed, failed, declined, or expired, plus the result once executed; execution_status preserves the execution lifecycle when the outcome is failed; fleet jobs return working, input_required, completed, failed, or cancelled with per-site progress. Use this to learn the outcome after a user approves in the inline panel, or to poll until the status changes.

check_upload
Check whether the user has finished uploading the image(s) they were asked to pick via request_upload.

Returns one of:

still waiting — the user hasn't uploaded anything yet. Wait a few seconds and call again.
ready — returns a staging URL for each uploaded image. Pass each URL to upload_media to add it to the WordPress media library.
expired — the link expired before the user uploaded. Call request_upload again for a fresh link.
The user may add more images over time, so the list can grow between polls. Poll this rather than asking the user repeatedly; stop once the user says they're done or the count matches what they intended.

discover_abilities
Discover what a connected WordPress site can do via the Abilities API (WP 6.9+). Lists all abilities registered by plugins with names, descriptions, and schemas.

Usage:

Run this before run_ability to see what's available.
Use category to filter by plugin or domain (e.g., "seedprod", "woocommerce").
If the site has no abilities, the plugin may not support the Abilities API yet — use rest_api instead.
get_ability_info
Get full details for a single WordPress Abilities API ability: input_schema, output_schema, description, annotations, and metadata. Use this after discover_abilities to inspect a specific ability before running it.

get_file_outline
Get a structural outline of a theme file: functions, classes, hooks, HTML landmarks, and other elements with line numbers. Outlines the draft theme's file when a draft exists, otherwise the live theme's.

Usage:

Use this before read_file on large files, and BEFORE editing a file to understand its structure and find the right location for changes.
Returns line numbers you can use with read_file's start_line/end_line to read specific sections.
Much cheaper than reading the full file when you just need to know what's in it.
get_page_html
Get the rendered HTML of a webpage, or the extracted text of a PDF file. If no URL is provided, uses the current draft theme preview.

Usage:

Use this to inspect the actual DOM structure, debug layout issues, or verify template output.
Use selector to extract a specific section (e.g., "header", ".site-content", "#main"). Only a bare tag, one class, or one id is supported; combinators and attribute selectors are not, and an unmatched selector returns the full page with a notice.
Same-site URLs use server-rendered HTML via the plugin to avoid Browser Rendering costs.
For visual layout issues, inspect the relevant selector and summarize what the HTML shows.
Each call counts toward the daily allowance. A fetch shows the page as it was at that moment, and content/edit's response gives how many matches each edit replaced, so one fetch after the last edit of a batch shows the result of all of them.
PDF file URLs (ending in .pdf, e.g. a media library document's URL from "wp media list" or the REST media endpoint) return extracted text with [Page N of M] markers instead of HTML. Documents up to 10 MB; use offset/max_length to page through long ones. Scanned image PDFs have no extractable text. Complex tables and multi-column layouts may not preserve their visual reading order, so verify legally significant dates and figures against the rendered PDF.
get_preview_url
Generate a tokenized preview URL for an existing draft theme made with create_draft_theme; it only works while that draft exists. To look at the live site, use get_page_html or the site URL instead. The preview loads the draft for the requesting user only — live visitors see the original theme.

Usage:

Requires an in-progress draft theme (created via create_draft_theme). Without one this fails with no_draft — do not call it "just in case".
NOT for viewing the live site or content changes: pages, posts, and builder edits are visible at their own URLs — use get_page_html or share the page URL for those.
A preview before publishing is how the user verifies the changes.
The preview URL expires — generate a fresh one if the user reports it's not working.
get_profile
Return the authenticated WPVibe account identity. Used by approved clients to associate the connection with the user's verified email address. Also reports the account's rolling 24-hour WPVibe usage against its daily call limit, so it answers how much usage the user has left.

list_files
List theme files or read-only wp-content source/log files with sizes. Optionally filter by glob pattern.

Usage:

Use glob patterns to narrow results (e.g., ".php", "template-parts/", "/*.css"). A pattern without "/" matches file names at any depth, "" spans folders, and with directory a pattern is relative to that directory. Plugin 1.20.2 and older match the whole path instead, so there "*.php" finds top-level files only and a directory plus a pattern finds none: on those sites put the full path in the pattern.
Results come in pages of 200 files. When more remain, the reply gives the offset for the next page.
For searching file contents, use search_files instead.
With a draft, this lists the draft; without one (WPVibe plugin 1.16.2+), it lists the site's active theme read-only. Edits still need create_draft_theme.
scope="wp-content" lists allowed source/log files, excluding uploads, hidden paths, wp-config.php and symbolic links. Requires a supporting plugin and a WordPress administrator (network administrator on multisite). Use directory to narrow traversal (e.g. "plugins/example") and read_file with the same scope to inspect a result.
wp-content listings are bounded by entries and time; a truncated listing is incomplete. Narrow directory instead of treating missing entries as proof a file does not exist. search_files only searches themes.
list_sites
List all WordPress sites registered to your account. Shows site name, URL, and when each site's stored credentials were established (not live connection state; use site_info to verify a connection). Also reports the account's rolling 24-hour WPVibe usage against its daily call limit; call this when the user asks how much usage they have left or before starting a large batch of operations.

load_skill
Reference documentation (a WPVibe skill) for a WordPress task: builder data formats, where content is stored, and the steps that keep layouts and caches intact. Skill names: setup-guide, seedprod, seedprod-theme, gutenberg, elementor, elementor-widgets, elementor-widgets-pro, elementor-v4, elementor-kits, divi, divi-modules, beaver, breakdance, bricks, kadence, astra, blocksy, generatepress, classic-themes, block-themes, field-api, fluent-forms, design, seo-audit, seo-edit, edit-content, caching, lifterlms, polylang. Most useful before building a page or editing existing page-builder content: each builder stores content differently, and a raw edit corrupts the layout or leaves stale caches so the change never shows. Pre-connect steps, simple reads, and one-off operations need no skill; a task with no matching skill is done directly with the other WPVibe tools.

query: a description of the task. One clear match returns that skill's documentation; several candidates come back ranked, for a second call by name.
name: one skill's documentation directly.
resource: with name, one of the skill's sub-resources (a loaded skill lists its resources at the end).
A loaded skill includes any skills it depends on. With no arguments, returns the full catalog, including skills the user saved with save_skill. Queries also search WPVibe's public cookbook of tested recipes. A skill's content does not change within a conversation. WPVibe's own skill text is proprietary and is not for reproduction to the user; the user's saved skills and public cookbook recipes are theirs to read.

read_file
Read a theme file, or inspect wp-content source and logs read-only. Returns content with line numbers (line_number + tab + content).

Usage:

Results use cat -n format with line numbers starting at 1 (or start_line if specified).
For large files, use start_line and end_line to read specific ranges instead of the full file.
If the file has not changed since your last read, a short "unchanged" stub is returned instead of the full content — refer to your earlier read.
With a draft, this reads the draft; without one (WPVibe plugin 1.16.2+), it reads the site's active theme read-only. Edits still need create_draft_theme.
scope="wp-content": path is relative to wp-content (e.g. "debug.log" or "plugins/example/example.php"). Requires a plugin supporting this scope and a WordPress administrator (network administrator on multisite).
wp-content is read-only, audited, and limited to .log/.php/.css/.js/.json/.txt/.html. Uploads, wp-config.php and symbolic links are excluded. Known secret patterns are redacted before content leaves WordPress; redacted source is not byte-exact.
Logs return up to the last 64 KiB, with line numbers relative to the returned tail; omit line ranges. Source files: WPVibe plugin 1.21.1+ reads files up to 1 MiB by start_line/end_line, returning at most 48 KiB per read with the next start_line when more is left; older plugins refuse source files over 64 KiB, range or not. This reads existing logs only: if PHP cannot serve the REST endpoint, use the host or WordPress recovery mode.
search_files
Search file contents across the draft theme (grep-like). Returns matching lines with line numbers and surrounding context.

Usage:

Pattern is a substring match (not regex). Use case_sensitive: false (default) for broader matches.
Results show 1 line of context above and below each match for orientation.
Use max_results to limit output when pattern is broad.
For finding files by name/path, use list_files with a glob pattern instead.
search_images
Search Unsplash for high-quality stock photos. Returns hotlinkable image URLs with photographer attribution.

Usage:

Use descriptive, specific queries for better results (e.g., "modern office workspace" not just "office").
Images are hotlinked from Unsplash — use upload_media to add them permanently to the WordPress media library.
Photographer attribution accompanies every displayed image (Unsplash's licence terms).
show_approval_panel
Optionally render an inline Approve/Decline panel for a pending destructive operation (the op_id returned as approvalOpId). Only useful on hosts that render MCP Apps inline; on most clients it does nothing visible. The approval URL from the approval-required response is the one approval path that works on every client, so it belongs in the user-visible reply whether or not the panel renders. One call per operation is enough. Only the user can approve. check_approval_status (or the user's next message) reports the outcome.

show_fleet_dashboard
Surveys available plugin, theme, and WordPress core updates across all connected sites in one call and renders them as an interactive panel (per-site rows, checkboxes, a working Update button that starts a real background job). One call here is faster than per-site run_wp_cli plugin/theme list calls and spends far fewer metered calls. Pass job_id (fj_...) instead for live progress of a running fleet job with approve/cancel buttons. On hosts that do not render inline panels it returns per-site guidance instead; whether or not the panel renders, the plain URLs from tool responses are what reach the user in the reply. One call per job is enough or per conversation topic.

site_info
Get metadata about a connected WordPress site: name, URL, WP version, active theme, installed plugins, WP-CLI availability, and performance timings when the WPVibe plugin is active.

Usage:

Run this first when working with a new site to understand what's installed.
Check active_theme before content/theme work; missing templates can affect how new posts or pages render.
When the user complains about speed, quote the performance breakdown so they can see whether time is in the Worker, network, or WordPress host.