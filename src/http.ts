#!/usr/bin/env node
/**
 * Hosted-style MCP (WPVibe-like):
 *  1) Create https://YOUR_HOST/c/{uuid}  → paste into ChatGPT
 *  2) Open authorize-application.php on the WP site
 *  3) Approve → callback stores Application Password → done
 */
import { StreamableHTTPServerTransport } from "@modelcontextprotocol/sdk/server/streamableHttp.js";
import { createMcpExpressApp } from "@modelcontextprotocol/sdk/server/express.js";
import { createVelnexServer, MCP_VERSION } from "./server.js";
import {
  buildAuthorizeUrl,
  completeConnectionFromWp,
  connectionContext,
  createConnection,
  getConnection,
  getConnectionByState,
  listConnections,
  mcpUrlFor,
  publicBaseUrl,
  rejectConnection,
} from "./connections.js";
import { normalizeUrl } from "./store.js";
import { WpClient } from "./wp-client.js";

// Render sets PORT; bind 0.0.0.0 in cloud by default
const PORT = Number(process.env.PORT || process.env.VELNEX_HTTP_PORT || 3847);
const HOST =
  process.env.VELNEX_HTTP_HOST ||
  (process.env.RENDER || process.env.RENDER_EXTERNAL_URL ? "0.0.0.0" : "127.0.0.1");

function allowedHosts(): string[] | undefined {
  if (process.env.VELNEX_ALLOWED_HOSTS) {
    return process.env.VELNEX_ALLOWED_HOSTS.split(",").map((s) => s.trim()).filter(Boolean);
  }
  const hosts = new Set<string>(["localhost", "127.0.0.1"]);
  if (process.env.RENDER_EXTERNAL_HOSTNAME) {
    hosts.add(process.env.RENDER_EXTERNAL_HOSTNAME);
  }
  try {
    const pub = publicBaseUrl();
    if (pub) hosts.add(new URL(pub).hostname);
  } catch {
    /* ignore */
  }
  // When binding all interfaces, pass an allow-list so Host checks don't block Render
  if (HOST === "0.0.0.0" || HOST === "::") {
    return [...hosts];
  }
  return undefined;
}

const app = createMcpExpressApp({
  host: HOST,
  allowedHosts: allowedHosts(),
});

