import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { getUsage, useReset } from "../usage.js";
import { fail, ok } from "../types.js";
import { withSite } from "../wp-client.js";
import { listSites } from "../store.js";
import { publicBaseUrl } from "../connections.js";
import { wakeServer, wakeUrl } from "../wake.js";

export function registerExtraTools(server: McpServer): void {
  server.tool(
    "wake_server",
    `TEMPORARY helper for Render free-tier sleep: ping /wake until the MCP host is up, then wait a few seconds.
Call this FIRST before connect_site authorize, health_check, or when ChatGPT MCP fails with timeout/502.
Default: up to 12 attempts, 3s apart, then 2s settle wait.`,
    {
      base_url: z
        .string()
        .optional()
        .describe("Public MCP host, e.g. https://velnex-mcp.onrender.com — defaults to VELNEX_PUBLIC_URL / RENDER_EXTERNAL_URL"),
      attempts: z.number().min(1).max(30).optional().default(12),
      delay_seconds: z.number().min(1).max(15).optional().default(3),
      wait_after_seconds: z.number().min(0).max(15).optional().default(2),
    },
    async ({ base_url, attempts, delay_seconds, wait_after_seconds }) => {
      try {
        const result = await wakeServer({
          baseUrl: base_url,
          attempts,
          delayMs: (delay_seconds ?? 3) * 1000,
          waitAfterMs: (wait_after_seconds ?? 2) * 1000,
        });
        return result.awake ? ok(result) : fail(result.message);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "get_profile",
    "Return Velnex MCP identity and rolling 24-hour tool-call usage against the daily limit.",
    {},
    async () => {
      const usage = await getUsage();
      const sites = await listSites();
      return ok({
        product: "Velnex MCP",
        version: "1.1.0",
        connected_sites: sites.length,
        wake_url: wakeUrl(),
        public_base: publicBaseUrl(),
        usage,
      });
    }
  );

  server.tool(
    "use_usage_reset",
    "Spend one banked usage reset to clear the rolling 24h call count. Call only when the user asks.",
    {
      confirm: z.boolean().optional().default(false),
    },
    async ({ confirm }) => ok(await useReset(!!confirm))
  );

  server.tool(
    "get_ability_info",
    "Get details for one Abilities API ability (schema, annotations). Use after discover_abilities.",
    {
      site: z.string().optional(),
      name: z.string().describe("Ability name"),
    },
    async ({ site, name }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("GET", "abilities/info", undefined, { name })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "request_upload",
    `Ask the user to upload image(s) from their device via a staging link/panel on the WordPress site.
Poll check_upload with upload_id, then pass staging URLs to upload_media.
Use when the user has local files — do not re-host them on third-party services.`,
    {
      site: z.string().optional(),
      max_files: z.number().min(1).max(20).optional().default(5),
    },
    async ({ site, max_files }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "uploads/request", { max_files })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "check_upload",
    "Poll whether the user finished uploading via request_upload. Returns staging URLs when ready.",
    {
      site: z.string().optional(),
      upload_id: z.string(),
    },
    async ({ site, upload_id }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("GET", `uploads/${encodeURIComponent(upload_id)}`)
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "navigate",
    `Return a deep-link the user can open to a URL on their WordPress site.
ONLY when the user explicitly asks to go somewhere (e.g. "show me the homepage").
Not needed after content updates.`,
    {
      site: z.string().optional(),
      path_or_url: z
        .string()
        .describe("Absolute URL or site path like /wp-admin/ or /about/"),
    },
    async ({ site, path_or_url }) => {
      try {
        const result = await withSite(site, (_client, s) => {
          let url = path_or_url;
          if (!/^https?:\/\//i.test(url)) {
            url = `${s.url.replace(/\/$/, "")}/${path_or_url.replace(/^\//, "")}`;
          }
          return Promise.resolve({
            navigate_url: url,
            message: "Open this URL in the browser (user asked to navigate).",
          });
        });
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "elementor_list_widgets",
    `List Elementor widget instances on a page (id, type, and text previews) from _elementor_data.
Requires Velnex plugin. Prefer this before content_edit on Elementor pages.`,
    {
      site: z.string().optional(),
      post_id: z.number(),
    },
    async ({ site, post_id }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("GET", "elementor/widgets", undefined, { post_id })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "health_check",
    "Verify MCP ↔ WordPress plugin connectivity, auth, and feature flags for a site.",
    {
      site: z.string().optional(),
    },
    async ({ site }) => {
      try {
        const result = await withSite(site, async (client, s) => {
          const started = Date.now();
          const health = await client.velnex<{
            ok?: boolean;
            plugin_version?: string;
            features?: Record<string, boolean>;
            checks?: Record<string, unknown>;
          }>("GET", "health");
          return {
            site: { id: s.id, url: s.url },
            latency_ms: Date.now() - started,
            health,
            mcp_version: "1.1.0",
          };
        });
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );
}
