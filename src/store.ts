import { mkdir, readFile, writeFile } from "node:fs/promises";
import { homedir } from "node:os";
import { join } from "node:path";
import type { ConnectedSite, SitesStore } from "./types.js";

function dataDir(): string {
  return process.env.VELNEX_DATA_DIR || join(homedir(), ".velnex");
}

function storePath(): string {
  return join(dataDir(), "sites.json");
}

async function ensureDir(): Promise<void> {
  await mkdir(dataDir(), { recursive: true });
}

export async function loadStore(): Promise<SitesStore> {
  try {
    const raw = await readFile(storePath(), "utf8");
    return JSON.parse(raw) as SitesStore;
  } catch {
    return { sites: [] };
  }
}

export async function saveStore(store: SitesStore): Promise<void> {
  await ensureDir();
  await writeFile(storePath(), JSON.stringify(store, null, 2), "utf8");
}

export async function listSites(): Promise<ConnectedSite[]> {
  const store = await loadStore();
  return store.sites;
}

export async function getSite(siteUrlOrId?: string): Promise<ConnectedSite | null> {
  // Per-connection MCP URL (/c/:id) scopes credentials to that ChatGPT link
  if (!siteUrlOrId) {
    try {
      const { getConnectionSite } = await import("./connections.js");
      const scoped = await getConnectionSite();
      if (scoped) return scoped;
    } catch {
      /* ignore */
    }
  }

  const store = await loadStore();
  if (!store.sites.length) return null;

  if (!siteUrlOrId) {
    if (store.defaultSiteId) {
      return store.sites.find((s) => s.id === store.defaultSiteId) ?? store.sites[0];
    }
    return store.sites[0];
  }

  const needle = siteUrlOrId.replace(/\/$/, "").toLowerCase();
  return (
    store.sites.find(
      (s) =>
        s.id === siteUrlOrId ||
        s.url.replace(/\/$/, "").toLowerCase() === needle ||
        s.name.toLowerCase() === needle
    ) ?? null
  );
}

export async function upsertSite(site: ConnectedSite): Promise<ConnectedSite> {
  const store = await loadStore();
  const idx = store.sites.findIndex(
    (s) => s.url.replace(/\/$/, "").toLowerCase() === site.url.replace(/\/$/, "").toLowerCase()
  );
  if (idx >= 0) {
    store.sites[idx] = { ...store.sites[idx], ...site };
  } else {
    store.sites.push(site);
  }
  if (!store.defaultSiteId) store.defaultSiteId = site.id;
  await saveStore(store);
  return site;
}

export async function removeSite(siteUrlOrId: string): Promise<boolean> {
  const store = await loadStore();
  const before = store.sites.length;
  const needle = siteUrlOrId.replace(/\/$/, "").toLowerCase();
  store.sites = store.sites.filter(
    (s) =>
      s.id !== siteUrlOrId &&
      s.url.replace(/\/$/, "").toLowerCase() !== needle
  );
  if (store.defaultSiteId && !store.sites.find((s) => s.id === store.defaultSiteId)) {
    store.defaultSiteId = store.sites[0]?.id;
  }
  await saveStore(store);
  return store.sites.length < before;
}

export function normalizeUrl(url: string): string {
  let u = url.trim();
  if (!/^https?:\/\//i.test(u)) u = `https://${u}`;
  return u.replace(/\/$/, "");
}

export function siteIdFromUrl(url: string): string {
  try {
    return new URL(normalizeUrl(url)).hostname.replace(/\./g, "-");
  } catch {
    return Buffer.from(url).toString("base64url").slice(0, 24);
  }
}