function html(page: string): string {
  return `<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"/><meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>Velnex MCP</title>
<style>
  :root { color-scheme: light; --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --accent:#0ea5e9; --bg:#f8fafc; }
  body{margin:0;font-family:ui-sans-serif,system-ui,Segoe UI,sans-serif;background:linear-gradient(180deg,#f0f9ff,#f8fafc 40%);color:var(--ink);}
  main{max-width:640px;margin:3rem auto;padding:0 1.25rem;}
  h1{font-size:1.75rem;letter-spacing:-.02em;margin:0 0 .5rem}
  p{color:var(--muted);line-height:1.55}
  .card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:1.25rem;margin:1.25rem 0;box-shadow:0 8px 30px rgba(15,23,42,.04)}
  label{display:block;font-size:.85rem;font-weight:600;margin-bottom:.35rem}
  input[type=url],input[type=text]{width:100%;box-sizing:border-box;padding:.7rem .8rem;border:1px solid var(--line);border-radius:10px;font:inherit}
  button,.btn{display:inline-block;background:var(--ink);color:#fff;border:0;border-radius:999px;padding:.7rem 1.15rem;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
  button.secondary{background:#fff;color:var(--ink);border:1px solid var(--line)}
  button:disabled,.btn.disabled{opacity:.45;pointer-events:none}
  code,pre{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.82rem}
  pre{background:#0f172a;color:#e2e8f0;padding:1rem;border-radius:12px;overflow:auto}
  .ok{color:#047857;font-weight:700}
  .warn{color:#b45309}
  ol{padding-left:1.2rem;color:var(--muted)}
  li{margin:.35rem 0}
  #wake-banner{border:1px solid var(--line);background:#fff7ed;border-radius:12px;padding:.85rem 1rem;margin:0 0 1.25rem;font-size:.95rem}
  #wake-banner.ready{background:#ecfdf5;border-color:#a7f3d0}
</style></head><body><main>
<div id="wake-banner" role="status">⏳ Waking Render free tier… first request can take 30–60s.</div>
${page}
</main>
<script>
(function () {
  var banner = document.getElementById('wake-banner');
  var max = 20;
  var delay = 3000;
  var settle = 2000;
  function enableActions(on) {
    document.querySelectorAll('[data-needs-wake]').forEach(function (el) {
      if (el.tagName === 'A') {
        if (on) el.classList.remove('disabled');
        else el.classList.add('disabled');
        el.style.pointerEvents = on ? '' : 'none';
        el.setAttribute('aria-disabled', on ? 'false' : 'true');
      } else {
        el.disabled = !on;
      }
    });
  }
  enableActions(false);
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  async function wake() {
    for (var i = 1; i <= max; i++) {
      banner.textContent = '⏳ Waking service… attempt ' + i + '/' + max + ' (Render sleep)';
      try {
        var res = await fetch('/wake', { cache: 'no-store', headers: { Accept: 'application/json' } });
        if (res.ok) {
          banner.textContent = '✅ Awake — waiting ' + (settle / 1000) + 's before continuing…';
          await sleep(settle);
          banner.className = 'ready';
          banner.textContent = '✅ Server awake. You can continue.';
          enableActions(true);
          return;
        }
      } catch (e) {}
      await sleep(delay);
    }
    banner.innerHTML = '⚠️ Still cold. Open <a href="/wake">/wake</a> and retry in a minute.';
    enableActions(true);
  }
  wake();
})();
</script>
</body></html>`;
}

app.get("/wake", (_req, res) => {
  res.set("Cache-Control", "no-store");
  res.json({
    ok: true,
    awake: true,
    version: MCP_VERSION,
    base: publicBaseUrl(),
    tip: "Call this before ChatGPT MCP or WordPress Approve when using Render free sleep.",
  });
});

app.get("/healthz", (_req, res) => {
  res.set("Cache-Control", "no-store");
  res.status(200).send("ok");
});

app.get("/", (_req, res) => {
  res.type("html").send(
    html(`
    <h1>Velnex MCP</h1>
    <p>Connect ChatGPT to WordPress the WPVibe way — one MCP link + one Approve click.</p>
    <div class="card">
      <form method="get" action="/connect">
        <label for="site_url">WordPress site URL</label>
        <input id="site_url" name="site_url" type="url" required placeholder="https://example.com" />
        <p style="margin:1rem 0 0;display:flex;gap:.5rem;flex-wrap:wrap">
          <button type="submit" data-needs-wake>Create MCP link &amp; authorize</button>
          <a class="btn secondary" href="/wake" target="_blank" rel="noopener">Wake only</a>
        </p>
      </form>
    </div>
    <p>Public base: <code>${publicBaseUrl()}</code> · v${MCP_VERSION}</p>
    <p>On Render free tier, wait for the green awake banner (or open <code>/wake</code>) before ChatGPT / Approve.</p>
  `)
  );
});

