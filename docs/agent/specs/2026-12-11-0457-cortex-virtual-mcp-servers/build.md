# Build: Cortex: virtual MCP servers

## Group 1

Schema, models, policies and abilities (AC 1, 2, 9).

### Files

- `database/migrations/2026_12_11_000002_create_cortex_virtual_server_tables.php`: `virtual_servers` (owner columns, `owner_key` default `''`, json `tools` and `concrete_agents` with the expression default `('[]')`, unique (`owner_key`, `slug`), index on the owner pair), `virtual_server_versions` (FK cascade, unique (`virtual_server_id`, `version`)), `virtual_server_agents` (server FK cascade; `virtual_agent_id` indexed with no FK, unique pair named `{table}_unique`). Each `Schema::create` is guarded by `hasTable`; `down()` drops all three.
- `src/Domains/VirtualServer/Models/VirtualServerModel.php`, `VirtualServerVersionModel.php`: `owner()`, `scopeOwnedBy()`, the `saving` hook keeping `owner_key` in step, `versions()`, `publishedVersion()`, `virtualAgents()`. Versions throw `ImmutableVersionException` on `updating` and `deleting`.
- `src/Domains/VirtualServer/Events/*.php`: 20 `{Entity}{Hook}Event` classes (10 hooks per model, no soft deletes).
- `src/Domains/VirtualServer/Exceptions/InvalidVirtualServerOwnerException.php` (half pair, `:` in type).
- `src/Domains/VirtualServer/Policies/VirtualServerPolicy.php`, `VirtualServerVersionPolicy.php`.
- `src/Domains/VirtualServer/VirtualServerServiceProvider.php`, `routes.php` (empty), `src/Domains/DomainServiceProvider.php`.
- `src/Support/Tables.php`, `src/Support/Authorization/CortexAbilities.php`, `config/cortex.php` (tables, policies, `mcp.virtual` with banner; Tables and Policies banners updated).
- `src/CortexServiceProvider.php`: `registerPolicies()` now registers the bundled policy for every model the configured `cortex.policies` leaves out.
- `database/factories/VirtualServerFactory.php` (`ownedBy()`, `published()`), `VirtualServerVersionFactory.php`.
- Tests: `tests/Feature/VirtualServerMigrationTest.php`, `VirtualServerModelTest.php`, `VirtualServerPolicyTest.php`, `CortexAbilitiesTest.php`, `SuiteConfigTest.php`, `tests/Fixtures/Policies/OwnerUnawareVirtualServerPolicy.php`, `tests/Modes/RenamedTables/VirtualServersRenamedTablesTest.php`.

### Tests

