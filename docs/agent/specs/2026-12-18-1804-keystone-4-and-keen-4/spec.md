# Keystone 4 and Keen 4

## Goal

Cortex builds on Keystone 4.0 and Keen 4.0: it reads every tool a package's MCP server really serves (including tools added in `createContext()`, such as Keen 4's history tool), and opts its own history in to Keen 4.

## Acceptance criteria

1. `composer.json` requires `refactor-circus/keystone` `^4.0` and `refactor-circus/keen` `^4.0`.
2. Nothing in `src/` calls `McpHooks::tools()` or `McpHooks::toolsFor()`; `PackageIntegration::hookTools()` is gone, and no doc comment in `src/` names `McpHooks::tools()`. Instructions and descriptions still reach package servers and tools through `McpHooks::instructions()` / `description()`.
3. A pulled package's tools are those its server's `createContext()` builds, `ToolSearch` groups flattened, class strings and instances alike, in order, the first of a name winning; `{key}.cortex.tools` still filters them by bare name.
4. A fixture package whose server spreads `Keen::historyTools('{key}')` in `createContext()` offers `{key}__list-{key}-history-tool` to agents while `{key}.keen.history.mcp` is `true` and the package audits; not while the flag is off or not exactly `true`, nor while `{key}.audit.enabled` is off.
5. The discovered history tool keeps its authorization when an agent calls it: a guest is refused, a signed-in user the package's rule allows gets the package's entries.
6. A server whose `createContext()` throws is reported, and its declared `TOOLS` are offered instead.
7. `cortex.keen.history.routes` and `cortex.keen.history.mcp` exist in `config/cortex.php`, are booleans read from `CORTEX_KEEN_HISTORY_ROUTES` / `CORTEX_KEEN_HISTORY_MCP` and default to `true`.
8. With the routes flag on, `GET /cortex/history` (`cortex.history.index`) is served behind Cortex's route middleware; with it off, the route is not registered.
9. With the MCP flag on, `CortexServer`'s tool search finds `list-cortex-history-tool`; with it off, or `cortex.audit.enabled` off, it does not. Building the context twice adds it once. Cortex's history tool is never offered to agents.
10. Cortex calls no removed Keen API (`AuditHooks::redact()`).
11. The test base calls `Http::preventStrayRequests()`, so no test reaches a real LLM or any other host.
12. Docs (README, AGENTS.md, UPGRADE.md, CHANGELOG, Boost skill, config comments) describe Keystone 4 / Keen 4 behaviour and no longer mention tool hooks.

## Design

- `PackageIntegrations::serverTools(Package)` (`@internal`): builds `$package->server` with `['transport' => new FakeTransporter]`, calls `createContext()`, reads `ServerContextRebuilder::tools()`, flattens the `ToolSearch` group, keeps `Laravel\Mcp\Server\Tool` instances and class strings. Memoised per package key; the memo is dropped in `registerTools()` when a new registry pulls. A `Throwable` is reported and `Package::tools()` is used. `PackageIntegration::namedTools()` reads it.
- `CortexServer::createContext()`: `$this->tools = [ToolSearch::class => [...self::TOOLS, ...Keen::historyTools('cortex')]]`, then the parent.
- `CortexServiceProvider::boot()`: `$this->loadApiRoutesFrom(fn () => Keen::historyRoutes('cortex'))`.
- `config/cortex.php`: a `keen.history` section with `routes` and `mcp`.
- Tests: `Http::preventStrayRequests()` in `TestCase::setUp()`; Keen's migrations in `FileDatabaseMigrations`; a `Chronicle` fixture package (server adds `Keen::historyTools('chronicle')` and test-supplied tools in `createContext()`); the `Hooked` fixture becomes `Chronicle`'s context tool; `AlphaServer` adds test-supplied tools in `createContext()` for the D-015 name tests.

## Out of scope

Changes to Keystone or Keen; filtering discovered tools by `shouldRegister()`; the release number and branch alias; regenerating the TypeScript client unless `openapi.json` changes.

## Risks and open questions

- Building a server context per package once per registry runs the package's `createContext()` (and Keystone's instructions hook) outside an MCP request. A package whose `createContext()` depends on the request would be read in whatever state the first reader had (D2, D3).
- The local link aliases Keystone 4 as 3.0.99 for Keen 4's stale constraint (D9).
