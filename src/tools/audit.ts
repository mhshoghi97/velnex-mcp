import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { fail, ok } from "../types.js";

export function registerAuditTools(server: McpServer): void {
  server.tool(
    "audit_page",
    `Run a Google PageSpeed Insights (Lighthouse) audit on a public URL.
Categories: performance (default), accessibility, best-practices, seo — or all.
URL must be publicly reachable. Results cached ~3h; pass refresh=true only when re-measuring after live changes.
Set PAGESPEED_API_KEY for higher quota (optional).`,
    {
      page_url: z.string().url(),
      categories: z
        .array(z.enum(["performance", "accessibility", "best-practices", "seo"]))
        .optional()
        .default(["performance"]),
      strategy: z.enum(["mobile", "desktop"]).optional().default("mobile"),
      refresh: z.boolean().optional().default(false),
    },
    async ({ page_url, categories, strategy, refresh }) => {
      try {
        const key = process.env.PAGESPEED_API_KEY;
        const cats = categories?.length ? categories : ["performance"];
        const results: Record<string, unknown> = {};

        for (const category of cats) {
          const u = new URL(
            "https://www.googleapis.com/pagespeedonline/v5/runPagespeed"
          );
          u.searchParams.set("url", page_url);
          u.searchParams.set("strategy", strategy ?? "mobile");
          u.searchParams.set("category", category);
          if (key) u.searchParams.set("key", key);
          if (refresh) u.searchParams.set("utm_campaign", `refresh-${Date.now()}`);

          const res = await fetch(u.toString());
          if (!res.ok) {
            const t = await res.text();
            throw new Error(`PageSpeed ${res.status}: ${t.slice(0, 400)}`);
          }
          const data = (await res.json()) as {
            lighthouseResult?: {
              categories?: Record<string, { score: number | null; title: string }>;
              audits?: Record<
                string,
                {
                  id: string;
                  title: string;
                  description?: string;
                  score: number | null;
                  displayValue?: string;
                }
              >;
            };
            loadingExperience?: unknown;
          };

          const lh = data.lighthouseResult;
          const catKey = category === "best-practices" ? "best-practices" : category;
          const cat = lh?.categories?.[catKey] ?? lh?.categories?.[category];
          const audits = lh?.audits ?? {};
          const actionable = Object.values(audits)
            .filter((a) => a.score !== null && a.score < 1)
            .slice(0, 25)
            .map((a) => ({
              id: a.id,
              title: a.title,
              score: a.score,
              displayValue: a.displayValue,
              description: a.description?.slice(0, 300),
            }));

          results[category] = {
            score: cat?.score != null ? Math.round(cat.score * 100) : null,
            title: cat?.title,
            actionable,
          };
        }

        return ok({
          page_url,
          strategy,
          categories: results,
          field_data: undefined,
          note: "Lab scores vary ±5–15 pts run-to-run. Prefer field data when present.",
        });
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );
}
