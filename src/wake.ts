import { publicBaseUrl } from "./connections.js";

export function wakeUrl(base?: string): string {
  return `${(base || publicBaseUrl()).replace(/\/$/, "")}/wake`;
}

/**
 * Hit /wake repeatedly until the Render (or other) free tier instance is up.
 * Useful before ChatGPT MCP calls or WordPress authorize callback.
 */
export async function wakeServer(opts?: {
  baseUrl?: string;
  attempts?: number;
  delayMs?: number;
  waitAfterMs?: number;
}): Promise<{
  awake: boolean;
  attempts: number;
  latency_ms: number | null;
  wake_url: string;
  waited_after_ms: number;
  message: string;
}> {
  const attempts = Math.min(30, Math.max(1, opts?.attempts ?? 12));
  const delayMs = Math.min(15000, Math.max(500, opts?.delayMs ?? 3000));
  const waitAfterMs = Math.min(15000, Math.max(0, opts?.waitAfterMs ?? 2000));
  const url = wakeUrl(opts?.baseUrl);

  let lastError = "";
  for (let i = 1; i <= attempts; i++) {
    const t0 = Date.now();
    try {
      const res = await fetch(url, {
        method: "GET",
        headers: { Accept: "application/json", "User-Agent": "Velnex-Wake/1.1" },
        signal: AbortSignal.timeout(25000),
      });
      if (res.ok) {
        if (waitAfterMs > 0) {
          await new Promise((r) => setTimeout(r, waitAfterMs));
        }
        return {
          awake: true,
          attempts: i,
          latency_ms: Date.now() - t0,
          wake_url: url,
          waited_after_ms: waitAfterMs,
          message:
            i === 1
              ? "Server already awake."
              : `Woke after ${i} attempt(s). Safe to continue with MCP / authorize.`,
        };
      }
      lastError = `HTTP ${res.status}`;
    } catch (e) {
      lastError = e instanceof Error ? e.message : String(e);
    }
    if (i < attempts) {
      await new Promise((r) => setTimeout(r, delayMs));
    }
  }

  return {
    awake: false,
    attempts,
    latency_ms: null,
    wake_url: url,
    waited_after_ms: 0,
    message: `Still sleeping or unreachable after ${attempts} tries. Last error: ${lastError}. Open ${url} in a browser and wait ~30–60s.`,
  };
}
