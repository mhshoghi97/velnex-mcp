import type { ConnectedSite, WpRequestOptions } from "./types.js";

export class WpClient {
  constructor(private readonly site: ConnectedSite) {}

  get url(): string {
    return this.site.url.replace(/\/$/, "");
  }

  private authHeader(): string {
    const token = Buffer.from(
      `${this.site.username}:${this.site.appPassword.replace(/\s+/g, "")}`
    ).toString("base64");
    return `Basic ${token}`;
  }

  async request<T = unknown>(opts: WpRequestOptions): Promise<T> {
    const method = opts.method ?? "GET";
    const url = new URL(opts.path.startsWith("http") ? opts.path : `${this.url}${opts.path}`);

    if (opts.query) {
      for (const [k, v] of Object.entries(opts.query)) {
        if (v !== undefined && v !== null && v !== "") {
          url.searchParams.set(k, String(v));
        }
      }
    }

    if (opts.fields && opts.fields !== "all") {
      url.searchParams.set("_fields", opts.fields);
    }

    const headers: Record<string, string> = {
      Authorization: this.authHeader(),
      Accept: "application/json",
      "User-Agent": "Velnex-MCP/1.0",
    };

    let body: string | undefined;
    if (opts.body !== undefined && method !== "GET") {
      headers["Content-Type"] = "application/json";
      body = JSON.stringify(opts.body);
    }

    const res = await fetch(url.toString(), { method, headers, body });
    const text = await res.text();
    let data: unknown = text;
    try {
      data = text ? JSON.parse(text) : null;
    } catch {
      /* keep raw text */
    }

    if (!res.ok) {
      const msg =
        typeof data === "object" && data && "message" in data
          ? String((data as { message: string }).message)
          : text || res.statusText;
      throw new Error(`WordPress ${res.status}: ${msg}`);
    }

    return data as T;
  }

  /** Core WP REST */
  rest<T = unknown>(
    method: WpRequestOptions["method"],
    endpoint: string,
    body?: unknown,
    fields?: string
  ): Promise<T> {
    const path = endpoint.startsWith("/")
      ? `/wp-json${endpoint.startsWith("/wp-json") ? endpoint.slice("/wp-json".length) : endpoint}`
      : `/wp-json/${endpoint}`;
    return this.request<T>({ method, path, body, fields });
  }

  /** Velnex plugin routes */
  velnex<T = unknown>(
    method: WpRequestOptions["method"],
    route: string,
    body?: unknown,
    query?: Record<string, string | number | boolean | undefined>
  ): Promise<T> {
    const path = `/wp-json/velnex/v1/${route.replace(/^\//, "")}`;
    return this.request<T>({ method, path, body, query });
  }

  async ping(): Promise<{
    name: string;
    url: string;
    version?: string;
    plugin_version?: string;
    active_theme?: unknown;
    plugins?: unknown;
  }> {
    try {
      return await this.velnex("GET", "site-info");
    } catch {
      const root = await this.request<{ name?: string; url?: string; description?: string }>({
        path: "/wp-json/",
      });
      return {
        name: root.name ?? this.site.name,
        url: root.url ?? this.url,
      };
    }
  }
}

export async function withSite(
  siteUrlOrId: string | undefined,
  fn: (client: WpClient, site: ConnectedSite) => Promise<unknown>
): Promise<unknown> {
  const { getSite } = await import("./store.js");
  const { bumpUsage } = await import("./usage.js");
  const site = await getSite(siteUrlOrId);
  if (!site) {
    throw new Error(
      "No connected site. Call connect_site with site_url (and username + app_password), or set VELNEX_SITE_URL / VELNEX_USERNAME / VELNEX_APP_PASSWORD."
    );
  }
  await bumpUsage(1);
  return fn(new WpClient(site), site);
}
