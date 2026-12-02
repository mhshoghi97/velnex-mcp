# Deploy Velnex MCP on Render

WordPress plugin stays on your WP host. This deploys the **MCP relay** (ChatGPT `/c/{uuid}` + authorize callback), like `mcp.wpvibe.ai`.

## One-click (Blueprint)

1. Push this repo to GitHub/GitLab
2. [Render Dashboard](https://dashboard.render.com) → **New** → **Blueprint**
3. Select the repo (uses `render.yaml`)
4. Create → wait for deploy
5. Open `https://YOUR-SERVICE.onrender.com/`

## Manual Web Service

1. **New** → **Web Service** → connect repo  
2. Settings:

| Field | Value |
|--------|--------|
| Runtime | Node |
| Build | `npm install && npm run build` |
| Start | `node dist/http.js` |
| Instance | Starter (or Free for tests*) |

3. Environment:

| Key | Value |
|-----|--------|
| `VELNEX_HTTP_HOST` | `0.0.0.0` |
| `VELNEX_DATA_DIR` | `/var/data` |
| `NODE_VERSION` | `20` |

`PORT` and `RENDER_EXTERNAL_URL` are set by Render automatically.

4. **Disk** (recommended): mount `/var/data`, 1 GB — keeps connections after restart.

\* Free tier sleeps when idle; ChatGPT may timeout on cold start. Prefer Starter for production.

## After deploy

1. Open `https://YOUR-SERVICE.onrender.com/` (wait for green **Server awake** banner — free tier cold start)
2. Or hit `https://YOUR-SERVICE.onrender.com/wake` first
3. Enter WordPress site URL → **Create MCP link & authorize**
4. Paste `https://YOUR-SERVICE.onrender.com/c/{uuid}` into ChatGPT MCP
5. Click **Approve on WordPress** (only after awake)

From MCP tools: call `wake_server` before other tools when the instance may be sleeping.

Install `velnex-mcp-plugin.zip` on the WordPress site for full tools.

## Custom domain

Render → Settings → Custom Domain → then either rely on `RENDER_EXTERNAL_URL` or set:

```
VELNEX_PUBLIC_URL=https://mcp.yourdomain.com
VELNEX_ALLOWED_HOSTS=mcp.yourdomain.com,YOUR-SERVICE.onrender.com,localhost
```
