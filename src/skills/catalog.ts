import { homedir } from "node:os";
import { join } from "node:path";
import { mkdir, readFile, readdir, writeFile, unlink } from "node:fs/promises";

export interface SkillMeta {
  name: string;
  description: string;
  builtin: boolean;
  resources?: string[];
}

export interface SkillDoc {
  name: string;
  description: string;
  body: string;
  resources?: Record<string, string>;
}

const BUILTIN: Record<string, SkillDoc> = {
  "setup-guide": {
    name: "setup-guide",
    description: "Connect a WordPress site to Velnex MCP and verify the bridge",
    body: `# Setup guide

1. Install the Velnex MCP plugin on the WordPress site and activate it.
2. Create an Application Password (Users → Profile) for an Administrator.
3. Call connect_site with site_url, username, app_password.
4. Call site_info and confirm plugin_version and features.content_edit / cli / draft_theme.
5. Prefer content_edit for large fields; prefer draft themes before file edits.
6. Destructive CLI returns approval_url — show it to the user; poll check_approval_status.
`,
  },
  elementor: {
    name: "elementor",
    description: "Edit Elementor pages safely without corrupting layout JSON",
    body: `# Elementor

## Where content lives
- Visible widget text is in post meta \`_elementor_data\` (JSON), NOT post_content.
- Use content_search + content_edit with target_type=meta, meta_key=_elementor_data.

## Safe edit flow
1. rest_api GET /wp/v2/pages?search=... to find the page id.
2. content_search pattern for the exact phrase (paste snippet verbatim as old_content).
3. content_edit with match-once; use replace_all only when intentional.
4. Keep JSON escaping identical (" for quotes). Do not rewrite the whole blob via GET+PUT.
5. After edits, clear Elementor CSS cache if needed: run_wp_cli "cache flush" or Elementor → Tools.

## Do not
- Hand-edit serialized PHP
- Replace entire _elementor_data unless you loaded and merged carefully
- Use raw SQL REPLACE on builder tables
`,
    resources: {
      "meta-keys": `_elementor_data, _elementor_edit_mode, _elementor_template_type, _elementor_version`,
    },
  },
  gutenberg: {
    name: "gutenberg",
    description: "Create and edit Gutenberg block markup correctly",
    body: `# Gutenberg

- Store content as block comments in post_content via rest_api or content_edit (target_type=post, field=post_content).
- Prefer draft status until the user asks to publish.
- For images from upload_media, paste the returned image_block as-is — do not invent width/srcset attributes.
- Use <!-- wp:paragraph --> etc. Valid block markup opens cleanly in the editor.
- Large text swaps: content_search then content_edit, not full GET+PUT.
`,
  },
  "seo-audit": {
    name: "seo-audit",
    description: "On-page SEO checklist using Velnex tools",
    body: `# SEO audit

1. audit_page with categories ["seo","performance","accessibility"] on the public URL.
2. Check title/meta: Yoast/RankMath store in post meta — content_search on those keys.
3. Headings and alt text: get_page_html with selector main or article.
4. Sitemap / robots: rest_api or run_wp_cli option get.
5. Fix content with content_edit; fix theme with draft theme + edit_file.
6. Re-audit only once after changes are live (refresh=true).
`,
  },
  "edit-content": {
    name: "edit-content",
    description: "General safe content editing playbook",
    body: `# Edit content

- Identify builder: Elementor → load_skill elementor; Divi shortcodes in post_content; classic/Gutenberg → post_content.
- Never round-trip huge fields through the model: content_search → content_edit.
- New posts/pages: rest_api POST with status draft unless user asks to publish.
- DELETE moves to trash; force is stripped.
`,
  },
  design: {
    name: "design",
    description: "Theme and design changes via draft preview publish",
    body: `# Design / themes

1. create_draft_theme (or create_classic_theme for a new theme).
2. get_file_outline / list_files / read_file before edits.
3. Prefer edit_file for surgical changes; write_file for new files.
4. get_preview_url — user must review.
5. publish_draft_theme only after explicit "publish / go live" AND confirm=true.
6. Confirm backup first when possible.
`,
  },
  caching: {
    name: "caching",
    description: "Clear caches after content or theme changes",
    body: `# Caching

After content/theme/plugin changes that do not appear on the front:
- run_wp_cli "cache flush" (detects LiteSpeed, WP Rocket, W3TC when present).
- Elementor: regenerate CSS from Elementor tools if styles stale.
- CDN / host cache may need manual purge — say so when server-level.
`,
  },
};

