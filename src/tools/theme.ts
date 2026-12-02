import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { fail, ok } from "../types.js";
import { withSite } from "../wp-client.js";

export function registerThemeTools(server: McpServer): void {
  server.tool(
    "create_draft_theme",
    `Clone the active theme into a sandboxed draft for safe editing.
All file ops (read/write/edit/delete/list/search) are scoped to the draft.
Live site is untouched until publish_draft_theme. One draft per site.`,
    {
      site: z.string().optional(),
    },
    async ({ site }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "theme/draft", { action: "create" })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "create_classic_theme",
    `Scaffold a new classic theme draft (style.css, index.php, functions.php, header.php, footer.php).
Requires Velnex plugin. Refine with write_file/edit_file, preview with get_preview_url, go live with publish_draft_theme.`,
    {
      site: z.string().optional(),
      theme_name: z.string().describe("Theme display name"),
      theme_slug: z
        .string()
        .optional()
        .describe("Slug; defaults from name"),
    },
    async ({ site, theme_name, theme_slug }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "theme/draft", {
            action: "create_classic",
            theme_name,
            theme_slug,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "delete_draft_theme",
    "Delete the draft theme and discard all changes. Live theme unaffected. Irreversible.",
    { site: z.string().optional() },
    async ({ site }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "theme/draft", { action: "delete" })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "publish_draft_theme",
    `Publish the draft theme (goes live for all visitors).
Only call after the user previewed AND explicitly asked to publish/go live.
Confirm backup first when possible.`,
    {
      site: z.string().optional(),
      confirm: z
        .boolean()
        .describe("Must be true after explicit user publish approval"),
    },
    async ({ site, confirm }) => {
      if (!confirm) {
        return fail(
          "Publishing requires confirm=true after the user explicitly asked to go live."
        );
      }
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "theme/draft", { action: "publish", confirm: true })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "get_preview_url",
    "Generate a tokenized preview URL for the current draft theme (requester only sees draft).",
    { site: z.string().optional() },
    async ({ site }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("GET", "theme/preview")
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "list_files",
    `List theme files (draft if present, else active theme read-only). Optional glob filter.
scope=wp-content lists allowed source/log files under wp-content (admin only).`,
    {
      site: z.string().optional(),
      glob: z.string().optional().describe('e.g. "*.php", "template-parts/"'),
      directory: z.string().optional(),
      scope: z.enum(["theme", "wp-content"]).optional().default("theme"),
      offset: z.number().optional().default(0),
    },
    async (args) => {
      try {
        const result = await withSite(args.site, (client) =>
          client.velnex("GET", "files", undefined, {
            glob: args.glob,
            directory: args.directory,
            scope: args.scope,
            offset: args.offset,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "read_file",
    `Read a theme file (or wp-content source/log with scope=wp-content). Returns cat -n style line numbers.
Use start_line/end_line for large files.`,
    {
      site: z.string().optional(),
      path: z.string().describe("Relative path within theme or wp-content"),
      start_line: z.number().optional(),
      end_line: z.number().optional(),
      scope: z.enum(["theme", "wp-content"]).optional().default("theme"),
    },
    async (args) => {
      try {
        const result = await withSite(args.site, (client) =>
          client.velnex("GET", "files/read", undefined, {
            path: args.path,
            start_line: args.start_line,
            end_line: args.end_line,
            scope: args.scope,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "write_file",
    `Create or fully overwrite a file in the draft theme. Allowed: .php .css .js .json .html .txt .svg
PHP is syntax-checked. For surgical edits prefer edit_file.`,
    {
      site: z.string().optional(),
      path: z.string(),
      content: z.string(),
    },
    async ({ site, path, content }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "files/write", { path, content })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "edit_file",
    `Replace exact text in a draft theme file (server-side str_replace).
old_content must match exactly once. On no_match re-read; on multiple_matches add context.`,
    {
      site: z.string().optional(),
      path: z.string(),
      old_content: z.string(),
      new_content: z.string(),
    },
    async ({ site, path, old_content, new_content }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "files/edit", { path, old_content, new_content })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "delete_file",
    "Delete a file from the draft theme only.",
    {
      site: z.string().optional(),
      path: z.string(),
    },
    async ({ site, path }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "files/delete", { path })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "search_files",
    "Search file contents across the draft/active theme (substring match).",
    {
      site: z.string().optional(),
      pattern: z.string(),
      case_sensitive: z.boolean().optional().default(false),
      max_results: z.number().optional().default(50),
    },
    async (args) => {
      try {
        const result = await withSite(args.site, (client) =>
          client.velnex("POST", "files/search", {
            pattern: args.pattern,
            case_sensitive: args.case_sensitive,
            max_results: args.max_results,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "get_file_outline",
    "Structural outline of a theme file: functions, classes, hooks, landmarks with line numbers.",
    {
      site: z.string().optional(),
      path: z.string(),
    },
    async ({ site, path }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("GET", "files/outline", undefined, { path })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );
}
