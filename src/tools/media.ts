import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { fail, ok } from "../types.js";
import { withSite } from "../wp-client.js";

export function registerMediaTools(server: McpServer): void {
  server.tool(
    "upload_media",
    `Upload an image from a public http(s) URL into the WordPress media library (downloaded server-side by the Velnex plugin).
Returns attachment id, URL, and a ready-to-paste Gutenberg core/image block.
Set alt_text for accessibility. Optional post_id sets featured image.`,
    {
      site: z.string().optional(),
      url: z.string().url().describe("Public image URL"),
      alt_text: z.string().optional(),
      title: z.string().optional(),
      post_id: z.number().optional().describe("Set as featured image for this post"),
    },
    async ({ site, url, alt_text, title, post_id }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "media/upload", {
            url,
            alt_text,
            title,
            post_id,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "search_images",
    `Search Unsplash for stock photos. Returns hotlinkable URLs with photographer attribution.
Use upload_media afterward to add images permanently to WordPress.`,
    {
      query: z.string().describe('Descriptive query, e.g. "modern office workspace"'),
      per_page: z.number().min(1).max(20).optional().default(5),
    },
    async ({ query, per_page }) => {
      try {
        const key = process.env.UNSPLASH_ACCESS_KEY;
        if (!key) {
          return ok({
            note: "Set UNSPLASH_ACCESS_KEY for live Unsplash search. Returning placeholder guidance.",
            query,
            tip: "Provide image URLs directly to upload_media, or set UNSPLASH_ACCESS_KEY in the MCP env.",
          });
        }
        const u = new URL("https://api.unsplash.com/search/photos");
        u.searchParams.set("query", query);
        u.searchParams.set("per_page", String(per_page));
        const res = await fetch(u, {
          headers: { Authorization: `Client-ID ${key}`, "Accept-Version": "v1" },
        });
        if (!res.ok) throw new Error(`Unsplash ${res.status}`);
        const data = (await res.json()) as {
          results: Array<{
            id: string;
            description: string | null;
            alt_description: string | null;
            urls: { raw: string; full: string; regular: string };
            user: { name: string; links: { html: string } };
            links: { html: string };
          }>;
        };
        return ok({
          query,
          images: data.results.map((r) => ({
            id: r.id,
            alt: r.alt_description || r.description || query,
            url: r.urls.regular,
            full: r.urls.full,
            photographer: r.user.name,
            photographer_url: r.user.links.html,
            unsplash_url: r.links.html,
          })),
        });
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "get_page_html",
    `Fetch rendered HTML of a page on the connected site (or any public URL).
Same-site URLs use the Velnex plugin when available. Optional CSS selector (tag, .class, or #id only).`,
    {
      site: z.string().optional(),
      url: z.string().optional().describe("Page URL; defaults to site home"),
      selector: z
        .string()
        .optional()
        .describe("Bare tag, one class, or one id — no combinators"),
      max_length: z.number().optional().default(50000),
    },
    async ({ site, url, selector, max_length }) => {
      try {
        const result = await withSite(site, async (client, s) => {
          const target = url || s.url;
          try {
            return await client.velnex("POST", "page-html", {
              url: target,
              selector,
              max_length,
            });
          } catch {
            const res = await fetch(target, {
              headers: { "User-Agent": "Velnex-MCP/1.0" },
            });
            let html = await res.text();
            if (html.length > (max_length ?? 50000)) {
              html = html.slice(0, max_length) + "\n<!-- truncated -->";
            }
            return { url: target, html, via: "direct_fetch" };
          }
        });
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );
}
