# Cortex: virtual MCP servers

Ticket: [NEX-12](https://seclock.atlassian.net/browse/NEX-12). Follow-up of `2026-10-23-1917-virtual-and-concrete-mcp-servers` (its D-013 split). Builds on NEX-11 (`2026-12-11-0457-cortex-owned-virtual-agents`, merged in v3.1.0): reuses its owner layer and decisions. Decisions: shape.md (carried D-002, D-007, D-008, D-010, D-014, D-015, D-016; new D-101 to D-105).

## Goal

Hosts and Atrium users define MCP servers in the database, optionally owned, that expose a chosen set of registered tools, virtual agents and concrete agents to MCP clients, with versioned, published instructions. Released as Cortex v3.2.0.

## Acceptance criteria

### Schema and model

1. A migration creates `virtual_servers` (ULID id, `name`, `slug`, nullable `description`, FK-free nullable `published_version_id`, `tools` json default `[]`, `concrete_agents` json default `[]`, nullable `owner_type` (64) and `owner_id` (128), `owner_key` string(255) default `''`, timestamps, unique (`owner_key`, `slug`)), `virtual_server_versions` (ULID id, `virtual_server_id` FK cascade, integer `version`, `content` text, timestamps, unique (`virtual_server_id`, `version`)) and the `virtual_server_agents` pivot (both FKs cascade, unique pair). Table keys are in `Tables::DEFAULTS` and `cortex.tables`; `tests/Modes/RenamedTables` runs create → version → publish → serve with renamed tables. The migration is re-run safe and `down()` drops all three tables.
2. `VirtualServerModel` and `VirtualServerVersionModel` dispatch a `{Entity}{Hook}Event` for every Eloquent hook, have policies registered in `cortex.policies`, and versions are immutable (an update or delete of a version row throws). `VirtualServerModel` keeps `owner_key` in step with the owner pair on save, exactly as `VirtualAgentModel` does (NEX-11 AC 2), with `owner()` and `scopeOwnedBy()`.

### API and MCP management

3. Actions Create, Update (partial, `Missing`), Delete, List (paginated, `all_owners`), Show, and version Create (next number, safe under concurrent creates), List, Show, Publish each dispatch starting and finished events around one transaction, take a `final readonly` `{Action}Data`, and are reached by both HTTP and MCP.
4. HTTP routes `cortex.virtual-servers.{index,store,show,update,destroy}` and `cortex.virtual-servers.versions.{index,store,show,publish}` under `cortex/virtual-servers`, and MCP tools `list|create|show|update|delete-virtual-server-tool` and `list|create|show|publish-virtual-server-version-tool` added to `CortexServer::TOOLS` (33 → 42), each with `outputSchema()`. An HTTP/MCP parity test covers every operation, lists also with empty `data`.
5. Input: `name`, `slug` (unique within the owner), `description`, `tools` (registered tool names, distinct), `virtual_agents` (slugs resolved owner-first then unowned, as NEX-11 sub-agents), `concrete_agents` (registered names). Each entry's MCP name (tool `name()`, agent slug, concrete name) must match the MCP tool-name format; same-name entries across the three lists fail 422 on the later field.
6. Every slug-taking route and tool takes the optional owner pair through `ResolvesOwner`, with NEX-11's rules: 422 for a malformed pair, 403 (MCP `Unauthorized.`) for an inaccessible or nonexistent owner, 404 only for an accessible owner without that slug; no owner means unowned servers only; `all_owners=true` lists across owners for callers allowed to (NEX-11 D-011).
7. An unowned server may not list an owned virtual agent (422, NEX-11 D-017); an owned server may list its owner's agents and unowned agents, never another owner's (422).
8. `VirtualServerResource` and `VirtualServerVersionResource` declare `schema()`; the server resource carries `owner_type`, `owner_id`, `published_version`, the three lists and a `missing` object naming stale entries per list (D-016).

### Authorization

9. New abilities in `CortexAbilities`: `cortex.virtual-servers.{view,create,update,delete,connect}`. `VirtualServerPolicy` asks them for unowned servers and, for owned servers, `viewOwned`, `createOwned`, `viewAnyOwned`, `updateOwned`, `deleteOwned`, `connectOwned` through `AllowsForOwner` (scoped ability, or `view`/`update` on the owner; global ability is a superset, NEX-11 D-015). A host policy without the `*Owned` methods is refused for owned servers (fail closed, D-102). Guests are refused. The version policy defers to its server (`view` reads, `update` adds or publishes).

### Serving

10. The serve route `mcp/virtual/{server}`, where `{server}` is the server's ULID (D-101), is registered only when `cortex.mcp.virtual.enabled === true` and `cortex.mcp.virtual.middleware` is non-empty (D-007, D-015); otherwise it is not registered and a warning says why. Tests cover `enabled` `false`, `null`, `'true'`, `true`, and empty middleware. `route:cache` works.
11. Connecting (initialize and `tools/list`) needs `connect` (or `connectOwned` for an owned server) for the caller; refusal answers the transport 403. An unknown or malformed ULID answers 404 without revealing whether a server exists that the caller may not connect to.
12. `VirtualMcpServer` (on `Laravel\Mcp\Server`) builds its tools per request through `VirtualServerFactory`: registered tools via `ToolRegistry` and `AiToolAsMcpTool`, virtual agents via `AgentFactory`, concrete agents via `AgentRegistry`, each agent wrapped by `Support\AgentAsMcpTool` taking one required `prompt` string with a max length in its schema. Instructions are the published version's content, cached through `PublicationCache` keyed by the server id and forgotten on publish, update and delete.
13. A server with no published version fails with `VirtualServerNotPublishedException` and its own MCP message (D-010).
14. Calling an exposed agent re-checks `run` (`runOwned` for an owned agent) for the caller (D-103); a refusal is an MCP tool error and the server stays served. A missing or empty `prompt` fails validation; an agent runtime failure or a cyclic sub-agent graph (`CircularAgentReferenceException`) is an MCP tool error.
15. Serve-time rules: a tool and an agent with the same MCP name serve the tool and log a warning (D-014); stale tools, virtual agents or concrete agents are skipped with a warning and the rest served (D-016). Warnings go through `WarningLimiter`.

### Runtime, audit, orphans

16. Keen: server create, update, delete and publish are `Auditable` with owner keys in context and the label `{slug}` or `{slug} ({owner_type}:{owner_id})`; history for one server follows its `view` rule, the whole history `cortex.audit.view` (NEX-11 D-018, D-025). Agent calls through a virtual server are recorded as agent runs with the server id in context.
17. The orphans command (NEX-11 D-016, D-024) gains `--servers`: it lists, deletes or reassigns owned servers whose owner is gone, with the same usage errors, exit codes and no-change-on-failure rules.

### Atrium and API description

18. Atrium module: servers index (owner column and filter), create, show/edit (lists with the `missing` markers), versions with publish, and history screens, declared in `atrium/src/integration.json` and the `screens` map, built with Nuxt UI only; vitest covers list/filter requests, the owner pair on detail calls and the missing markers. `dist/atrium` is rebuilt.
19. `openapi.json` (`info.version` 3.2.0) and `client/src/schema.d.ts` are regenerated; `OpenApiTest` passes.

### Docs

20. CHANGELOG `## v3.2.0`, README (config banner: auth middleware required, model cost of exposed agents, ULID URL), UPGRADE, `docs/policies.md` (server abilities and hybrid rule), Boost skill and `docs/agent/standards/cortex/domains.md` (new `VirtualServer` domain); `standards-feedback.md` logs the D-101 departure from `models/stored-identifiers`. `composer test` passes.

## Design

- Domain `src/Domains/VirtualServer` with `VirtualServerServiceProvider` registered by `DomainServiceProvider`: Models, Policies, Data, Actions, Events, Exceptions, Http (controllers, requests, resources), Mcp (requests, tools), Services (`VirtualServerFactory`), Support (`VirtualMcpServer`). `Support\AgentAsMcpTool` is package-wide beside `AiToolAsMcpTool`.
- Requests reuse `ResolvesOwner` and the NEX-11 slug-within-owner resolution; the serve route binds `{server}` by ULID in `VirtualMcpServer`, never by slug.
- Config: `cortex.mcp.virtual = ['enabled' => false, 'route' => 'mcp/virtual', 'middleware' => []]` with a banner; `tables` and `policies` gain the new keys.
- Migration `2026_12_11_000002_create_cortex_virtual_server_tables.php`.
- Departure: D-101 puts the ULID in the serve URL, against `models/stored-identifiers` (slug, never id), for that one route; the management API stays slug-plus-owner.

## Out of scope

Remote MCP proxying, MCP resources and prompts, stdio transport, versioned tool and agent lists (D-008), rate or cost limits, import/export, moving a server between owners, per-tool access control beyond D-103.

## Risks and open questions

- Exposed agents spend model tokens for any caller with `connect` and `run`; the README must say so.
- ULID URLs leak nothing about owners but are stable secrets-by-obscurity only if middleware is weak; D-015 forbids empty middleware.
- Per-request tool building cost grows with list size; no cache of built tools in this spec.