function userSkillsDir(): string {
  return process.env.VELNEX_DATA_DIR
    ? join(process.env.VELNEX_DATA_DIR, "skills")
    : join(homedir(), ".velnex", "skills");
}

export function listBuiltinSkills(): SkillMeta[] {
  return Object.values(BUILTIN).map((s) => ({
    name: s.name,
    description: s.description,
    builtin: true,
    resources: s.resources ? Object.keys(s.resources) : [],
  }));
}

export async function listUserSkills(): Promise<SkillMeta[]> {
  try {
    const dir = userSkillsDir();
    const files = await readdir(dir);
    const out: SkillMeta[] = [];
    for (const f of files) {
      if (!f.endsWith(".json")) continue;
      try {
        const raw = JSON.parse(await readFile(join(dir, f), "utf8")) as SkillDoc;
        out.push({
          name: raw.name,
          description: raw.description,
          builtin: false,
          resources: raw.resources ? Object.keys(raw.resources) : [],
        });
      } catch {
        /* skip bad files */
      }
    }
    return out;
  } catch {
    return [];
  }
}

export async function catalog(): Promise<SkillMeta[]> {
  return [...listBuiltinSkills(), ...(await listUserSkills())];
}

export async function loadSkill(
  name?: string,
  query?: string,
  resource?: string
): Promise<unknown> {
  if (!name && !query) {
    return { skills: await catalog() };
  }

  if (query && !name) {
    const all = await catalog();
    const q = query.toLowerCase();
    const ranked = all
      .map((s) => {
        const hay = `${s.name} ${s.description}`.toLowerCase();
        let score = 0;
        for (const part of q.split(/\s+/)) {
          if (hay.includes(part)) score += 1;
          if (s.name.includes(part)) score += 2;
        }
        return { ...s, score };
      })
      .filter((s) => s.score > 0)
      .sort((a, b) => b.score - a.score);
    if (ranked.length === 1) {
      return loadSkill(ranked[0].name);
    }
    return { candidates: ranked.slice(0, 8) };
  }

  const skillName = name!;
  let doc: SkillDoc | undefined = BUILTIN[skillName];
  if (!doc) {
    try {
      const raw = await readFile(join(userSkillsDir(), `${skillName}.json`), "utf8");
      doc = JSON.parse(raw) as SkillDoc;
    } catch {
      return { error: `Skill not found: ${skillName}`, catalog: await catalog() };
    }
  }

  if (resource) {
    const text = doc.resources?.[resource];
    if (!text) {
      return {
        error: `Resource not found: ${resource}`,
        available: Object.keys(doc.resources ?? {}),
      };
    }
    return { name: doc.name, resource, content: text };
  }

  return {
    name: doc.name,
    description: doc.description,
    body: doc.body,
    resources: Object.keys(doc.resources ?? {}),
  };
}

export async function saveSkill(opts: {
  name: string;
  description: string;
  body: string;
  resources?: Record<string, string>;
  delete?: boolean;
}): Promise<unknown> {
  const dir = userSkillsDir();
  await mkdir(dir, { recursive: true });
  const path = join(dir, `${opts.name}.json`);
  if (opts.delete) {
    try {
      await unlink(path);
      return { status: "deleted", name: opts.name };
    } catch {
      return { status: "not_found", name: opts.name };
    }
  }
  if (BUILTIN[opts.name]) {
    return { error: "Cannot overwrite a built-in skill; pick another name." };
  }
  const doc: SkillDoc = {
    name: opts.name,
    description: opts.description.slice(0, 200),
    body: opts.body,
    resources: opts.resources,
  };
  await writeFile(path, JSON.stringify(doc, null, 2), "utf8");
  return { status: "saved", name: opts.name };
}
