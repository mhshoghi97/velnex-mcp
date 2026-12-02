export interface ConnectedSite {
  id: string;
  name: string;
  url: string;
  username: string;
  appPassword: string;
  connectedAt: string;
  pluginVersion?: string;
}

export interface SitesStore {
  sites: ConnectedSite[];
  defaultSiteId?: string;
}

export interface WpRequestOptions {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  path: string;
  body?: unknown;
  query?: Record<string, string | number | boolean | undefined>;
  fields?: string;
}

export type ToolResult = {
  [x: string]: unknown;
  content: Array<{ type: "text"; text: string }>;
  isError?: boolean;
};

export function ok(data: unknown): ToolResult {
  return {
    content: [
      {
        type: "text",
        text: typeof data === "string" ? data : JSON.stringify(data, null, 2),
      },
    ],
  };
}

export function fail(message: string): ToolResult {
  return {
    content: [{ type: "text", text: message }],
    isError: true,
  };
}
