# Cortex: virtual MCP servers — Shaping Notes

Ticket: NEX-12 (https://seclock.atlassian.net/browse/NEX-12). Follow-up of `2026-10-23-1917-virtual-and-concrete-mcp-servers` (split by its D-013). Builds on NEX-11 (`2026-12-11-0457-cortex-owned-virtual-agents`).

## Scope

Database-defined MCP servers, optionally owned, with versioned published instructions. A server exposes a chosen set of registered tools (package tools as `{key}__{tool}`), virtual agents and concrete agents, each agent as one tool taking a `prompt`. Served over one config-gated MCP route. JSON API, MCP management tools, Keen auditing and Atrium screens. Released as Cortex v3.2.0 (or folded into v3.1.0 if NEX-11 is not yet released when this merges).

Out of scope: remote MCP proxying, MCP resources and prompts, stdio transport, versioned tool and agent lists, rate or cost limits, import/export, moving a server between owners.

## Decisions

Carried from the Oct 23 spec (its numbers):

- **D-002 (carried)** A server exposes registered tools plus virtual and concrete agents as tools.
- **D-007 (carried, amended by D-101)** One route behind `cortex.mcp.virtual.enabled` (off by default), the server resolved per request.
- **D-008 (carried)** Tool and agent lists live on the server row (`tools` json, `concrete_agents` json, pivot to virtual agents); only instructions are versioned.
- **D-010 (carried)** An unpublished server fails with `VirtualServerNotPublishedException` and a distinct MCP message.
- **D-014 (carried)** Serve-time name collision between a tool and an agent: tool wins, warning logged.
- **D-015 (carried)** Route not registered while `cortex.mcp.virtual.middleware` is empty; a warning says why.
- **D-016 (carried)** Stale references are skipped with a warning; the rest is served; the resource reports missing entries per list.

New (2026-12-11, user):

- **D-101 MCP URL by server ULID.** `mcp/virtual/{server}` where `{server}` is the server's ULID, for owned and unowned servers alike. Departs from `models/stored-identifiers` (slug, never id) for the MCP endpoint only; the JSON API and MCP management tools still address servers by slug plus owner (NEX-11 pattern). Logged in `standards-feedback.md` during the build.
- **D-102 Connect ability.** Connecting and listing a server's tools needs a new `cortex.virtual-servers.connect` ability; owned servers use the NEX-11 hybrid rule (ability in the owner's scope, or `view` on the owner) through an owner-aware `connectOwned`, failing closed for owner-unaware host policies (NEX-11 D-020 pattern). Managing servers uses `cortex.virtual-servers.{view,create,update,delete}` with `*Owned` counterparts.
- **D-103 Agent calls re-checked.** Every call to an agent exposed on a server also checks `run` (`runOwned` for owned agents) for the caller; a refusal is an MCP tool error, and the server is still served. A server never widens access to an agent.
- **D-104 Owners (from NEX-12 ticket).** Owner columns, `owner_key`, limits, `owner_type` rule, 403/404 split and the shared owner layer exactly as NEX-11 (D-001, D-021, D-022, D-023). An owned server may expose its owner's agents, unowned agents, concrete agents and tools; an unowned server exposes no owned agents (NEX-11 D-017). Listing across owners, global-ability superset, orphans handling and the Atrium owner column and filter follow NEX-11 (D-011, D-015, D-016, D-004).
- **D-105 Sequencing.** Built after NEX-11 merges; this branch is rebased onto `main` before the factory runs (NEX-11 D-010). The spec may be written and reviewed before then.

## Context

- Carried criteria and design: `../2026-10-23-1917-virtual-and-concrete-mcp-servers/spec-review.md`, "Carried to the follow-up spec" (domain, tables, actions, HTTP/MCP surfaces, `VirtualMcpServer`, `VirtualServerFactory`, `Support\AgentAsMcpTool`, serving rules, config, screens, migration).
- Owner layer, policies and Atrium owner UI: NEX-11 spec (`2026-12-11-0457-cortex-owned-virtual-agents`), D-001 to D-024.
- Concrete servers today: `src/Domains/ConcreteServer` (tool overrides, instruction overrides, publication cache).
- v3 since the Oct spec: Passport auth (`auth:api`), `cortex.*` abilities in `CortexAbilities`, Keen auditing, package tools named `{key}__{tool}`, `ToolRegistry` accepting instances.
- Atrium module on SDK v3.1.1 (bumped by NEX-11).
- No product docs in `docs/agent/product/`. No visuals; screens follow the existing virtual-agent and concrete-server screens.

## Standards

- Same set as NEX-11 (HTTP/MCP, data and models, actions, sub-agents, publication cache, arch and tests): servers mirror virtual agents.
- `cortex/immutable-versions`, `cortex/publish-pointer`, `cortex/instruction-resolution`, `cortex/runtime-exceptions`: versioned, published server instructions and the not-published error.
- `cortex/optional-surfaces`, `architecture/configuration`: the config-gated route and its banner (auth middleware, model cost).
- `cortex/mcp-responses`, `cortex/ulid-keys`: MCP answers and ULID keys (also the D-101 URL).
- `cortex/domains`, `architecture/domain-modules`, `models/lifecycle-events`: new `VirtualServer` domain with model events.
- `models/stored-identifiers`: applies to the JSON API and management tools; D-101 is the documented exception for the MCP URL.

- **Write-time name uniqueness (new, not carried).** Same-name entries across a server's three lists fail 422 at write time; D-014 remains the serve-time rule for drift.
