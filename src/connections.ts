import { randomUUID } from "node:crypto";
import { mkdir, readFile, writeFile } from "node:fs/promises";
import { AsyncLocalStorage } from "node:async_hooks";
import { homedir } from "node:os";
import { join } from "node:path";
import type { ConnectedSite } from "./types.js";
import { normalizeUrl, siteIdFromUrl } from "./store.js";

export interface McpConnection {
  id: string;
  /** OAuth/state token for WP authorize callback */
  state: string;
  status: "pending" | "connected" | "rejected";
  siteUrl?: string;
  site?: ConnectedSite;
  createdAt: string;
  connectedAt?: string;
  label?: string;
}

interface ConnectionsStore {
  connections: McpConnection[];
}

export const connectionContext = new AsyncLocalStorage<{ connectionId: string }>();

function dataDir(): string {
  return process.env.VELNEX_DATA_DIR || join(homedir(), ".velnex");
}

function storePath(): string {
  return join(dataDir(), "connections.json");
}

async function load(): Promise<ConnectionsStore> {
  try {
    return JSON.parse(await readFile(storePath(), "utf8")) as ConnectionsStore;
  } catch {
    return { connections: [] };
  }
}

async function save(store: ConnectionsStore): Promise<void> {
  await mkdir(dataDir(), { recursive: true });
  await writeFile(storePath(), JSON.stringify(store, null, 2), "utf8");
}

/** Public base URL ChatGPT & WordPress can reach (Render / ngrok / custom). */
export function publicBaseUrl(): string {
  const raw =
    process.env.VELNEX_PUBLIC_URL ||
    process.env.RENDER_EXTERNAL_URL ||
    (process.env.RENDER_EXTERNAL_HOSTNAME
      ? `https://${process.env.RENDER_EXTERNAL_HOSTNAME}`
      : "") ||
    `http://${process.env.VELNEX_HTTP_HOST || "127.0.0.1"}:${process.env.PORT || process.env.VELNEX_HTTP_PORT || 3847}`;
  return raw.replace(/\/$/, "");
}

/** Stable WordPress Application app_id (UUID). */
export function velnexAppId(): string {
  return process.env.VELNEX_WP_APP_ID || "01965f3a-7b2d-7000-8000-000000000001";
}

export function mcpUrlFor(connectionId: string): string {
  return `${publicBaseUrl()}/c/${connectionId}`;
}

export function buildAuthorizeUrl(siteUrl: string, state: string): string {
  const base = normalizeUrl(siteUrl);
  const success = `${publicBaseUrl()}/auth/wp-callback?state=${encodeURIComponent(state)}`;
  const reject = `${publicBaseUrl()}/auth/rejected?state=${encodeURIComponent(state)}`;
  const stamp = new Date()
    .toISOString()
    .replace(/[-:TZ.]/g, "")
    .slice(0, 14);
  const appName = `Velnex-${stamp}`;

  const u = new URL(`${base}/wp-admin/authorize-application.php`);
  u.searchParams.set("app_name", appName);
  u.searchParams.set("app_id", velnexAppId());
  u.searchParams.set("success_url", success);
  u.searchParams.set("reject_url", reject);
  return u.toString();
}

export async function createConnection(siteUrl?: string): Promise<{
  connection: McpConnection;
  mcp_url: string;
  authorize_url: string | null;
}> {
  const id = randomUUID();
  const state = randomUUID();
  const connection: McpConnection = {
    id,
    state,
    status: "pending",
    siteUrl: siteUrl ? normalizeUrl(siteUrl) : undefined,
    createdAt: new Date().toISOString(),
  };
  const store = await load();
  store.connections.push(connection);
  // Keep last 200
  if (store.connections.length > 200) {
    store.connections = store.connections.slice(-200);
  }
  await save(store);

  return {
    connection,
    mcp_url: mcpUrlFor(id),
    authorize_url: siteUrl ? buildAuthorizeUrl(siteUrl, state) : null,
  };
}

export async function getConnection(id: string): Promise<McpConnection | null> {
  const store = await load();
  return store.connections.find((c) => c.id === id) ?? null;
}

export async function getConnectionByState(state: string): Promise<McpConnection | null> {
  const store = await load();
  return store.connections.find((c) => c.state === state) ?? null;
}

export async function completeConnectionFromWp(opts: {
  state: string;
  siteUrl: string;
  userLogin: string;
  password: string;
}): Promise<McpConnection> {
  const store = await load();
  const idx = store.connections.findIndex((c) => c.state === opts.state);
  if (idx < 0) {
    throw new Error("Unknown or expired authorize state. Start connect again.");
  }

  const url = normalizeUrl(opts.siteUrl || store.connections[idx].siteUrl || "");
  if (!url) throw new Error("Missing site_url from WordPress callback.");

  const site: ConnectedSite = {
    id: siteIdFromUrl(url),
    name: new URL(url).hostname,
    url,
    username: opts.userLogin,
    appPassword: opts.password,
    connectedAt: new Date().toISOString(),
  };

  store.connections[idx] = {
    ...store.connections[idx],
    status: "connected",
    siteUrl: url,
    site,
    connectedAt: new Date().toISOString(),
  };
  await save(store);

  // Also mirror into global sites store for stdio / default tools
  const { upsertSite } = await import("./store.js");
  await upsertSite(site);

  return store.connections[idx];
}

export async function rejectConnection(state: string): Promise<void> {
  const store = await load();
  const idx = store.connections.findIndex((c) => c.state === state);
  if (idx < 0) return;
  store.connections[idx].status = "rejected";
  await save(store);
}

/** Site for the active HTTP connection context, if any. */
export async function getConnectionSite(): Promise<ConnectedSite | null> {
  const ctx = connectionContext.getStore();
  if (!ctx?.connectionId) return null;
  const conn = await getConnection(ctx.connectionId);
  return conn?.site ?? null;
}

export async function listConnections(): Promise<
  Array<Pick<McpConnection, "id" | "status" | "siteUrl" | "createdAt" | "connectedAt"> & { mcp_url: string }>
> {
  const store = await load();
  return store.connections
    .slice()
    .reverse()
    .slice(0, 50)
    .map((c) => ({
      id: c.id,
      status: c.status,
      siteUrl: c.siteUrl,
      createdAt: c.createdAt,
      connectedAt: c.connectedAt,
      mcp_url: mcpUrlFor(c.id),
    }));
}
