# Cortex: owned virtual agents

Ticket: [NEX-11](https://seclock.atlassian.net/browse/NEX-11). Decisions D-001 to D-009 are in `shape.md`.

## Goal

Cortex v3.1.0 lets a virtual agent belong to an owner (any model). An owner's agents are separate from every other owner's and from unowned agents in listing, lookup, slug uniqueness and authorization, so Troupe can keep each workspace's agents private. Calls that name no owner behave as in v3.0.2. The change also carries the owner through auditing (Keen entries) and the `Cortex` facade, and builds the shared owner layer (`Support\Owners`, `ResolvesOwner`, the policy helper) that the owned-servers work (NEX-12) will reuse unchanged. The Atrium module moves to the latest Atrium SDK (a prerequisite, delivered in the same release) and shows owners. Redirect domains move onto the shared owner layer too, so a half-named owner there now answers 422 instead of 404 (D-012).

## Acceptance criteria

Schema and model

1. A new migration adds to the virtual agents table nullable `owner_type` and `owner_id` (strings, indexed together) and a non-null `owner_key` (string, default `''`, within index length limits): `''` unowned, `{owner_type}:{owner_id}` owned. `owner_type` may not contain `:`, so the key is unambiguous. The migration replaces the unique index on `slug` with a unique index on (`owner_key`, `slug`); existing rows get `''`. The old index is dropped by its column array (not by name) and only when it exists, so `up()` is safe to re-run and works under `RenamedTables` and custom `cortex.tables`. `down()` restores the old index, loses all ownership data (documented), and throws a `CortexException` subclass whose message contains "duplicate slug" when two rows share a slug. Table names go through `Support\Tables`. Tests: `up()` on pre-seeded rows (they get `''`), the same slug under two owners, the `down()` failure, and `down()` on clean data, each also run in `tests/Modes/RenamedTables`.
2. `VirtualAgentModel` has an `owner()` morph relation and a `scopeOwnedBy(?Model $owner)` filtering on `owner_key`; the model recomputes `owner_key` in a `saving` hook whenever `owner_type` or `owner_id` is set. Tests: `owner_key` is absent from `$fillable` and mass-assigning it is ignored; changing `owner_type` or `owner_id` and saving recomputes it. Writes that bypass the model (query-builder updates, upserts, `insert()`) do not recompute it; this is documented in `docs/policies.md` and covered by a test that shows the limit. A morph-map change after rows exist leaves stale keys; documented.

Shared owner layer

3. Owner input and resolution live in one place reused by virtual agents and, for valid input, redirect domains, over HTTP and MCP: `ownerRules()` and `owner(): ?Model`. Checks run in this order: (a) syntax of the pair, (b) authorization, (c) existence. Status per case, identical over HTTP and MCP (MCP: the matching error): half-named pair gives 422; an `owner_type` that is not in the morph map gives 422; a well-formed pair whose `owner_id` does not exist gives the same response as an unauthorized caller (403, MCP `Unauthorized.`), so ids cannot be probed; a valid owner with an unknown agent slug gives 404. For redirect domains, behavior and tests with valid input are unchanged; a half-named owner now answers 422 instead of 404, which the CHANGELOG lists under Changed, with a test (D-012).
4. An owner-policy helper answers "ability in the owner's scope, or the given Gate ability on the owner" and is used by both `RedirectDomainPolicy` and `VirtualAgentPolicy`. It lives outside the domain folders (asserted by an arch rule), and a test uses it from a throwaway policy that is neither of those two and gets the same hybrid results.

JSON API and MCP

5. `POST {prefix}/virtual-agents` and `create-virtual-agent-tool` accept optional `owner_type` and `owner_id` (in the body). The slug uniqueness rule is scoped to the owner, so two owners may each have `reviewer`.
6. `GET {prefix}/virtual-agents`, `search` and `runnable-agents` and their MCP tools accept the owner pair. With it they return only that owner's virtual agents; without it, only unowned ones. `search` and `runnable-agents` still include registered concrete agents either way.
7. `GET {prefix}/virtual-agents` and `list-virtual-agents-tool` also accept a boolean `all_owners` (default false) that lists across owners (D-011). It is allowed only to a caller with the global `cortex.virtual-agents.view` ability (D-015); anyone else gets 403 (MCP: `Unauthorized.`). The rule table (cases to be tested once the shape is decided): guest refused; caller without the ability refused; caller with it gets every owner's and unowned agents; a non-boolean value refused with 422; `all_owners=true` together with `owner_id` refused with 422; `all_owners=true` with `owner_type` alone filters to that owner type. The result uses the same pagination and ordering as the plain list.
8. Every route and MCP tool that takes a virtual agent slug (show, update, delete, run, versions index/store/show/publish, and their tools) accepts the owner pair as a lookup key only: in the query for GET and DELETE, in the body or the query for POST, PUT and PATCH. Without it the slug resolves among unowned agents. A slug that exists only under another owner, or a pair that does not match the agent's owner, answers 404 (MCP: not found), never a silent update. An enumeration test derives the set from the router (routes named `cortex.virtual-agents.*` with an `{agent}` parameter) and from `CortexServer::TOOLS` (tools whose schema has a slug field). For each it creates the same slug under owner A and under no owner and asserts: owner A's request gets A's agent, an unowned request gets the unowned one, a foreign owner gets 404. The test fails when a slug-taking operation is missing from its harness.
9. `VirtualAgentResource` includes `owner_type` and `owner_id` (nullable, required in `schema()`).
10. An agent's owner cannot change: `owner_type` and `owner_id` on update are lookup-only (AC 8). A mismatching pair returns 404.
11. An owned agent's sub-agents may be virtual agents of the same owner, unowned virtual agents, and concrete agents. Referencing another owner's agent fails with 422 on create and update, over HTTP and MCP. Sub-agent slugs resolve within the agent's owner first, then among unowned agents. To stop shadowing, creating an owner's agent whose slug is already referenced as an unowned sub-agent by one of that owner's agents fails with 422. Sub-agent references are resolved by the same owner rule at run time. An unowned agent may reference only unowned virtual agents and concrete agents; naming an owned agent fails with 422 (D-017).

Authorization (hybrid, D-003)

12. Unowned agents: `VirtualAgentPolicy` is unchanged.
13. Owned agents: `view` and `run` pass when the user holds `cortex.virtual-agents.view` / `.run` in the owner's scope or may `view` the owner; `update`, `delete` and publishing pass when the user holds `.update` / `.delete` in the owner's scope or may `update` the owner. Guests are refused. An agent whose owner row is gone is refused for everyone. A user holding the global (unscoped) ability passes for every owned agent too (D-015).
14. Listing within an owner and creating within an owner each use the hybrid rule (`view` / `update` on the owner). They are new policy abilities `viewAnyOwned($user, Model $owner)` and `createOwned($user, Model $owner)`; `viewAny` and `create` keep their signatures (D-014). A host policy without them is denied by the Gate for owned listing and creating, and a host policy subclass that overrides the existing `viewAny($user)` and `create($user)` signatures must still load (fixture subclass in the tests). Version policies keep deferring to their agent.
15. `runnable-agents` and `search` make a fixed number of authorization calls for the owner: with N owned agents, exactly one Gate check of `view` on the owner and one owner-scope ability lookup, identical for N=1 and N=25 (asserted by counting Gate calls). Per-agent `view` and `run` checks do not run for the list.
16. Hosts that point `VirtualAgentModel` at their own policy in `cortex.policies` are asked through theirs, not the bundled one. Owned checks go only through the owner-aware abilities; when the host policy lacks them, the Gate denies (fails closed), so an owner-unaware policy never grants owned agents globally. The contract is documented in `docs/policies.md` and the changelog, with a test using a host policy that lacks the owner abilities.

Runtime

17. `Cortex::virtualAgent($slug, owner: $model)` and `Cortex::runVirtualAgent($slug, $input, owner: $model)` resolve within the owner; without `owner`, among unowned agents, as today. The facade docblock is updated.
18. The publication cache key includes `owner_key`: two owners' agents with one slug never share a cached prompt, proven by a test that publishes both and runs each. All key construction and invalidation go through one key builder; tests cover invalidation on publish and delete for an owned and an unowned agent.
19. Keen's `virtual_agent.ran` entries and the virtual agent's audited model changes carry `owner_type` and `owner_id` as top-level keys of the audit context. Keen's label for an owned agent is `{slug} ({owner_type}:{owner_id})`, for example `reviewer (workspace:12)`; unowned agents keep their v3.0.2 label. Tests assert both on a `virtual_agent.ran` entry and on a model-saved entry. Keen history for one owned agent (`GET /cortex/history` filtered to it, and the history tool) needs `view` on that agent; the whole Cortex history keeps `cortex.audit.view` (D-018). Tested for an owner member, a stranger and an admin.

Atrium (D-004, D-008)

20. `atrium/package.json` pins `@refactor-circus/atrium` to the full commit hash of Atrium tag v3.1.1 (`path:ui/sdk`); `pnpm-lock.yaml` and `dist/atrium` are rebuilt and committed, and `dist/atrium/build.json` says `shared_api` `2.0`. `AtriumModuleTest` and the Atrium module tests pass. The Composer floors for Keystone and Keen (`^3.0`) stay unchanged unless the build fails without a newer API. Module loading is verified against the minimum supported Atrium host; if the SDK needs a newer host, the Atrium constraint in `composer.json` is raised and the changelog says so.
21. The virtual-agent index shows an owner column (type and id, blank when unowned, rendered like the redirect-domains owner cell) and a filter: "Unowned" (default), "Any owner" (shown only when the settings summary's `can_list_all_owners` is true, D-019), and a specific owner (two text inputs, type and id, both required). The detail page shows the owner, and every Atrium call that names a virtual agent (show, update, versions, run) sends its owner pair, so editing or running an owned agent works. A half-named or unknown owner pair in the route query shows an error state and sends no request. Creating from Atrium stays unowned. Tested as vitest cases in `atrium/test` against a mocked client: the default request has no owner params; "Any owner" sends `all_owners=true`; a specific owner sends the pair; the detail page's show, update, versions and run calls all carry the pair; an invalid pair shows the error state.

Docs and release

22. `openapi.json` and `client/src/schema.d.ts` are regenerated and committed, `info.version` in `openapi.json` is `3.1.0` and the `WorkbenchServiceProvider` pin matches; `OpenApiTest` passes.
23. `CHANGELOG.md` has a `## v3.1.0` heading (Added: owned virtual agents, owner-aware auditing, facade `owner:`; Changed: Atrium SDK 3.1.1; redirect domains' half-named owner 404 becomes 422; new `cortex:virtual-agents:orphans` command). `docs/policies.md`, the README and the Boost skill mention `owner_type` and the hybrid rule.
24. Each changed operation is one action reached by both the HTTP and the MCP request. Parity tests run the same assertions against both for the matrix: list, search, runnable-agents, create and every slug-taking operation, each with owner, no owner and a foreign owner. `tests/ArchTest.php` passes.

## Design

- **Owner layer.** `Support\Owners` (resolve `owner_type` + `owner_id` through the morph map, build `owner_key`) and a `ResolvesOwner` concern on the two request bases (`Http\Request`, `Mcp\Request`) exposing `ownerRules()` and memoized `owner()`. The redirect-domain requests and `RedirectDomains::owner()` switch to it. Order: syntax validation of the pair, then authorization, then existence (AC 3), so a missing owner cannot be told apart from an unauthorized caller.
- **Owner policy helper.** A trait on Cortex's policy base, `allowsForOwner($user, string $ability, ?Model $owner, string $ownerAbility)`: no owner → global ability; owner → `Gate::forUser($user)->allows($ownerAbility, $owner)` or the ability in the owner's scope. Redirect domains call it with `update` (unchanged behavior); virtual agents with `view` or `update` per AC 13.
- **Model.** `owner_key` set in a `saving` hook from `owner_type`/`owner_id`; `scopeOwnedBy()` filters on it so every lookup uses the unique index.
- **Routes.** The `{agent:slug}` binding becomes a plain `{agent}` parameter resolved by the request within `owner()`, so lookups are always scoped. `getRouteKeyName()` stays `slug`, so `route(...)` with a model still produces the slug; URL tests cover an owned and an unowned agent, and `registerNotFoundResponses` is checked to still cover the unbound parameter. Route names unchanged.
- **Data and actions.** Create Data gains `?string $ownerType`, `?string $ownerId`; list, search and runnable actions take `?Model $owner` (or the all-owners flag) as a second `handle()` argument, as the caller is today. `ResolvesVirtualAgentReferences` and `SubAgentSlugsExist` take the owner.
- **Facade.** Named `owner:` argument appended, so positional calls are unchanged.
- **Atrium.** Owner pair carried in the agent route's query (`?owner_type=&owner_id=`), so links to owned agents are stable; the generated client in `client/src` gains the params. The screen is checked against the existing redirect-domains screen pattern and the nuxt-ui-guard test, since the `cortex/atrium-screens` standard is missing.

## Out of scope

- Owners for concrete agent overrides, tool description overrides and server instruction overrides.
- Moving or copying an agent between owners; creating owned agents from Atrium.
- Virtual servers and owned servers (NEX-12, built after this merges on the same owner layer).
- Owner-aware settings-summary counts.
- Any Troupe code.
- Cascading deletes of agents when their owner is deleted (D-016: cleanup is an explicit command).

## Risks and open questions

- **Unscoped slug lookups.** Any code path resolving a slug without the owner would leak or mis-resolve agents; AC 8's router-derived enumeration test guards it.
- **Morph map.** Owners must be addressable by a stable `owner_type`; hosts without a morph map store class names, which leak into the API (as for redirect domains today).
- **Atrium SDK changes.** The two SDK commits since the pin (widget settings editor, permission set) may need module changes beyond the rebuild.
- **`cortex/atrium-screens` standard missing** on main though listed in the index; recorded in `standards-feedback.md`, and AC 21 is checked against the redirect-domains screen and the nuxt-ui-guard test.
- **Decisions** D-010 to D-019 (spec review) are in `decisions.md`; the addendum below holds the criteria they added.

## Addendum (2026-12-11, spec review decisions)

25. **Owned agents in search and the picker (D-013).** Atrium's global search source and the runnable-agents picker send the owner pair when the page has one, and `all_owners=true` when the settings summary's `can_list_all_owners` is true, so owned agents appear for callers allowed to see them. Results show the owner beside the agent. Vitest cases cover both requests and the owner label.
26. **Settings summary flag (D-019).** `GET {prefix}/settings-summary` and `show-settings-summary-tool` return a required boolean `can_list_all_owners`, true exactly when the caller may use `all_owners` (AC 7). `openapi.json`, the client types and the resource `schema()` include it.
27. **Orphan cleanup (D-016).** `php artisan cortex:virtual-agents:orphans` lists owned agents whose owner row is gone (slug, owner type and id). `--delete` deletes them through the delete action (events and audit entries as usual, versions removed as today); `--reassign-type=` with `--reassign-id=` moves them to an existing owner through an action that rejects a slug clash with 422-equivalent output and changes nothing. Without `--force` both ask for confirmation. No cascade on owner deletion. Tested for list, delete, reassign and clash.
28. **NEX-12 sequencing (D-010).** Nothing in this spec reaches into virtual servers; NEX-12 branches from `main` after this merges and rebases before its build.
