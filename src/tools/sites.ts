import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import {
  getSite,
  listSites,
  normalizeUrl,
  removeSite,
  siteIdFromUrl,
  upsertSite,
} from "../store.js";
import {
  buildAuthorizeUrl,
  createConnection,
  mcpUrlFor,
  publicBaseUrl,
} from "../connections.js";
import { fail, ok, type ConnectedSite } from "../types.js";
import { WpClient } from "../wp-client.js";
import { wakeUrl } from "../wake.js";

async function seedFromEnv(): Promise<void> {
  const url = process.env.VELNEX_SITE_URL;
  const username = process.env.VELNEX_USERNAME;
  const appPassword = process.env.VELNEX_APP_PASSWORD;
  if (!url || !username || !appPassword) return;
  const existing = await getSite(url);
  if (existing) return;
  await upsertSite({
    id: siteIdFromUrl(url),
    name: new URL(normalizeUrl(url)).hostname,
    url: normalizeUrl(url),
    username,
    appPassword,
    connectedAt: new Date().toISOString(),
  });
}

export function registerSiteTools(server: McpServer): void {
  void seedFromEnv();

  server.tool(
    "connect_site",
    `Connect a WordPress site to Velnex — WPVibe-style one-click flow.

Preferred: call with ONLY site_url. Returns:
  - mcp_url  → paste into ChatGPT as the remote MCP server (like https://mcp.wpvibe.ai/c/…)
  - authorize_url → user opens this (authorize-application.php), clicks Approve, WordPress redirects back with an Application Password.

Alternative: pass username + app_password manually if the user already created one.
Requires the Velnex HTTP server with a public VELNEX_PUBLIC_URL for ChatGPT + WP callback (ngrok/tunnel). Plugin recommended for full tools.`,
    {
      site_url: z.string().describe("WordPress site URL, e.g. https://example.com"),
      username: z.string().optional().describe("Only if skipping one-click authorize"),
      app_password: z
        .string()
        .optional()
        .describe("Application Password if already created manually"),
      name: z.string().optional().describe("Friendly site name"),
    },
    async ({ site_url, username, app_password, name }) => {
      try {
        const url = normalizeUrl(site_url);

        // One-click WPVibe-style path
        if (!username || !app_password) {
          const created = await createConnection(url);
          return ok({
            status: "authorize_required",
            site_url: url,
            connection_id: created.connection.id,
            mcp_url: created.mcp_url,
            authorize_url: created.authorize_url,
            wake_url: wakeUrl(),
            public_base: publicBaseUrl(),
            instructions_for_user: [
              "0) On Render free tier: call wake_server (or open wake_url) and wait until awake — cold start can take 30–60s.",
              "1) Add mcp_url as a custom MCP connector in ChatGPT (remote / URL).",
              "2) Open authorize_url in the browser, log into WordPress if asked, click Approve.",
              "3) You are redirected back to Velnex — connection is complete. No manual password copy.",
            ],
            note:
              "If ChatGPT times out, run wake_server first, wait a few seconds, then retry.",
            manual_fallback:
              "Or create an Application Password in Users → Profile and call connect_site again with username + app_password.",
          });
        }

        const site: ConnectedSite = {
          id: siteIdFromUrl(url),
          name: name || new URL(url).hostname,
          url,
          username,
          appPassword: app_password,
          connectedAt: new Date().toISOString(),
        };

        const client = new WpClient(site);
        const info = await client.ping();
        site.name = info.name || site.name;
        if (info.plugin_version) site.pluginVersion = info.plugin_version;

        await upsertSite(site);
        return ok({
          status: "connected",
          site: {
            id: site.id,
            name: site.name,
            url: site.url,
            plugin_version: site.pluginVersion ?? null,
            wp: info,
          },
        });
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "create_mcp_link",
    `Create a fresh ChatGPT MCP connection URL (/c/{uuid}) like WPVibe's mcp.wpvibe.ai/c/….
Optionally pass site_url to also get the WordPress authorize-application.php link.`,
    {
      site_url: z.string().optional().describe("WordPress site to authorize in the same step"),
    },
    async ({ site_url }) => {
      try {
        const created = await createConnection(site_url);
        return ok({
          connection_id: created.connection.id,
          mcp_url: created.mcp_url,
          authorize_url: created.authorize_url,
          status_page: mcpUrlFor(created.connection.id).replace(/\/c\//, "/c/"), // same
          open_status: `${publicBaseUrl()}/c/${created.connection.id}`,
          authorize_url_rebuild: site_url
            ? buildAuthorizeUrl(site_url, created.connection.state)
            : null,
        });
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "list_sites",
    "List all WordPress sites registered to this Velnex MCP instance.",
    {},
    async () => {
      await seedFromEnv();
      const sites = await listSites();
      return ok({
        count: sites.length,
        sites: sites.map((s) => ({
          id: s.id,
          name: s.name,
          url: s.url,
          connected_at: s.connectedAt,
          plugin_version: s.pluginVersion ?? null,
        })),
      });
    }
  );

  server.tool(
    "remove_site",
    "Remove a WordPress site from the local Velnex store. Does not uninstall the plugin.",
    {
      site: z.string().describe("Site URL or id from list_sites"),
    },
    async ({ site }) => {
      const removed = await removeSite(site);
      if (!removed) return fail(`Site not found: ${site}`);
      return ok({ status: "removed", site });
    }
  );

  server.tool(
    "site_info",
    `Get metadata about a connected WordPress site: name, URL, WP version, active theme, plugins, and Velnex plugin features.
Run this first when working with a new site.`,
    {
      site: z.string().optional().describe("Site URL or id; defaults to the first connected site"),
    },
    async ({ site }) => {
      try {
        await seedFromEnv();
        const s = await getSite(site);
        if (!s) return fail("No connected site. Use connect_site first (one-click authorize).");
        const client = new WpClient(s);
        const info = await client.ping();
        return ok({ connected: { id: s.id, url: s.url }, ...info });
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );
}
