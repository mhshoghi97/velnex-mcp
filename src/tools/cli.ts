import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { fail, ok } from "../types.js";
import { withSite } from "../wp-client.js";

export function registerCliTools(server: McpServer): void {
  server.tool(
    "run_wp_cli",
    `Run a WP-CLI-style command on the connected site via the Velnex plugin (native PHP APIs — no wp-cli binary).
Not a shell: no pipes, redirects, &&, ;, backticks, or eval/eval-file.
Run "help" for the supported command catalog. Output is JSON.
Destructive ops (user delete, plugin uninstall, mutating db query, etc.) return requires_approval with an approval URL — surface that to the user and poll check_approval_status.
For plugin/theme install/update, retry with confirm_write=true after the user agrees.`,
    {
      site: z.string().optional(),
      command: z
        .string()
        .describe('e.g. "plugin list", "post list --format=json", "help", "option get blogname"'),
      confirm_write: z
        .boolean()
        .optional()
        .default(false)
        .describe("Confirm install/update after user agreement"),
    },
    async ({ site, command, confirm_write }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "cli", { command, confirm_write })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "check_approval_status",
    `Check status of a pending destructive operation (op_id from run_wp_cli / rest writes).
Statuses: pending, approved, executing, executed, failed, declined, expired.`,
    {
      site: z.string().optional(),
      op_id: z.string().describe("Operation id from the approval response"),
    },
    async ({ site, op_id }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("GET", `approvals/${encodeURIComponent(op_id)}`)
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "discover_abilities",
    `Discover WordPress Abilities API abilities (WP 6.9+ / plugins that register them).
Use before run_ability. Filter with category (e.g. woocommerce).`,
    {
      site: z.string().optional(),
      category: z.string().optional(),
    },
    async ({ site, category }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("GET", "abilities", undefined, { category })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "run_ability",
    `Execute a WordPress Abilities API ability by name. Discover first with discover_abilities.
Destructive abilities return a browser approval link instead of running immediately.`,
    {
      site: z.string().optional(),
      name: z.string().describe("Ability name"),
      input: z.record(z.unknown()).optional().describe("Ability input payload"),
    },
    async ({ site, name, input }) => {
      try {
        const result = await withSite(site, (client) =>
          client.velnex("POST", "abilities/run", { name, input: input ?? {} })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "code_snippet",
    `Create/update/deactivate/delete a code snippet via WPCode (plugin must be installed).
Snippets are always written disabled — only the user enables them in wp-admin.
For php code_type do NOT include <?php. location: everywhere, frontend_only, admin_only, site_wide_header, etc.`,
    {
      site: z.string().optional(),
      action: z.enum(["create", "update", "deactivate", "delete"]),
      id: z.number().optional(),
      title: z.string().optional(),
      code: z.string().optional(),
      code_type: z
        .enum(["php", "html", "js", "css", "text", "universal"])
        .optional()
        .default("php"),
      location: z.string().optional().default("everywhere"),
      insert_method: z.enum(["auto", "shortcode"]).optional().default("auto"),
    },
    async (args) => {
      try {
        const result = await withSite(args.site, (client) =>
          client.velnex("POST", "snippets", {
            action: args.action,
            id: args.id,
            title: args.title,
            code: args.code,
            code_type: args.code_type,
            location: args.location,
            insert_method: args.insert_method,
          })
        );
        return ok(result);
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );
}