app.get("/connect", async (req, res) => {
  try {
    const siteUrl = String(req.query.site_url || "");
    if (!siteUrl) {
      res.redirect("/");
      return;
    }
    const { connection, mcp_url, authorize_url } = await createConnection(siteUrl);
    res.type("html").send(
      html(`
      <h1>Connection ready</h1>
      <p>Status: <span class="warn">pending approval</span></p>
      <div class="card">
        <h2 style="margin-top:0;font-size:1.1rem">1. MCP URL for ChatGPT</h2>
        <pre>${mcp_url}</pre>
        <p>In ChatGPT → Settings → Connectors / Advanced → add this MCP server URL.</p>
      </div>
      <div class="card">
        <h2 style="margin-top:0;font-size:1.1rem">2. Authorize on WordPress</h2>
        <p>Opens <code>authorize-application.php</code> — Approve once, then you're done.</p>
        <p><a class="btn" data-needs-wake href="${authorize_url}">Approve on ${normalizeUrl(siteUrl)}</a></p>
        <p style="margin-bottom:0">Wait for the awake banner first so the callback is not lost while Render boots.</p>
      </div>
      <ol>
        <li>Wait until status shows awake</li>
        <li>Save the MCP URL for ChatGPT</li>
        <li>Click Approve (log into wp-admin if asked)</li>
      </ol>
      <p><a href="/c/${connection.id}">Connection status page</a></p>
    `)
    );
  } catch (e) {
    res.status(500).type("html").send(html(`<h1>Error</h1><p>${String(e)}</p>`));
  }
});

app.get("/c/:id", async (req, res) => {
  const conn = await getConnection(req.params.id);
  if (!conn) {
    res.status(404).type("html").send(html(`<h1>Not found</h1><p>Unknown connection.</p>`));
    return;
  }
  // ChatGPT probes with Accept: application/json sometimes — still show status for browsers
  const accept = String(req.headers.accept || "");
  if (accept.includes("application/json") && !accept.includes("text/html")) {
    res.json({
      id: conn.id,
      status: conn.status,
      mcp_url: mcpUrlFor(conn.id),
      site_url: conn.siteUrl ?? null,
      transport: "streamable-http",
      endpoint: "POST /c/" + conn.id,
    });
    return;
  }
  const auth =
    conn.status === "pending" && conn.siteUrl
      ? buildAuthorizeUrl(conn.siteUrl, conn.state)
      : null;
  res.type("html").send(
    html(`
    <h1>Velnex connection</h1>
    <p>Status: <strong class="${conn.status === "connected" ? "ok" : "warn"}">${conn.status}</strong></p>
    <div class="card">
      <label>MCP URL</label>
      <pre>${mcpUrlFor(conn.id)}</pre>
      ${conn.siteUrl ? `<p>Site: <code>${conn.siteUrl}</code></p>` : ""}
      ${conn.site ? `<p>User: <code>${conn.site.username}</code></p>` : ""}
    </div>
    ${
      auth
        ? `<p><a class="btn" data-needs-wake href="${auth}">Approve on WordPress</a></p>`
        : conn.status === "connected"
          ? `<p class="ok">Ready — ChatGPT can use this MCP link. If GPT times out, open <a href="/wake">/wake</a> first.</p>`
          : ""
    }
    <p>MCP clients must <strong>POST</strong> JSON-RPC to this path (Streamable HTTP).</p>
  `)
  );
});

async function handleMcp(connectionId: string | null, req: any, res: any): Promise<void> {
  const run = async () => {
    const server = createVelnexServer();
    const transport = new StreamableHTTPServerTransport({
      sessionIdGenerator: undefined,
    });
    await server.connect(transport);
    await transport.handleRequest(req, res, req.body);
    res.on("close", () => {
      void transport.close();
      void server.close();
    });
  };

  try {
    if (connectionId) {
      const conn = await getConnection(connectionId);
      if (!conn) {
        res.status(404).json({ error: "Unknown connection" });
        return;
      }
      await connectionContext.run({ connectionId }, run);
    } else {
      await run();
    }
  } catch (error) {
    console.error("MCP HTTP error:", error);
    if (!res.headersSent) {
      res.status(500).json({
        jsonrpc: "2.0",
        error: { code: -32603, message: "Internal server error" },
        id: null,
      });
    }
  }
}

app.post("/mcp", (req, res) => {
  void handleMcp(null, req, res);
});

app.post("/c/:id", (req, res) => {
  void handleMcp(req.params.id, req, res);
});

