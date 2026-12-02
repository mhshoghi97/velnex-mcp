# Velnex MCP 1.1

Professional MCP bridge from **ChatGPT / Cursor / Claude** to self-hosted WordPress — content, Elementor, media, WP-CLI-style ops, draft themes, skills, and approvals.

## Architecture

```
AI client  ──stdio or HTTP──►  Velnex MCP (Node)  ──REST + App Password──►  WordPress + Velnex plugin
```

| Piece | Path |
|--------|------|
| MCP server | `src/` → `dist/` |
| WordPress plugin | `wordpress-plugin/velnex-mcp/` |

## Capabilities

### Sites & health
`connect_site` · `list_sites` · `remove_site` · `site_info` · `health_check` · `get_profile`

### Content
`rest_api` · `content_edit` · `content_search` · `elementor_list_widgets`

### Media
`upload_media` · `request_upload` · `check_upload` · `search_images` · `get_page_html`

### CLI & abilities
`run_wp_cli` · `check_approval_status` · `discover_abilities` · `get_ability_info` · `run_ability` · `code_snippet`

### Themes (draft → preview → publish)
`create_draft_theme` · `create_classic_theme` · `read/write/edit/delete/list/search_files` · `get_file_outline` · `get_preview_url` · `publish_draft_theme` · `delete_draft_theme`

### Skills & prompts
`load_skill` · `save_skill` · `list_skills`  
Built-ins: `setup-guide`, `elementor`, `gutenberg`, `seo-audit`, `edit-content`, `design`, `caching`  
MCP resources: `velnex://skills`, `velnex://sites`, `velnex://usage`  
Prompts: `wordpress-task`, `elementor-edit`

### Other
`audit_page` · `navigate` · `use_usage_reset`

## Install WordPress plugin

1. Copy `wordpress-plugin/velnex-mcp` → `wp-content/plugins/velnex-mcp`
2. Activate **Velnex MCP**
3. Settings → **Velnex MCP** (rate limit, audit log, optional approval bypass)
4. Create an Application Password (Users → Profile)

## Install MCP server

```bash
npm install
npm run build
```

### Cursor (stdio)

```json
{
  "mcpServers": {
    "velnex": {
      "command": "node",
      "args": ["d:/Projects/velnex-mcp/dist/index.js"],
      "env": {
        "VELNEX_SITE_URL": "https://yoursite.com",
        "VELNEX_USERNAME": "admin",
        "VELNEX_APP_PASSWORD": "xxxx xxxx xxxx xxxx xxxx xxxx"
      }
    }
  }
}
```

### Deploy on Render (recommended for ChatGPT)

See **[DEPLOY-RENDER.md](./DEPLOY-RENDER.md)**. Short version:

1. Push repo → Render **Blueprint** (`render.yaml`) or Web Service  
2. Start command: `node dist/http.js`  
3. Open `https://YOUR-SERVICE.onrender.com/` → connect site → Approve on WordPress  
4. Paste `…/c/{uuid}` into ChatGPT  

`RENDER_EXTERNAL_URL` is used automatically as the public base.

### Local HTTP / ngrok

```bash
VELNEX_HTTP_HOST=0.0.0.0 npm run start:http
# + ngrok http 3847 → set VELNEX_PUBLIC_URL
```

Env: `VELNEX_PUBLIC_URL`, `VELNEX_HTTP_HOST`, `PORT`, `VELNEX_DATA_DIR`, `VELNEX_ALLOWED_HOSTS`, `UNSPLASH_ACCESS_KEY`, `PAGESPEED_API_KEY`

## Safety model

- Application Passwords over HTTPS
- Live theme files are **read-only** until a draft exists
- Destructive CLI → browser approval URL (unless bypass enabled in wp-admin)
- WPCode snippets always saved **disabled**
- REST `DELETE` strips `force=true`
- Per-user rate limit + audit log on the plugin
- Secrets redacted from file/log reads

## Typical Elementor flow

1. `load_skill` name=`elementor`
2. `elementor_list_widgets` post_id=…
3. `content_search` → `content_edit` on meta `_elementor_data`
4. `run_wp_cli` `cache flush` if front looks stale

## Dev

```bash
npm run dev          # stdio
npm run dev:http     # HTTP
npm run inspector    # MCP Inspector
```

## License

MIT (server) · GPL-2.0-or-later (WordPress plugin)
