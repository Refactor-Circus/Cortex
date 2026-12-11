Risk: high

## What changed
- New `VirtualServer` domain: models, versions (immutable), policies, 10 actions with events, Data, HTTP controllers/requests/resources, 9 MCP tools (`CortexServer::TOOLS` 33 to 42; delete answers text only, D-112).
- Serving: `VirtualMcpServer` and `VirtualServerFactory` build tools per request on `mcp/virtual/{server}` (ULID). `Support\AgentAsMcpTool` exposes agents as tools.
- Schema and config: migration `2026_12_11_000002` (3 tables), new `tables`, `policies` and `mcp.virtual` config keys, five new `cortex.virtual-servers.*` abilities.
- Orphans command gains `--servers`. Atrium pages and components, rebuilt `dist/atrium`, regenerated `openapi.json` and client schema, docs (CHANGELOG v3.2.0, README, UPGRADE, policies).
- About 200 files, +16.9k lines.

## Why
Hosts and Atrium users need DB-defined MCP servers, optionally owned, exposing tools and agents with versioned, published instructions (NEX-12, v3.2.0). Decisions that shaped it: ULID in the serve URL (D-101), fail closed for owner-unaware policies (D-102), per-call `run` re-check (D-103), identical 404s for refused, unknown and malformed (D-106), prompt cap constant of 10000 (D-107), re-publish of older versions (D-108), `tools/list` hides agents the caller cannot run (D-109).

## Look at
- `src/Domains/VirtualServer/Support/VirtualMcpServer.php:1`: the per-request connect check and the uniform 404 behaviour.
- `src/Domains/VirtualServer/Services/VirtualServerFactory.php:1`: name collisions, stale entries and `run` filtering.
- `src/Domains/VirtualServer/Policies/VirtualServerPolicy.php:1`: owned/unowned hybrid rule and fail-closed handling.
- `src/CortexServiceProvider.php:1`: conditional route registration (enabled and non-empty middleware).
- `database/migrations/2026_12_11_000002_create_cortex_virtual_server_tables.php:1`: pivot FK choices and indexes.

## Tested
Round 3 gate: PASS (`composer test`: phpstan, pint, pest 1985 tests; ringside check). Criteria map to tests:
- 1-2 migration, model, renamed tables: `VirtualServerMigrationTest`, `VirtualServerModelTest`, `VirtualServersRenamedTablesTest`.
- 3-8 actions, parity, owners, resources: `VirtualServerActionsTest`, `VirtualServersParityTest`, `OwnedVirtualServersTest`, `VirtualServerResourcesTest`.
- 9 authorization: `VirtualServerPolicyTest`, `CortexAbilitiesTest`.
- 10-15 serving, access, cache, hiding: `VirtualServerRouteTest`, `VirtualServerAccessTest`, `VirtualServerServingTest`, `VirtualServerCacheTest`, `VirtualServerToolsTest`, `AgentAsMcpToolTest`.
- 16-17 audit and orphans: `VirtualServerAuditTest`, `OrphanedVirtualAgentsCommandTest`.
- 18 Atrium: vitest `virtual-servers.test.ts`, `virtual-server.test.ts`.
- 19-20 `OpenApiTest`, `DocsTest`. Other doc items are review-only.

## Risks
- Exposed agents spend model tokens for any caller with `connect` and `run`; no rate or cost limit.
- The serve URL relies on the ULID and on the configured middleware authenticating.
- Host policies without `*Owned` methods are denied for owned servers (UPGRADE notes this).
- Public contract growth: config keys, abilities, tools, schema. Hosts must publish updated config or rely on the per-key fallbacks.
- Per-request tool building is uncached.
- The D-101 departure from `models/stored-identifiers` is logged in `standards-feedback.md`.
- Findings left: none (nits: 0).
