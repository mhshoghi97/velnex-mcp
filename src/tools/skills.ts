import { z } from "zod";
import type { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { catalog, loadSkill, saveSkill } from "../skills/catalog.js";
import { fail, ok } from "../types.js";

export function registerSkillTools(server: McpServer): void {
  server.tool(
    "load_skill",
    `Load a Velnex skill (playbook) for WordPress tasks: builder formats, SEO, themes, caching.
Skill names: setup-guide, elementor, gutenberg, seo-audit, edit-content, design, caching (+ user-saved skills).
Pass query to search, name for direct load, resource for a sub-resource. No args → full catalog.
Load the matching skill BEFORE editing page-builder content.`,
    {
      name: z.string().optional().describe("Skill name"),
      query: z.string().optional().describe("Natural-language task description to match a skill"),
      resource: z.string().optional().describe("Sub-resource key of a named skill"),
    },
    async ({ name, query, resource }) => {
      try {
        return ok(await loadSkill(name, query, resource));
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "save_skill",
    `Save, update, or delete a user skill (reusable instructions for future sessions).
Ask the user before saving. description max 200 chars. Bulky reference → resources map.`,
    {
      name: z.string().describe("Skill slug, e.g. brand-voice"),
      description: z.string().optional().describe("How the skill is found later"),
      body: z.string().optional().describe("Instructions for a future AI session"),
      resources: z.record(z.string()).optional(),
      delete: z.boolean().optional().default(false),
    },
    async (args) => {
      try {
        if (args.delete) {
          return ok(await saveSkill({ name: args.name, description: "", body: "", delete: true }));
        }
        if (!args.description || !args.body) {
          return fail("description and body required unless delete=true");
        }
        return ok(
          await saveSkill({
            name: args.name,
            description: args.description,
            body: args.body,
            resources: args.resources,
          })
        );
      } catch (e) {
        return fail(e instanceof Error ? e.message : String(e));
      }
    }
  );

  server.tool(
    "list_skills",
    "List built-in and user-saved Velnex skills.",
    {},
    async () => ok({ skills: await catalog() })
  );
}
