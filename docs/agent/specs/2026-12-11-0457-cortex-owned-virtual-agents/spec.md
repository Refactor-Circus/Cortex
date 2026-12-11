# Cortex: owned virtual agents

Ticket: [NEX-11](https://seclock.atlassian.net/browse/NEX-11). Decisions D-001 to D-009 are in `shape.md`.

## Goal

Cortex v3.1.0 lets a virtual agent belong to an owner (any model). An owner's agents are separate from every other owner's and from unowned agents in listing, lookup, slug uniqueness and authorization, so Troupe can keep each workspace's agents private. Calls that name no owner behave as in v3.0.2. The Atrium module moves to the latest Atrium SDK and shows owners.

## Acceptance criteria

Schema and model

1. A new migration adds to the virtual agents table nullable `owner_type` and `owner_id` (strings, indexed together) and a non-null `owner_key` (default `''`): `''` unowned, `{owner_type}:{owner_id}` owned. It replaces the unique index on `slug` with a unique index on (`owner_key`, `slug`); existing rows get `''`. `down()` restores the old index and fails with a clear message when two rows share a slug. Table names go through `Support\Tables`; `tests/Modes/RenamedTables` passes.
2. `VirtualAgentModel` has an `owner()` morph relation and a `scopeOwnedBy(?Model $owner)` filtering on `owner_key`; the model sets `owner_key` whenever the owner is set, and nothing else writes it.

Shared owner layer

3. Owner input and resolution live in one place reused by redirect domains and virtual agents, over HTTP and MCP: `ownerRules()` (both `owner_type` and `owner_id` or neither; the owner must exist, through the morph map) and `owner(): ?Model`. A half-named owner fails validation with 422, never 404. Redirect-domain behavior and tests are unchanged.
4. An owner-policy helper answers "ability in the owner's scope, or the given Gate ability on the owner" and is used by both `RedirectDomainPolicy` and `VirtualAgentPolicy`. It is public within Cortex so a later domain (NEX-12) can use it unchanged.

JSON API and MCP

5. `POST {prefix}/virtual-agents` and `create-virtual-agent-tool` accept optional `owner_type` and `owner_id`. The slug uniqueness rule is scoped to the owner, so two owners may each have `reviewer`.
6. `GET {prefix}/virtual-agents`, `search` and `runnable-agents` and their MCP tools accept the owner pair. With it they return only that owner's virtual agents; without it, only unowned ones. `search` and `runnable-agents` still include registered concrete agents either way.
7. `GET {prefix}/virtual-agents` and `list-virtual-agents-tool` also accept `owner=any`, which returns agents of every owner and unowned agents. It is allowed only to a caller with the global `cortex.virtual-agents.view` ability; anyone else gets 403 (MCP: `Unauthorized.`). Results can be filtered by `owner_type` alone with `owner=any`.
8. Every route and MCP tool that takes a virtual agent slug (show, update, delete, run, versions index/store/show/publish, and their tools) accepts the owner pair and resolves the slug within that owner; without it, among unowned agents. A slug that exists only under another owner answers 404 (MCP: not found). A test enumerates the slug-taking routes and tools and asserts each honors the owner.
9. `VirtualAgentResource` includes `owner_type` and `owner_id` (nullable, required in `schema()`).
10. `owner_type` and `owner_id` are ignored on update; an agent's owner cannot change.
11. An owned agent's sub-agents may be virtual agents of the same owner, unowned virtual agents, and concrete agents. Referencing another owner's agent fails with 422 on create and update, over HTTP and MCP. Sub-agent slugs resolve within the agent's owner first, then among unowned agents.

Authorization (hybrid, D-003)

12. Unowned agents: `VirtualAgentPolicy` is unchanged.
13. Owned agents: `view` and `run` pass when the user holds `cortex.virtual-agents.view` / `.run` in the owner's scope or may `view` the owner; `update`, `delete` and publishing pass when the user holds `.update` / `.delete` in the owner's scope or may `update` the owner. Guests are refused. An agent whose owner row is gone is refused for everyone.
14. Listing within an owner asks `viewAny` with the owner, creating within an owner asks `create` with the owner, each with the same hybrid rule (`view` / `update` on the owner). `viewAny` and `create` take an optional `?Model $owner = null`, so host policies extending the bundled one without it still load. Version policies keep deferring to their agent.
15. `runnable-agents` and `search` resolve the owner and its policy answer once per request, not per agent (asserted by counting Gate calls).
16. Hosts that point `VirtualAgentModel` at their own policy in `cortex.policies` are asked through theirs, not the bundled one.

Runtime

17. `Cortex::virtualAgent($slug, owner: $model)` and `Cortex::runVirtualAgent($slug, $input, owner: $model)` resolve within the owner; without `owner`, among unowned agents, as today. The facade docblock is updated.
18. The publication cache key includes `owner_key`: two owners' agents with one slug never share a cached prompt, proven by a test that publishes both and runs each.
19. Keen's `virtual_agent.ran` entries and the virtual agent's audited model changes carry `owner_type` and `owner_id`; Keen's label for an owned agent includes its owner.

Atrium (D-004, D-008)

20. `atrium/package.json` pins `@refactor-circus/atrium` to Atrium v3.1.1 (`db2d983…`, `path:ui/sdk`); `pnpm-lock.yaml` and `dist/atrium` are rebuilt and committed, and `dist/atrium/build.json` says `shared_api` `2.0`. The Atrium module tests pass.
21. The virtual-agent index shows an owner column (type and id, blank when unowned, rendered like the redirect-domains owner cell) and a filter: "Unowned" (default), "Any owner" (sends `owner=any`; shown only when the user may list across owners), and a specific owner (type and id). The detail page shows the owner and passes it on every call it makes for that agent (show, update, versions, run). Creating from Atrium stays unowned.
22. Every Atrium call that names a virtual agent by slug sends its owner pair, so editing or running an owned agent from Atrium works; tested in `atrium/test`.

Docs and release

23. `openapi.json` and `client/src/schema.d.ts` are regenerated and committed; `OpenApiTest` passes.
24. `CHANGELOG.md` has a `v3.1.0` section (Added: owned virtual agents, `owner=any`, facade `owner:`; Changed: Atrium SDK 3.1.1). `README.md`, `docs/policies.md` and the Boost skill describe owned agents and the hybrid rule.
25. Each changed operation is one action reached by both the HTTP and the MCP request, with parity tests for the owner filter. `tests/ArchTest.php` passes.
26. `composer test` passes.

## Design

- **Owner layer.** `Support\Owners` (resolve `owner_type` + `owner_id` through the morph map, build `owner_key`) and a `ResolvesOwner` concern on the two request bases (`Http\Request`, `Mcp\Request`) exposing `ownerRules()` and memoized `owner()`. The redirect-domain requests and `RedirectDomains::owner()` switch to it. Validation runs before the owner is resolved for authorization (fixes the Nov 23 404-on-half-owner issue): `authorize()` validates the owner pair itself when present.
- **Owner policy helper.** A trait on Cortex's policy base, `allowsForOwner($user, string $ability, ?Model $owner, string $ownerAbility)`: no owner → global ability; owner → `Gate::forUser($user)->allows($ownerAbility, $owner)` or the ability in the owner's scope. Redirect domains call it with `update` (unchanged behavior); virtual agents with `view` or `update` per AC 13.
- **Model.** `owner_key` set in a `saving` hook from `owner_type`/`owner_id`; `scopeOwnedBy()` filters on it so every lookup uses the unique index.
- **Routes.** `{agent:slug}` binding becomes a plain `{agent}` parameter resolved by the request within `owner()`, so lookups are always scoped. Route names unchanged.
- **Data and actions.** Create Data gains `?string $ownerType`, `?string $ownerId`; list, search and runnable actions take `?Model $owner` (or the `any` marker) as a second `handle()` argument, as the caller is today. `ResolvesVirtualAgentReferences` and `SubAgentSlugsExist` take the owner.
- **Facade.** Named `owner:` argument appended, so positional calls are unchanged.
- **Atrium.** Owner pair carried in the agent route's query (`?owner_type=&owner_id=`), so links to owned agents are stable; the generated client in `client/src` gains the params.

## Out of scope

- Owners for concrete agent overrides, tool description overrides and server instruction overrides.
- Moving or copying an agent between owners; creating owned agents from Atrium.
- Virtual servers and owned servers (NEX-12, built after this merges on the same owner layer).
- Any Troupe code.

## Risks and open questions

- **Unscoped slug lookups.** Any code path resolving a slug without the owner would leak or mis-resolve agents; AC 8's enumeration test guards it.
- **`owner=any` shape.** A sentinel value on `owner` beside `owner_type`/`owner_id` is new API; spec review may prefer a separate boolean.
- **Morph map.** Owners must be addressable by a stable `owner_type`; hosts without a morph map store class names, which leak into the API (as for redirect domains today).
- **Atrium SDK changes.** The two SDK commits since the pin (widget settings editor, permission set) may need module changes beyond the rebuild.
- **`cortex/atrium-screens` standard missing** on main though listed in the index; recorded in `standards-feedback.md` during the build.
