# Keystone 4 and Keen 4 — Shaping Notes

## Scope

Move Cortex onto Keystone 4.0 (packages own their MCP tools; `McpHooks::tools()` / `toolsFor()` removed) and Keen 4.0 (history is opt-in per package; `AuditHooks::redact()` removed). The owner needs no backwards compatibility.

1. Drop `PackageIntegration::hookTools()` (it calls the removed `McpHooks::toolsFor()`) and every doc comment naming `McpHooks::tools()`. Keep the `instructions()` and `description()` hooks.
2. Close the tool-discovery gap: Keen 4's history tool is added by a package in its server's `createContext()`, not in `TOOLS`, so `Package::tools()` no longer sees every tool a server serves. Cortex must learn the real list.
3. Opt Cortex itself in to Keen 4 history: `cortex.keen.history.routes` / `.mcp` (strict booleans, default true), `Keen::historyRoutes('cortex')`, `Keen::historyTools('cortex')` in `CortexServer::createContext()`. Replace any `redact()` with `redactFor()`.
4. Require `refactor-circus/keystone ^4.0` and `refactor-circus/keen ^4.0`.
5. `Http::preventStrayRequests()` in the test base; no test reaches a real LLM.

Out: changes to Keystone or Keen themselves, tagging, the Cortex release number.

## Decisions

All decided during build, pending owner review.

- D1. **How Cortex learns a package server's tools.** Cortex builds the server (laravel/mcp's `FakeTransporter`, so no I/O and no `boot()`), calls `createContext()`, and reads the tools the context was built with through `ServerContextRebuilder::tools()`: `ToolSearch` groups flattened, class strings and instances kept as given, in the server's order, the first of a name winning. This is exactly what the server serves, so `Keen::historyTools()`, and anything else a package adds there, reaches agents with its flag semantics intact (`{key}.keen.history.mcp`, `{key}.audit.enabled` and `keen.history.enabled` are read by Keen while the context is built).
- D2. **When it is read.** Once per tool registry, like the declared tools before: the result is memoised in `PackageIntegrations` and dropped when a new `ToolRegistry` instance pulls. Registrations are process-wide (singletons, also under Octane), so a per-request answer would leak; reading once keeps the lifecycle the registry already had. A flag flipped after the registry was built takes effect in the next process (as a route cache does).
- D3. **Authorization.** The list is not filtered by a tool's `shouldRegister()` at discovery, for the same reason (it can depend on the request); `Package::tools()` never filtered either. Each call still runs the tool's own request authorization: Keen 4's history tool refuses a guest and needs the package's history rule, `viewAuditLog` or `keen.entries.view`.
- D4. **A context that throws** is reported and Cortex falls back to the declared `TOOLS` (`Package::tools()`), so one broken package never hides the others.
- D5. **Agents keep history tools.** A package that opts in to Keen 4 history on MCP offers `{key}__list-{key}-history-tool` to agents, as Keen 3's hook did. Virtual servers keep refusing history tools (`VirtualServerEntries`). Cortex's own tools, its history tool included, are still never offered to agents.
- D6. **Cortex's history.** `cortex.keen.history.{routes,mcp}` from `CORTEX_KEEN_HISTORY_ROUTES` / `CORTEX_KEEN_HISTORY_MCP` through `FILTER_VALIDATE_BOOLEAN`, default true (Cortex's API and MCP run behind `auth:api`). The route is registered from `CortexServiceProvider::boot()` in Cortex's API group (`loadApiRoutesFrom()` with a closure), so it keeps `cortex.history.index`, `/cortex/history` and Cortex's middleware. The tool joins `CortexServer`'s `ToolSearch` group in `createContext()`, assigned from `TOOLS` so building twice adds it once.
- D7. **redact().** Cortex calls neither `redact()` nor any other redaction hook, so there is nothing to replace; recorded so the item is not lost.
- D8. **Tests.** `Http::preventStrayRequests()` in `TestCase::setUp()`. The file-database test trait also loads Keen's migrations, which Keen only publishes, so Keen's writes find their tables. Tests that hooked tools onto a server use fixture servers that add tools in `createContext()` instead; a new fixture package declares `Keen::historyTools()`.
- D9. **Local linking.** Keystone 4 and Keen 4 are unmerged; the gitignored `composer.local.json` links their job worktrees as path repositories. Keen 4's manifest still requires `keystone ^3.0.1`, so the local manifest pins Keystone as `4.0.x-dev as 3.0.99`. Keen must widen that constraint before release (Keen's spec, not this one).
- D10. **Version.** The branch alias (`3.0.x-dev`) and OpenAPI `info.version` stay; requiring Keystone 4 is breaking for hosts, so the release number is the owner's call.

## Context

- Keystone job worktree `../Keystone--2026-12-18-1750-packages-own-their-mcp-tools` (UPGRADE "Upgrading to 4.0 from 3.x").
- Keen job worktree `../Keen--2026-12-18-1750-history-is-opt-in-per-package` (UPGRADE "Upgrading to 4.0 from 3.x", `Keen::historyRoutes()`, `historyTools()`, `servesHistory()`).
- No product docs constrain this.

## Standards

- cortex/domains: the discovery stays in the `Integration` domain.
- architecture/configuration: new strict-boolean flags in `config/cortex.php`.
- architecture/dependencies: requirement bumps.
- cortex/mcp-tools: `CortexServer` tool list.
- cortex/testbench-environment: test base changes.
