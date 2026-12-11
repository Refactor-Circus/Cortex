# Cortex: owned virtual agents — Shaping Notes

Ticket: NEX-11 (https://seclock.atlassian.net/browse/NEX-11).

## Scope

A virtual agent may belong to an owner (any Eloquent model: a workspace, an organization, a user). Owned agents are listed, resolved, authorized and slug-unique within their owner. Unowned agents behave exactly as in v3.0.2. Additive change, released as Cortex v3.1.0.

In scope:

- Owner columns on virtual agents, slugs unique per owner, every slug lookup (JSON API, MCP tools, `Cortex` facade, sub-agent references, publication cache) scoped to the owner.
- Owner-aware authorization (hybrid, below) and new owner-scoped list/create abilities.
- Keen audit entries (`virtual_agent.ran` and model saves) carry the owner.
- Atrium: owner column and an owner filter on the virtual-agent screens (below).
- Bring the Atrium module to the latest Atrium: bump `atrium/package.json`'s `@refactor-circus/atrium` SDK pin from `71c347d` to Atrium v3.1.1 (`db2d983`), rebuild and commit `dist/atrium`. Keystone/Keen `^3.0` already allow their latest (3.0.3); raise floors only if the build needs a newer API.
- A reusable owner layer (owner resolution, rules, `owner_key` scoping, owner policy helper) that NEX-12 (owned virtual servers, built after this merges) reuses without copying.

Out of scope: owners for concrete agent overrides, tool description overrides and server instruction overrides; moving or copying an agent between owners; any Troupe code; virtual servers (NEX-12).

## Decisions

- **D-001 Owner storage.** Nullable `owner_type` / `owner_id` strings (indexed together) plus non-null `owner_key` (`''` unowned, `{owner_type}:{owner_id}` owned), set only by the model. Unique index (`owner_key`, `slug`) replaces the unique `slug` index; `owner_key` exists because a unique index over nullable columns does not stop duplicate unowned slugs on MySQL/PostgreSQL. (Carried from the Nov 23 spec.)
- **D-002 Default scope.** Calls that name no owner see and resolve only unowned agents, as today. Another owner's slug answers 404.
- **D-003 Authorization: hybrid** (user, 2026-12-11). Unowned agents: unchanged (global `cortex.virtual-agents.*` abilities). Owned agents: allowed when the user holds the matching `cortex.virtual-agents.*` ability in the owner's scope (Keystone `Permissions`), OR the owner's own policy allows it: `view`/`run` need `view` on the owner, `update`/`delete`/`publish` need `update` on the owner. Guests refused; an agent whose owner row is gone is refused for everyone. Listing and creating within an owner use owner-taking `viewAny`/`create` (or new `viewAnyOwned`/`createOwned` if signatures must stay; write-spec decides). Version policies keep deferring to their agent.
- **D-004 Atrium shows owned agents** (user, 2026-12-11). The virtual-agent index and detail pages show the owner (type and id) and the index offers an owner filter (unowned / a given owner). Needs a list call that can cross owners for callers allowed to: write-spec defines it (e.g. an explicit `owner=any` filter gated by the global `cortex.virtual-agents.view` ability), keeping the no-owner default of D-002 for every other caller.
- **D-005 Sub-agents.** An owned agent's sub-agents may be same-owner virtual agents, unowned virtual agents or concrete agents; another owner's agent is refused with 422 on create, update and through MCP.
- **D-006 Owner is fixed.** `owner_type` / `owner_id` are set on create only and ignored on update.
- **D-007 Reusable owner layer.** Owner resolution and rules move out of the redirect-domain requests into one shared place (a concern or `Support\Owners`) used by redirect domains and virtual agents, HTTP and MCP; NEX-12 reuses it.
- **D-008 Latest suite packages.** Branch is on `main` at v3.0.2 (verified 2026-12-11). The Atrium SDK pin moves to v3.1.1; `dist/atrium/build.json` must still say `shared_api` `2.0`.
- **D-009 Release.** v3.1.0, additive: no existing route, tool or facade call changes meaning without an owner.

## Context

- Prior work (reference only, against v2.0.0): Nov 23 shape/spec in `../Cortex--2026-11-23-2050-owned-virtual-agents/docs/agent/specs/2026-11-23-2050-owned-virtual-agents/`, and its uncommitted implementation saved as a patch (`/private/tmp/claude-501/s/948460074844/scratchpad/owned-virtual-agents.patch`, copied into `references.md`'s notes). v2.1 (Passport, `cortex.*` abilities) and v3 (Keen auditing, package tools) landed since, so it is not applied as is.
- Its build notes flagged: a half-named owner answered 404 because authorization resolved the owner before validation; `openapi.json` drift; per-agent owner policy cost in `runnable-agents`.
- Consumer: Troupe phase 1 (`Troupe/2026-11-23-2050-troupe-phase-1-projects-and-runs`) needs workspace agents invisible to other workspaces. Cortex names no suite package.
- No product docs in `docs/agent/product/`.
- Visuals: none provided; the redirect-domains page already renders an owner cell (`atrium/src/pages/redirect-domains.vue`), the pattern for the owner column.
- `docs/agent/standards.index.yml` lists `cortex/atrium-screens`, but `docs/agent/standards/cortex/atrium-screens.md` is missing on main; write-spec should note it in `standards-feedback.md`.

## Standards

- `http/authorization`: owner-aware policies, requests authorize via the policy.
- `http/routes`: virtual-agent routes keep their group; owner passed as input, not a route segment.
- `http/resources`: `VirtualAgentResource` gains `owner_type` / `owner_id` in `schema()`.
- `cortex/http-requests`: each changed operation stays one request on the package `Request`.
- `cortex/mcp-tools`, `cortex/mcp-schemas`, `cortex/mcp-http-parity`, `cortex/mcp-model-binding`: every slug-taking tool gains the owner pair, described, with parity tests and owner-scoped binding.
- `models/migrations`, `models/stored-identifiers`, `models/models`, `cortex/models`: new migration, slug-plus-owner identifiers, final model with explicit fillable.
- `data/data-objects`, `actions/actions-events`, `cortex/actions`: Data objects gain the owner; actions receive the resolved owner.
- `cortex/sub-agents`: owner rules for sub-agent references.
- `cortex/publication-cache`, `cortex/instruction-resolution`: cache key includes `owner_key`.
- `cortex/atrium-screens`: owner column and filter (file missing; see Context).
- `architecture/public-api`, `architecture/dependencies`: new facade arguments, no suite package named.
- `testing/test-layers`, `testing/arch-tests`, `cortex/testbench-environment`: action-level behavior tests, surface wiring tests, arch rules still pass.