app.get("/mcp", (_req, res) => {
  res.status(405).json({
    jsonrpc: "2.0",
    error: { code: -32000, message: "Use POST for MCP; open / to connect a site" },
    id: null,
  });
});

/**
 * WordPress authorize-application.php redirects here with:
 *   site_url, user_login, password  (+ our state)
 */
app.get("/auth/wp-callback", async (req, res) => {
  try {
    const state = String(req.query.state || "");
    const siteUrl = String(req.query.site_url || "");
    const userLogin = String(req.query.user_login || "");
    const password = String(req.query.password || "");

    if (!state || !userLogin || !password) {
      res
        .status(400)
        .type("html")
        .send(
          html(
            `<h1>Missing credentials</h1><p>WordPress did not return user_login/password. Is Application Passwords enabled (HTTPS)?</p>`
          )
        );
      return;
    }

    const pending = await getConnectionByState(state);
    if (!pending) {
      res.status(400).type("html").send(html(`<h1>Expired</h1><p>Start again from the home page.</p>`));
      return;
    }

    const conn = await completeConnectionFromWp({
      state,
      siteUrl: siteUrl || pending.siteUrl || "",
      userLogin,
      password,
    });

    // Best-effort ping for plugin version
    try {
      if (conn.site) {
        const info = await new WpClient(conn.site).ping();
        if (info.plugin_version && conn.site) {
          conn.site.pluginVersion = info.plugin_version;
          conn.site.name = info.name || conn.site.name;
        }
      }
    } catch {
      /* site connected even if plugin missing */
    }

    res.type("html").send(
      html(`
      <h1 class="ok">Connected</h1>
      <p>WordPress authorized Velnex. You can close this tab.</p>
      <div class="card">
        <label>Paste this MCP URL into ChatGPT</label>
        <pre>${mcpUrlFor(conn.id)}</pre>
        <p>Site: <code>${conn.siteUrl}</code> · User: <code>${conn.site?.username}</code></p>
      </div>
      <p><a class="btn" href="/c/${conn.id}">Open connection page</a></p>
    `)
    );
  } catch (e) {
    res.status(500).type("html").send(html(`<h1>Auth failed</h1><p>${String(e)}</p>`));
  }
});

app.get("/auth/rejected", async (req, res) => {
  const state = String(req.query.state || "");
  if (state) await rejectConnection(state);
  res.type("html").send(html(`<h1>Rejected</h1><p>Authorization was declined. <a href="/">Try again</a></p>`));
});

app.get("/api/connections", async (_req, res) => {
  res.json({ base: publicBaseUrl(), connections: await listConnections() });
});

app.post("/api/connections", async (req, res) => {
  try {
    const siteUrl = String(req.body?.site_url || req.query.site_url || "");
    if (!siteUrl) {
      res.status(400).json({ error: "site_url required" });
      return;
    }
    const created = await createConnection(siteUrl);
    res.json({
      status: "pending",
      connection_id: created.connection.id,
      mcp_url: created.mcp_url,
      authorize_url: created.authorize_url,
      instructions: [
        "Add mcp_url as a remote MCP server in ChatGPT.",
        "Open authorize_url, log into WordPress if needed, click Approve.",
        "Callback stores the Application Password automatically.",
      ],
    });
  } catch (e) {
    res.status(500).json({ error: String(e) });
  }
});

app.listen(PORT, HOST, () => {
  console.error(`Velnex MCP ${MCP_VERSION} (WPVibe-style) at ${publicBaseUrl()}`);
  console.error(`  Connect UI:  ${publicBaseUrl()}/`);
  console.error(`  MCP pattern: ${publicBaseUrl()}/c/{uuid}`);
  if (!process.env.VELNEX_PUBLIC_URL) {
    console.error(
      "  Tip: set VELNEX_PUBLIC_URL to an HTTPS public URL (ngrok) so ChatGPT + WP callback work."
    );
  }
});
