#!/usr/bin/env node
import { StdioServerTransport } from "@modelcontextprotocol/sdk/server/stdio.js";
import { createVelnexServer, MCP_VERSION } from "./server.js";

async function main(): Promise<void> {
  const mode = (process.env.VELNEX_TRANSPORT || "stdio").toLowerCase();
  if (mode === "http") {
    await import("./http.js");
    return;
  }

  const server = createVelnexServer();
  const transport = new StdioServerTransport();
  await server.connect(transport);
  console.error(`Velnex MCP ${MCP_VERSION} running on stdio`);
}

main().catch((err) => {
  console.error("Fatal:", err);
  process.exit(1);
});
