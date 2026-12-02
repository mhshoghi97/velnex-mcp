import { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { z } from "zod";
import { registerSiteTools } from "./tools/sites.js";
import { registerRestTools } from "./tools/rest.js";
import { registerMediaTools } from "./tools/media.js";
import { registerCliTools } from "./tools/cli.js";
import { registerThemeTools } from "./tools/theme.js";
import { registerAuditTools } from "./tools/audit.js";
import { registerSkillTools } from "./tools/skills.js";
import { registerExtraTools } from "./tools/extras.js";
import { catalog, loadSkill } from "./skills/catalog.js";
import { listSites } from "./store.js";
import { getUsage } from "./usage.js";

export const MCP_VERSION = "1.1.0";

export function createVelnexServer(): McpServer {
  const server = new McpServer({
    name: "velnex-mcp",
    version: MCP_VERSION,
  });

  registerSiteTools(server);
  registerRestTools(server);
  registerMediaTools(server);
  registerCliTools(server);
  registerThemeTools(server);
  registerAuditTools(server);
  registerSkillTools(server);
  registerExtraTools(server);

  server.resource(
    "velnex-catalog",
    "velnex://skills",
    {
      description: "Catalog of Velnex WordPress skills",
      mimeType: "application/json",
    },
    async () => ({
      contents: [
        {
          uri: "velnex://skills",
          mimeType: "application/json",
          text: JSON.stringify({ skills: await catalog() }, null, 2),
        },
      ],
    })
  );

  server.resource(
    "velnex-usage",
    "velnex://usage",
    {
      description: "Rolling 24h Velnex usage",
      mimeType: "application/json",
    },
    async () => ({
      contents: [
        {
          uri: "velnex://usage",
          mimeType: "application/json",
          text: JSON.stringify(await getUsage(), null, 2),
        },
      ],
    })
  );

  server.resource(
    "velnex-sites",
    "velnex://sites",
    {
      description: "Connected WordPress sites (no secrets)",
      mimeType: "application/json",
    },
    async () => {
      const sites = await listSites();
      return {
        contents: [
          {
            uri: "velnex://sites",
            mimeType: "application/json",
            text: JSON.stringify(
              {
                sites: sites.map((s) => ({
                  id: s.id,
                  name: s.name,
                  url: s.url,
                  connectedAt: s.connectedAt,
                  pluginVersion: s.pluginVersion ?? null,
                })),
              },
              null,
              2
            ),
          },
        ],
      };
    }
  );

  server.registerPrompt(
    "wordpress-task",
    {
      description: "Plan a WordPress task with the right Velnex skill and tools",
      argsSchema: {
        goal: z.string().describe("What the user wants done on WordPress"),
      },
    },
    async ({ goal }) => {
      const matched = await loadSkill(undefined, goal);
      return {
        messages: [
          {
            role: "user" as const,
            content: {
              type: "text" as const,
              text: `WordPress goal: ${goal}

Use Velnex MCP tools. Start with site_info or health_check if the site is unknown.
Load the best skill before builder edits. Prefer content_edit over full GET+PUT.
Keep posts as draft unless the user asks to publish. For themes: draft → preview → explicit publish.

Skill match:
${JSON.stringify(matched, null, 2)}`,
            },
          },
        ],
      };
    }
  );

  server.registerPrompt(
    "elementor-edit",
    {
      description: "Safe Elementor text edit workflow",
      argsSchema: {
        page_hint: z.string().describe("Page title, slug, or id hint"),
        change: z.string().describe("What text/visual change is requested"),
      },
    },
    async ({ page_hint, change }) => {
      const skill = await loadSkill("elementor");
      const body =
        typeof skill === "object" && skill && "body" in skill
          ? String((skill as { body: string }).body)
          : "";
      return {
        messages: [
          {
            role: "user" as const,
            content: {
              type: "text" as const,
              text: `Edit Elementor page related to: ${page_hint}
Requested change: ${change}

Follow the Elementor skill strictly (meta _elementor_data, content_search → content_edit).
Optionally call elementor_list_widgets first.

${body}`,
            },
          },
        ],
      };
    }
  );

  return server;
}