- Migration: columns, the json and `owner_key` defaults (schema and a raw insert), the three unique indexes, foreign keys (only the server FKs cascade, no agent FK, no published-version FK), a deleted virtual agent staying in the pivot, same slug across two owners and none, one version number per server, `down()` dropping all three tables, `up()` run again on a migrated database, and migrate, rollback, migrate on a staged connection leaving an identical schema.
- Models: every lifecycle hook fires for both models (a version's `updated` and `deleted` are fired by hand, since the model refuses them), the event carries the model, a `creating` listener can cancel, update and delete of a version throw, cascade on server delete, relations, casts, `cortex.tables`, and the owner key rules mirrored from `OwnedVirtualAgentModelTest`.
- Policies: unowned abilities, the per-server owner-aware abilities on an unowned server, the owner's view and update rules, scoped abilities one at a time, global superset, guests, orphaned owner and unmapped type, unowned abilities of an owned server by global grant alone, the owner-unaware host policy refused for each of the six `*Owned` abilities, version policy deferring through the Gate, creating a version refused without `update`, and a config that omits the new `policies` and `tables` keys.
- Abilities: the five `cortex.virtual-servers.*` abilities listed and granted to `admin` only; each server and version check asks its ability.
- RenamedTables: the three tables under `crm_` names, create, version, publish and re-publish, owners sharing a slug, a deleted agent staying in the renamed pivot.
- The suite was not run in this group, as instructed (the gate runs it). `php -l` and Pint pass on the changed files. PHPStan could not bootstrap in this shell (Testbench could not find `Laravel\Passport\HasApiTokens` under the Herd PHP wrapper), so the gate's `composer analyse` is the first static analysis run.

### Deviations

- Model events are in `src/Domains/VirtualServer/Events/`, not `Events/Model/` as the task's file list says. Keystone's `DispatchesModelEvents` and `Arch::modelEventGaps()` look up `Domains\{Domain}\Events\{Entity}{Hook}Event` only, so events under `Events\Model\` would never fire and the arch test would fail. Group 2's `Events/Action/*.php` hits the same problem: `Arch::actionEventGaps()` only matches imports of `...\Events\{Class}`, so action events also belong in `Events/`.
- Files outside the group's list: `src/Domains/VirtualServer/Exceptions/InvalidVirtualServerOwnerException.php` (the owner-key hook needs its own exception, as `VirtualAgentModel` has one), `src/CortexServiceProvider.php` (AC 9's per-key policy fallback; Keystone's `registerPolicies()` only reads the configured map, and policies are package-provider wiring per `architecture/domain-modules`), `tests/Feature/SuiteConfigTest.php` (it pins every config key and the policy count, 9 to 11).
- The pivot's `virtual_agent_id` has no foreign key. AC 1's "both FKs cascade" conflicts with its own later sentence, which says a deleted agent stays in the pivot. Only a missing FK lets the agent be deleted and its row stay.
- The new models do not override `getConnectionName()` and the migration has no `getConnection()` (`models/models`, `models/migrations`, `architecture/configuration`: package database connection). No Cortex model or migration does yet, and `cortex.database.connection` is not in the config. Moving only the new tables would split the package across two connections, so this group follows the existing code. The connection rollout should cover these tables too.
- AC 1's renamed-tables flow ends with "serve", and AC 9 asks for a 404 when publishing another server's version. Both need groups 2 and 3, and neither group lists `tests/Modes/RenamedTables/VirtualServersRenamedTablesTest.php`. This group covers create, version and publish at the model level, plus the policy side of AC 9. The serve step in the renamed-tables test is still unassigned.
- `cortex.mcp.virtual.enabled` reads `CORTEX_MCP_VIRTUAL_ENABLED` through `filter_var(..., FILTER_VALIDATE_BOOLEAN)` and defaults to `false`, as `architecture/configuration` asks of opt-in flags and as the other surfaces in this config do. It always holds a bool, so the strict `=== true` check in AC 10 still applies to a host's published value.

## Group 1 (retry)

### Files

- `src/Domains/DomainServiceProvider.php`: added the missing `use RefactorCircus\Cortex\Domains\VirtualServer\VirtualServerServiceProvider;`. Without it, `VirtualServerServiceProvider::class` resolved to `RefactorCircus\Cortex\Domains\VirtualServerServiceProvider`, which does not exist, so the package failed to register and every test failed at boot. Larastan's bootstrap reported it as `Class "RefactorCircus\Cortex\Domains\VirtualServerServiceProvider" not found`.

### Tests

- No test changes. I reviewed the group's tests and code against AC 1, 2 and 9: the migration (columns, defaults, unique indexes, the server-only FKs, re-run and migrate/rollback/migrate), the models (every hook, immutable versions, `owner_key` recompute, `owner()`, `ownedBy()`), the policy matrix (unowned abilities, owned hybrid rule, global superset, guests, orphaned and unmapped owners, the owner-unaware host policy for each `*Owned`, versions deferring, creating a version refused without `update`, the config fallback for `policies` and `tables`), the abilities, and RenamedTables. They all hold.
- Pint passes on the group's files. Running Pest was refused in this session, and the gate runs it. After the fix, Larastan gets past Cortex's registration. It then stops in the local workbench boot: the symlinked sibling Atrium registers `RefactorCircus\PennantPlus\Atrium\PennantPlugin`, which is not installed in this worktree. That comes from the local environment, not this group.

### Deviations

- None beyond those listed for group 1 above.

## Group 2

Actions, Data, entries and resources (AC 3, 5, 7, 8).

### Files

- `src/Domains/VirtualServer/Actions/*.php`: Create, Update (partial, `Missing`), Delete, List (paginated, `all_owners`), Show, and for versions Create (next number after `lockForUpdate()`, one retry on a unique violation), List, Show and Publish (any version of the server, `firstOrFail()` on the server's own versions). Each action dispatches its starting and finished events around one `DB::transaction()`. Update, Delete, version Create with publish, and Publish forget the server's `PublicationCache` entry after commit.
- `src/Domains/VirtualServer/Data/*.php`: `CreateVirtualServerData`, `UpdateVirtualServerData`, `CreateVirtualServerVersionData`, `ListVirtualServersData`, `ListVirtualServerVersionsData`, with `rules()` on each and `pagination()` on the lists.
- `src/Domains/VirtualServer/Events/*ActionEvent.php`: 18 starting/finished action events.
- `src/Domains/VirtualServer/Exceptions/DuplicateVirtualServerEntryException.php`.
- `src/Domains/VirtualServer/Concerns/ResolvesOwnedVirtualServer.php`: the owner concern for group 4's and group 5's requests.
- `src/Domains/VirtualServer/Resources/VirtualServerResource.php`, `VirtualServerVersionResource.php`, each with `schema()` and the `missing` markers.
- `src/Domains/VirtualServer/Support/VirtualServerEntries.php`: resolves a server's entries into MCP names.
- `src/Domains/VirtualServer/Support/VirtualServerEntryRule.php`: not in the group's file list (see Deviations).
- Tests: `tests/Feature/VirtualServerActionsTest.php`, `VirtualServerEntriesTest.php`, `VirtualServerResourcesTest.php`.

### Tests

- Actions: create, partial update, delete (versions and agent links go, the agents stay), list with `all_owners`, show, version numbering (two sequential creates give n and n+1; a simulated unique violation is retried once), publishing v2 then v1 (`published_version` is v1 and the cache entry is forgotten), and a version number only another server has (404). Data input rules: registered tools, owner-first then unowned slugs, concrete names, MCP name format, a cross-list collision refused on the later field. An unowned server refuses an owned agent, and an owned server refuses another owner's agent. Resources: `schema()` and `missing`.
- Retry fix: the re-publish test read `publishedVersion` from both `execute()` results after the second publish. The action returns the server instance it was given, so both results were the same object and showed v1. The test now reads each published version right after its own call.
- Run in this retry: the group's three test files plus `tests/ArchTest.php`, with group 3's `PublicationCache` (from `ring-master/...--g3`) temporarily checked out: 61 passed. That file was restored before the commit. On this branch alone, the 6 tests that touch the cache fail with `Call to undefined method PublicationCache::virtualServerKey()`. That method is group 3's: its branch adds `virtualServerKey(string $serverId)` with the same signature, so the tests pass once the wave is merged. Pint passes on the group's files. The full suite was not run, as instructed; the gate runs it.

### Deviations

- Action events are in `src/Domains/VirtualServer/Events/`, not `Events/Action/`. Keystone's `Arch::actionEventGaps()` only matches `...\Events\{Class}` (see group 1).
- `PublicationCache::virtualServerKey()` comes from group 3 (same wave, owner of `src/Support/PublicationCache.php`). This group depends only on group 1 in `tasks.md`, so on its own branch it needs group 3's merge to go green.
- `src/Domains/VirtualServer/Support/VirtualServerEntryRule.php` is outside the group's file list. It is the per-entry validation rule the Data's `rules()` use (owner-scoped slug lookup, view check on attached agents, MCP name format, cross-list collision on the later field).
- `src/Domains/VirtualServer/Exceptions/InvalidVirtualServerOwnerException.php` was already written in group 1, and this group did not change it.

## Group 3

Commit `a15be09` on `ring-master/2026-12-11-0457-cortex-virtual-mcp-servers--g3`.

### Files

- `src/Support/AgentAsMcpTool.php` (new, `@internal`, beside `AiToolAsMcpTool`). `MAX_PROMPT_LENGTH = 10000` (D-107) is the only place the limit lives. `AgentAsMcpTool::virtual(VirtualAgentModel, ?Closure $authorize)` names the tool by slug. `AgentAsMcpTool::concrete(string $name, ?Closure $authorize)` names it by registered name. Each runs through `RunVirtualAgentAction` / `RunConcreteAgentAction`, so `AgentFactory` builds the graph on each call, the agent's own timeout applies and the run is audited as before (AC 16). The tool takes one required `prompt` string: the schema has `minLength` 1 and `maxLength` `MAX_PROMPT_LENGTH`, and the rules are `required|string|max`. `handle()` runs in this order:
  1. The optional `authorize` callback. A refusal answers `Unauthorized.` before the input is read. Group 7 passes its `run`/`runOwned` check here (AC 14, D-103).
  2. Validation. A failure answers the field message.
  3. The run. Any throwable from it (a `CircularAgentReferenceException`, an unpublished sub-agent, the provider) is `report()`ed and answered `The agent run failed.`.

  All three are `Response::error`, so `isError` is true.
- `src/Support/PublicationCache.php`: adds `virtualServerKey(string $serverId)`, which builds `{cortex.published}.virtual-server.{id}` from the server id alone, as AC 12 says.
- `src/Domains/VirtualServer/Exceptions/VirtualServerNotPublishedException.php` (new). `forServer($server)` takes its message from `cortex::virtual-servers.not-published` ("This server has no published version."), and `context()` puts `server_id` in the log context.
- `lang/en/virtual-servers.php` (new): `not-published` and `agent-run-failed`.
- `tests/Feature/AgentAsMcpToolTest.php` (new) and `tests/Arch/PublicationCacheKeyTest.php` (extended).

### Tests

- `AgentAsMcpToolTest` calls each tool through laravel/mcp's own `tools/call`, using a bare test server declared in the file. It covers:
  - the constant
  - name, title and description for virtual agents (with and without a description) and concrete agents
  - the input schema (`prompt` only, string, `maxLength`, required)
  - virtual and concrete runs answering the agent text
  - a prompt at the limit, which passes
  - a prompt over the limit, and a missing or empty one: `isError` true with the field message, and the agent never prompted
  - a runtime failure: `The agent run failed.`, no detail leaked, and the exception reported
  - a sub-agent cycle: the same message, with `CircularAgentReferenceException` reported
  - the `authorize` callback refusing (`Unauthorized.` with and without a prompt, the agent never prompted) and allowing
  - the not-published exception: a `CortexException` whose message is the translation and differs from `Unauthorized.` and `Not found.`, with `server_id` in its context
- `PublicationCacheKeyTest` adds three things:
  - `.virtual-server.` joins the formats only the key builder may write.
  - `virtualServerKey` takes exactly one required `serverId`.
  - The key is in the `{cortex.published}` family, ends with the id, differs per id and differs from the agent key.

  Paths are still normalised with `DIRECTORY_SEPARATOR`, so the test passes on every OS.
- I ran only the two test files: 24 tests, 55 assertions, all pass. Pint passes on every touched file. I did not run the full suite (the gate runs it). Larastan cannot bootstrap in this worktree for the same local reason as group 1: the symlinked Atrium registers `PennantPlus\Atrium\PennantPlugin`, which is not installed here.

### Deviations

- Translation path: the file is `lang/en/virtual-servers.php`, not the `resources/lang/en/virtual-servers.php` the task names. `CortexServiceProvider` loads the `cortex::` namespace from `lang/` (beside `lang/en/cortex.php`), so `lang/` is the only place `cortex::virtual-servers.not-published` resolves without changing the provider, which another group owns. CLAUDE.md's note that `loadTranslationsFrom()` covers "the redirect-domain validation message only" is now out of date. That is for group 10 (docs) to fix.
- `AgentAsMcpTool` takes an optional `authorize` callback, which the task text does not list. Group 7 owns the run re-check (AC 14) but cannot edit this file, so the hook is here for it to use.
- `cortex/runtime-exceptions` asks for a row for each new runtime exception. `VirtualServerNotPublishedException` needs one in `docs/agent/standards/cortex/runtime-exceptions.md` (thrown by `VirtualMcpServer`, group 7). No group owns that file, so the row is left for group 10's docs pass or a review fix.
- Retry check: the retry re-ran both test files on commit `a15be09` (24 tests, 55 assertions, all pass) and left the code as it was.

## Wave 1 integration

Merged `--g2` (`2a2fe22`) and then `--g3` (`a15be09`) into the job branch with `--no-ff`. Neither merge had a conflict. Two fixes on the merged branch brought `composer test:unit` to green (1470 tests passed):

- `tests/Feature/AgentAsMcpToolTest.php`: group 3's helper `callAgentTool()` clashed with the global helper of the same name in `tests/Feature/AgentToolCallsTest.php`, which stopped the whole suite from loading. The group 3 helper is now `callAgentAsMcpTool()`.
- `tests/Feature/EventsTest.php`: the action-count guard goes from 41 to 50 for group 2's nine new actions. All of them still pair one start event with one finish event.
- Group 2's six cache tests, which needed group 3's `PublicationCache::virtualServerKey()`, now pass, so 2.3 holds on the merged branch.

## Group 4

HTTP management API (AC 4, 6).

### Files

- `src/Domains/VirtualServer/routes.php`: adds `cortex.virtual-servers.{index,store,show,update,destroy}` and `cortex.virtual-servers.versions.{index,store,show,publish}` under `cortex/virtual-servers`. `{server}` is a slug the request resolves within the owner pair, never bound by the router. `{version}` uses `whereNumber`.
- `src/Domains/VirtualServer/Http/Controllers/VirtualServerController.php` and `VirtualServerVersionController.php` (new). Each method hands its request on to `persist()`, as the virtual agent controllers do.
- `src/Domains/VirtualServer/Http/Requests/` (new):
  - `VirtualServerRequest`, the base for every slug-taking request, with the owner pair through `ResolvesOwner`.
  - `IndexVirtualServersRequest` handles `all_owners` (global `cortex.virtual-servers.view`), `viewAnyOwned` for a pair, and `viewAny` otherwise.
  - The Store, Show, Update and Delete requests for servers.
  - The Index, Store, Show and Publish requests for versions.

  Each validates once with `ownerRules()` plus `XData::rules(...)` and builds its Data with `fromValidated()`.
- `tests/Feature/VirtualServersTest.php`, `tests/Feature/VirtualServerVersionsTest.php` and `tests/Feature/OwnedVirtualServersTest.php` (new).

### Tests

- `VirtualServersTest` covers:
  - the nine route names, their `cortex/virtual-servers` URIs, controllers and `auth:api`
  - the list: empty, filled and paged
  - create (201 with the full resource, `missing` included) and the 422 field mapping: required, duplicate slug, unknown tool, Cortex's own management tool, unknown agent, unknown concrete agent on update
  - show, update (partial) and destroy (204), each 404 for an unknown slug
  - a guest getting 401 and a signed-in caller without abilities getting 403 on every route, changing nothing
  - the ability each route asks
- `VirtualServerVersionsTest` covers:
  - the version list, empty and then newest first
  - create, not published by default and published when asked
  - content and `publish` validation
  - show, and 404 for an unknown number
  - re-publishing an older version (v2, then v1)
  - 404 on show and publish for a version number only another server has, leaving the server unchanged
  - 403 for creating or publishing a version with `view` but no `update`
  - a guest getting 401 on each version route
- `OwnedVirtualServersTest` covers:
  - owned create, with the slug unique within the owner
  - the owner given by route key
  - owner-first agent resolution, refusing another owner's agent and an owned agent on an unowned server (422)
  - the list for an owner and for no owner, plus an empty owner
  - each of the seven slug-taking routes: reaching the named owner's server, or the unowned one without a pair, while the other server stays unchanged
  - 422 for each malformed pair: type without id, id without type, unknown type, id over its maximum
  - 403 for a nonexistent owner
  - 403 for an owner the caller cannot reach, with or without that slug; the caller's scoped grants still reach their own owner
  - 404 for a reachable owner without that slug
  - the same pair rules on list and create
  - `all_owners`: a guest gets 401, a scoped-only caller 403; the global ability lists all owners, `false` is the default; 422 for a non-boolean or an `owner_id`; `owner_type` filters, with an empty page for a type no server has
  - the owner as a lookup key only on update
- I ran only these three files: 110 tests and 502 assertions, all passing. Pint and Larastan (project config, on `src/Domains/VirtualServer/Http` and `routes.php`) both pass. I did not run the full suite; the gate runs it.

### Deviations

- **The HTTP base does not use group 2's `ResolvesOwnedVirtualServer`.** Its `protected function server(): VirtualServerModel` collides with the public `Illuminate\Http\Request::server($key, $default)`. A request class that uses the trait cannot be declared at all: PHP raises a fatal error ("Access level ... must be public"). `VirtualServerRequest` repeats the trait's lookup instead, under `virtualServer()` and `allowsOnServer()`, with the same rules and the same 403-before-404 order. The proper fix is in group 2's file, which this group does not own: rename the trait's `server()` (to `virtualServer()`, say), then have `VirtualServerRequest` use the trait and drop its own copy. The MCP request base has no `server()`, so group 5 can use the trait as it is.
- **Listing scope.** The `all_owners` / owner scope logic sits in `IndexVirtualServersRequest`, because group 2 left no `ListsVirtualServersByOwner` concern beside `ResolvesOwnedVirtualServer`. Group 5's list tool will need the same logic. A shared concern in `Concerns/` would avoid a second copy.
- **`tests/Feature/OpenApiTest.php` fails until group 9 regenerates `openapi.json` and the client.** The new `cortex.virtual-servers.*` routes are not in the committed document yet (`documents every cortex route and no other`, `matches a fresh export`). Group 9 owns those files.
- **The tests went in after the code, not before it.** The code was drafted first. All three test files fail without the routes.

### Retry

- No code or test changes. On `9067e8e`, I re-ran the group's three test files plus `tests/ArchTest.php`: 128 tests and 571 assertions, all passing.
- The first attempt ticked `tasks.md` and wrote this section only in this branch's copy of the spec folder. This retry also ticks the tasks and appends this section in the job worktree.
- `tests/Feature/OpenApiTest.php` has 2 failures (`matches a fresh export`, `documents every cortex route and no other`) because `openapi.json` does not list the new routes yet. `composer client:generate` fixes it (11 of 11 pass). The regenerated `client/src/schema.d.ts`, however, is one of the Atrium build's inputs (`dist/atrium/build.json`), so `AtriumModuleTest` (`was built from the sources as they are now`) fails until `dist/atrium` is rebuilt. That rebuild needs pnpm, which is not installed in this shell, and the GitHub-pinned Atrium SDK. All three artifacts belong to group 9, so I reverted the regeneration and returned the sequencing question as a decision.
