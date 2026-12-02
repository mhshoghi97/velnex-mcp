import { mkdir, readFile, writeFile } from "node:fs/promises";
import { homedir } from "node:os";
import { join } from "node:path";

interface UsageState {
  windowStart: number;
  count: number;
  dailyLimit: number;
  resetsBanked: number;
}

function path(): string {
  const dir = process.env.VELNEX_DATA_DIR || join(homedir(), ".velnex");
  return join(dir, "usage.json");
}

const DAY_MS = 24 * 60 * 60 * 1000;

async function load(): Promise<UsageState> {
  try {
    const raw = JSON.parse(await readFile(path(), "utf8")) as UsageState;
    if (Date.now() - raw.windowStart > DAY_MS) {
      return {
        windowStart: Date.now(),
        count: 0,
        dailyLimit: raw.dailyLimit || 2000,
        resetsBanked: raw.resetsBanked || 0,
      };
    }
    return raw;
  } catch {
    return {
      windowStart: Date.now(),
      count: 0,
      dailyLimit: Number(process.env.VELNEX_DAILY_LIMIT || 2000),
      resetsBanked: 0,
    };
  }
}

async function save(state: UsageState): Promise<void> {
  const dir = process.env.VELNEX_DATA_DIR || join(homedir(), ".velnex");
  await mkdir(dir, { recursive: true });
  await writeFile(path(), JSON.stringify(state, null, 2), "utf8");
}

export async function getUsage(): Promise<{
  used: number;
  limit: number;
  remaining: number;
  resets_banked: number;
  window_resets_at: string;
}> {
  const s = await load();
  return {
    used: s.count,
    limit: s.dailyLimit,
    remaining: Math.max(0, s.dailyLimit - s.count),
    resets_banked: s.resetsBanked,
    window_resets_at: new Date(s.windowStart + DAY_MS).toISOString(),
  };
}

export async function bumpUsage(n = 1): Promise<void> {
  const s = await load();
  s.count += n;
  await save(s);
}

export async function useReset(confirm: boolean): Promise<unknown> {
  const s = await load();
  const usage = await getUsage();
  if (usage.used < usage.limit * 0.8 && !confirm) {
    return {
      spent: false,
      reason: "Under 80% of daily limit; pass confirm=true to spend a reset anyway.",
      usage,
    };
  }
  if (s.resetsBanked < 1) {
    return { spent: false, reason: "No banked resets", usage };
  }
  s.resetsBanked -= 1;
  s.count = 0;
  s.windowStart = Date.now();
  await save(s);
  return { spent: true, usage: await getUsage() };
}
