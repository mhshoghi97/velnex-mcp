import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { fail, ok } from "../types.js";
import { withSite } from "../wp-client.js";

export function registerRestTools(server: McpServer): void {
  server.tool(
    "rest_api",
    `Call any WordPress REST API endpoint on a connected site (GET/POST/PUT/DELETE).
Tips: GET / to see namespaces; GET /wp/v2/types for post types.
Safety: DELETE moves to trash (force=true stripped). New posts/pages default to draft unless status is set.
For large text field edits prefer content_edit (server-side str_replace) instead of GET+PUT.
Reference: https://developer.wordpress.org/rest-api/reference/`,
    {
      site: z.string().optional().describe("Site URL or id"),
      method: z.enum(["GET", "POST", "PUT", "PATCH", "DELETE"]).default("GET"),
      endpoint: z
        .string()
        .describe("REST path, e.g. /wp/v2/posts or /wp/v2/pages/12"),
      body: z
        .record(z.unknown())
        .optional()
        .describe("JSON body for write methods"),
      fields: z
        .string()
        .optional()
        .describe(
          'Comma-separated fields to return, or "all" for full response. Default excludes heavy content on list GETs.'
        ),
    },
    async ({ site, method, endpoint, body, fields }) => {
      try {
        const result = await withSite(site, async (client) => {
          let path = endpoint.trim();
          if (!path.startsWith("/")) path = `/${path}`;
          if (path.startsWith("/wp-json")) path = path.slice("/wp-json".length);

          const writeBody = body ? { ...body } : undefined;
          if (
            writeBody &&
            (method === "POST" || method === "PUT" || method === "PATCH") &&
            /\/wp\/v2\/(posts|pages)\/?$/.test(path) &&
            writeBody.status === undefined
          ) {
            writeBody.status = "draft";
          }

          if (method === "DELETE" && writeBody) {
            delete writeBody.force;
          }

          const effectiveFields =
            fields ??
            (method === "GET" && /\/wp\/v2\/(posts|pages|media)\/?$/.test(path)
              ? "id,date,modified,slug,status,type,link,title,excerpt,author,featured_media"
              : undefined);

          return client.rest(method, path, writeBody, effectiveFields);
        });
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "content_edit",
    `Server-side match-once (or replace_all) str_replace for post body, post meta, or options.
Avoids round-tripping huge fields through the model context.
Locators: post (post_id + field), meta (post_id + meta_key), option (option_name).
Elementor text often lives in meta _elementor_data (JSON) — use meta locator.
Requires Velnex plugin.`,
    {
      site: z.string().optional(),
      target_type: z.enum(["post", "meta", "option"]),
      post_id: z.number().optional(),
      field: z
        .enum(["post_content", "post_excerpt", "post_title"])
        .optional()
        .describe("For target_type=post"),
      meta_key: z.string().optional(),
      option_name: z.string().optional(),
      old_content: z.string().describe("Exact snippet to find (must match once unless replace_all)"),
      new_content: z.string().describe("Replacement text"),
      replace_all: z.boolean().optional().default(false),
      whole_word: z.boolean().optional().default(false),
    },
    async (args) => {
      try {
        const result = await withSite(args.site, (client) =>
          client.velnex("POST", "content/edit", {
            target_type: args.target_type,
            post_id: args.post_id,
            field: args.field,
            meta_key: args.meta_key,
            option_name: args.option_name,
            old_content: args.old_content,
            new_content: args.new_content,
            replace_all: args.replace_all,
            whole_word: args.whole_word,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "content_search",
    `Search inside a large post/meta/option field and return matching snippets (for use as old_content in content_edit).
Requires Velnex plugin.`,
    {
      site: z.string().optional(),
      target_type: z.enum(["post", "meta", "option"]),
      post_id: z.number().optional(),
      field: z.enum(["post_content", "post_excerpt", "post_title"]).optional(),
      meta_key: z.string().optional(),
      option_name: z.string().optional(),
      pattern: z.string().describe("Substring to search for"),
      max_results: z.number().optional().default(10),
    },
    async (args) => {
      try {
        const result = await withSite(args.site, (client) =>
          client.velnex("POST", "content/search", {
            target_type: args.target_type,
            post_id: args.post_id,
            field: args.field,
            meta_key: args.meta_key,
            option_name: args.option_name,
            pattern: args.pattern,
            max_results: args.max_results,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );
}
