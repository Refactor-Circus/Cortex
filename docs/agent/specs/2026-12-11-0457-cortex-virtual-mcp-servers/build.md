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

## Group 6

Serve route and connect checks (AC 10, 11). Commit `cf8678a` on `ring-master/2026-12-11-0457-cortex-virtual-mcp-servers--g6`.

### Files

- `src/Domains/VirtualServer/VirtualServerServiceProvider.php`: `registerServeRoute()` runs from `boot()` and is skipped while routes are cached. It registers `POST {cortex.mcp.virtual.route}/{server}` only when `enabled === true` and `middleware` is a non-empty array. The default prefix is `mcp/virtual`, and slashes around a custom `route` are trimmed. The route gets laravel/mcp's transport middleware (`ValidateOrigin`, `ReorderJsonAccept`, `ValidateMcpHeaders`, `AddWwwAuthenticateHeader`, the same as `Mcp::web()`) and then the configured list. It is named `SERVE_ROUTE = 'cortex-mcp.virtual-servers.serve'`. That name has no `cortex.` prefix, so Scramble and the OpenAPI export leave the route out. When the route is not registered, `WarningLimiter` logs `virtual-mcp-route-disabled` with `reason` `not-enabled` or `empty-middleware` (plus a `detail` sentence). Each reason is limited separately. `{server}` has no `where` constraint, so a malformed id reaches the code and gets the shared 404.
- `src/Domains/VirtualServer/Support/VirtualMcpServer.php` (new). It extends `Laravel\Mcp\Server`, not Keystone's server: under the Cortex namespace, Keystone's server would pick up Cortex's hook tools. Its constructor is `(Transport $transport, VirtualServerModel $virtualServer)`, and `boot()` sets the server name. `connectable(string $id, ?Authenticatable $user): ?VirtualServerModel` returns null in four cases:
  - the id is not a ULID (`Str::isUlid`)
  - no server has that id
  - the server is orphaned: it has an `owner_type` but that type names no model or the owner row is gone. This case logs `virtual-mcp-orphaned-owner` through `WarningLimiter` with `server`, `owner_type` and `owner_id`. It is checked before the Gate, so it holds for global `connect` holders and with `cortex.authorization.enabled` off.
  - the Gate refuses `connect` (unowned server) or `connectOwned` (owned server) for the caller.

  `notFound()` is the single 404 body, `{"message": "Not found."}`. Group 7 adds tools, instructions and caching to this class.
- `src/Domains/VirtualServer/Http/Controllers/ServeVirtualServerController.php` (new, not in the group's list; see Deviations). This invokable is the route action. It calls `connectable()` with `$request->user()` and answers `notFound()` on null. Otherwise it builds `VirtualMcpServer` through the container on an `HttpTransport`, starts it and returns `$transport->run()`, the same steps as laravel/mcp's `startServer()`.
- `tests/Feature/VirtualServerRouteTest.php`, `tests/Feature/VirtualServerAccessTest.php` (new).

### Tests

- Route: these cases are checked with a log spy (message key and `reason`):
  - `enabled` set to `false`, `null` or `'true'`: not registered, `not-enabled` warning.
  - Empty or null middleware: not registered, `empty-middleware` warning.
  - `true` with middleware: one POST route with the expected URI, name and middleware order, and no warning.
  - A custom `route` (`/agents/mcp/`): URI `agents/mcp/{server}`, `route()` URL ending in the ULID, and the server is served.
  - Every serve route's action is the controller class (a string, not a closure) and survives `prepareForSerialization()` plus serialize/unserialize.
  - Repeated `registerServeRoute()`, a full `boot()` and a request: one warning per reason.
- Access: these cases use Keystone's `FakePermissions` and a `Gate::after` recorder for `connect`/`connectOwned`:
  - On each of `initialize`, `tools/list` and `tools/call`: an unowned server asks `connect`. An owned server asks `connectOwned`: a grant in another owner's scope is refused, a grant in the owner's scope is served, and a global grant is served.
  - `initialize` answers the server name, and `tools/list` answers a tools array.
  - `connect` revoked after `tools/list`: the next `tools/call` gets 404.
  - A direct `tools/call` with no prior list is checked for unowned and owned servers.
  - A guest stopped by `auth:api` gets an exact 401 `{"message":"Unauthenticated."}` with `WWW-Authenticate`, on all three types.
  - A guest that reaches the policy under `['web']` gets the 404 on all three types.
  - One comparison test per request type gets identical 404 bodies for: a policy-refused guest, an unknown ULID, a malformed id, a 26-character non-ULID, an orphaned owner (the caller holds every grant) and a refused signed-in user. In the same test a connect holder is served.
  - Orphaned owner: 404 for a global holder and with authorization off, and the warning is logged once over four requests.
  - An owner type that no longer names a model: 404.
- Run: only this group's two test files plus `tests/ArchTest.php`, 47 tests, all pass. Pint passes on the changed files. The full suite was not run, as instructed. Larastan cannot bootstrap here for the same local reason as groups 1 and 3 (the symlinked Atrium's `PennantPlugin`).

### Deviations

- New file outside the list: `src/Domains/VirtualServer/Http/Controllers/ServeVirtualServerController.php`. AC 10 requires a class route action so `route:cache` works, and `VirtualMcpServer` cannot be one: the router resolves controllers from the container, and the server's constructor needs a `Transport` built from the request. Group 4 owns `Http/Controllers/*.php`, but this file has its own name, so the merge cannot conflict. Group 4's or 5's parity and arch checks that list controllers in this domain must skip it: it reaches no action, and it is registered only while `cortex.mcp.virtual` is on.
- The route-disabled warning fires for every case where the route is not registered, including the default `enabled = false`, as AC 10 reads literally. In practice an install that never turns on virtual servers logs one warning per `cortex.mcp.warning_ttl` window, and each boot costs one cache `add()`. If that is too noisy, reviewers could restrict it to a non-`false` `enabled` or to empty middleware. Doing so would change AC 10's wording.
- AC 10's README sentence ("the middleware list must authenticate") is group 10's (docs). `config/cortex.php` already says it.

## Group 4

HTTP management API (AC 4, 6). Commit `9067e8e` and the retry commit on `ring-master/2026-12-11-0457-cortex-virtual-mcp-servers--g4`.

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
  - create (201 with the full resource, `missing` included) and the 422 field mapping
  - show, update (partial) and destroy (204), each 404 for an unknown slug
  - a guest getting 401 and a signed-in caller without abilities getting 403 on every route, changing nothing
  - the ability each route asks
- `VirtualServerVersionsTest` covers:
  - the version list, empty and then newest first
  - create, with and without publish
  - show, and 404 for an unknown number
  - re-publishing an older version
  - 404 on show and publish for a version number only another server has, leaving the server unchanged
  - 403 for creating or publishing a version with `view` but no `update`
  - a guest getting 401 on each version route
- `OwnedVirtualServersTest` covers:
  - owned create, with the slug unique within the owner
  - owner-first agent resolution, refusing another owner's agent and an owned agent on an unowned server (422)
  - each of the seven slug-taking routes reaching the named owner's server, or the unowned one without a pair
  - 422 for a malformed pair, 403 for an owner that does not exist or that the caller cannot reach, 404 for a reachable owner without that slug
  - `all_owners`: guest 401, scoped-only caller 403, global holder listing all owners, 422 for a non-boolean or an `owner_id`, and `owner_type` as a filter
- Retry run on `9067e8e`: the three files plus `tests/ArchTest.php` give 128 tests and 571 assertions, all passing. I did not run the full suite; the gate runs it.

### Deviations

- **The HTTP base does not use group 2's `ResolvesOwnedVirtualServer`.** The trait's `protected function server()` collides with the public `Illuminate\Http\Request::server($key, $default)`, so PHP refuses to declare a request class that uses it. `VirtualServerRequest` repeats the lookup as `virtualServer()` and `allowsOnServer()`, with the same rules and the same 403-before-404 order. The fix belongs in group 2's file: rename the trait's `server()`, then have this base use the trait.
- **Listing scope.** The `all_owners` / owner scope logic is in `IndexVirtualServersRequest`. Group 5's list tool needs the same logic, and a shared concern in `Concerns/` would avoid a second copy.
- **`tests/Feature/OpenApiTest.php` fails (2 tests) until `openapi.json` and the client are regenerated.** That is group 9's work. `composer client:generate` fixes OpenApiTest, but the new `client/src/schema.d.ts` is an Atrium build input, so `AtriumModuleTest` then fails until `dist/atrium` is rebuilt. That rebuild needs pnpm, which is not installed in this shell. I reverted the regeneration and returned the question as a decision.
- **The tests went in after the code, not before it**, in the first attempt. All three test files fail without the routes.

## Group 7

Serving tools, publication and serve-time rules (AC 12, 13, 14, 15). Commit `a60a161` on `ring-master/2026-12-11-0457-cortex-virtual-mcp-servers--g7`.

### Files

- `src/Domains/VirtualServer/Services/VirtualServerFactory.php` (new). It has two public methods:
  - `instructions($server)` returns the published version's content through `PublicationCache::remember()` under `virtualServerKey($id)`. When nothing is published the closure gives `null`, which is never kept as a cached value, and the method throws `VirtualServerNotPublishedException`.
  - `tools($server, ?Authenticatable $user, bool $listing = false)` builds the served tools in list order:
    1. Registered tools: `ToolRegistry::get()` wrapped in `AiToolAsMcpTool`.
    2. Linked virtual agents, ordered by slug: `AgentAsMcpTool::virtual()`. The run goes through `RunVirtualAgentAction`, so `AgentFactory` builds the agent on each call.
    3. Concrete agents: `AgentAsMcpTool::concrete()`, built from `AgentRegistry`.

  Each agent gets an `authorize` closure:
  - Virtual agents use `Gate::forUser($user)->allows('run' | 'runOwned', $agent)`.
  - Concrete agents use `allows('run', $override)`, where `$override` is the agent's override or an unsaved one. Overrides load in one query.

  With `$listing` set, each agent's closure is asked once and refused agents are left out (D-109). Without it, every agent stays, so its own check answers a call with `Unauthorized.` (D-103).

  A name already taken by an earlier entry is skipped, so a tool beats an agent (D-014). The skipped entry logs `NAME_COLLISION_WARNING` (`virtual-mcp-name-collision`) with `server`, `list`, `entry`, `name` and `served`. These entries are stale (D-016):
  - a tool no longer offered to agents (`not-registered`, `not-offered`, which also covers a Cortex management tool registered under a name)
  - a deleted virtual agent, named by its pivot id (`deleted`)
  - a concrete agent no longer registered (`not-registered`)
  - an entry that throws while built (`failed`)
  - an entry whose MCP name no longer matches `NAME_PATTERN` (`invalid-name`)
  - another owner's agent linked around the write-time rule (`foreign-owner`)

  Each stale entry is skipped and logs `STALE_ENTRY_WARNING` (`virtual-mcp-stale-entry`) with `server`, `list`, `entry` and `reason`. Both warnings go through `WarningLimiter`. They are worked out before the listing filter, so they depend only on the server definition.
- `src/Domains/VirtualServer/Support/VirtualMcpServer.php`:
  - The constructor takes `VirtualServerFactory`, autowired; the controller needs no change.
  - `handle()` resolves the instructions on every message and builds tools only for `tools/list` (listing) and `tools/call`, as the request's user.
  - `runMethodHandle()` answers a server with no published version. A `tools/call` gets a tool result with `isError` true and the `cortex::virtual-servers.not-published` message. Every other request gets a JSON-RPC error (`-32600`, so laravel/mcp's transport answers 400) with the same message.
- `tests/Feature/VirtualServerServingTest.php` and `tests/Feature/VirtualServerCacheTest.php` (new).

### Tests

- Serving (through the serve route, `FakePermissions`):
  - tools/list gives `EchoTool`, `renamed-echo`, the virtual agent and the concrete agent, with their descriptions and the `prompt` schema (`maxLength` is `MAX_PROMPT_LENGTH`). tools/call runs each kind.
  - The prompt is accepted at the limit. Over the limit, or missing, the call gets `isError` true with the field message.
  - `initialize` gives the published content as `instructions`.
  - A server with nothing published answers `tools/call` with `isError` true and its own message (not `Unauthorized.` or `Not found.`), and answers `initialize` and `tools/list` with a JSON-RPC error carrying that message.
  - A caller with `connect` but no `run` gets a tools/list without the virtual agent or the concrete agent: neither the name nor the description is in the body. A direct call to either returns `Unauthorized.`, and the server is still served. The same holds for an owned agent under `runOwned`, with a grant only in another owner's scope.
  - tools/list asks `run` exactly once per agent, and tools/call asks it only of the called agent. `run` revoked after a listing is refused on the next call.
  - A tool and an agent sharing an MCP name: the tool is served, and one collision warning is logged over two requests.
  - Stale entries (an unregistered tool, a registered Cortex management tool, a deleted virtual agent, an unregistered concrete agent): the rest is served, each entry is warned about once over two requests, and `missing` names the same entries. A caller who may run nothing still triggers the stale warning. Another owner's linked agent is never served.
- Cache, through the actions:
  - The entry is cached under the server id: moving the pointer behind the actions' back still serves the cached content.
  - The first request after a publish gets the new content.
  - Publishing v2 then v1 forgets the entry and serves v1.
  - Update and delete each forget the entry.
  - An unpublished state is not cached: a raw publish afterwards is served at once.
- Run: only this group's two files plus group 6's `VirtualServerAccessTest` and `VirtualServerRouteTest`, 48 tests, all pass. I did not run the full suite, as instructed. Pint passes on the changed files. `composer analyse` now bootstraps in this worktree and reports no error in this group's files. It reports 8 errors in other groups' files:
  - group 2: `CreateVirtualServerAction.php:44,45`, `VirtualServerResource.php:67,69` and `VirtualServerEntries.php:211` all report `arrayValues.list`; `VirtualServerEntryRule.php:185,186` reports `nullsafe.neverNull`
  - `ResolvesOwnedVirtualServer` is reported as `trait.unused`. Group 4 could not use the trait, as its section explains.

### Deviations

- `src/Domains/VirtualServer/VirtualServerServiceProvider.php` is in the group's list but did not need a change. The factory is autowired.
- The not-published answer is split by request type. AC 13 asks for "an MCP error with `isError` true", but `isError` exists only on a tool result. So `tools/call` gets that result, and `initialize` and `tools/list` (which have no tool result) get a JSON-RPC error with the same message. The HTTP status is 400, as laravel/mcp's transport answers any request error.
- Agents in tools/list are ordered by slug. The pivot keeps no order of the input list.
- Two serve-time skips go beyond the spec's list: an entry whose MCP name no longer matches `NAME_PATTERN` (MCP clients would refuse it) and another owner's agent linked around the write-time rule (NEX-11 D-017, as `AgentFactory` refuses for sub-agents). Both are warned about as stale entries.

## Group 7 (retry)

### Files

- No code or test changes. Commit `a60a161` already holds the group's work. I reviewed it against AC 12 to 15 and found no gap:
  - the tools built from the three lists
  - the not-published answer and its message
  - the cache keyed by server id, forgotten on publish, re-publish, update and delete, with no unpublished state kept
  - listing filtered with one `run`/`runOwned` check per agent, and a direct call answering `Unauthorized.`
  - a tool winning a name collision
  - stale entries skipped, with `WarningLimiter` warnings that depend only on the server definition

### Tests

- Rerun on `a60a161`:
  - `VirtualServerServingTest` and `VirtualServerCacheTest`: 19 tests, 163 assertions, all pass.
  - The same two files with group 6's `VirtualServerAccessTest` and `VirtualServerRouteTest`: 48 tests, all pass.
  - The two files with `ArchTest`, `AgentAsMcpToolTest` and `VirtualServerActionsTest`: 71 tests, all pass.
- Pint passes on `src/Domains/VirtualServer` and both test files.
- I did not run the full suite, as instructed.
- Larastan did not bootstrap in this session, for the local reason groups 1, 3 and 6 report: the symlinked Atrium registers `PennantPlus\Atrium\PennantPlugin`, which is not installed in the worktree.

### Deviations

- None beyond those listed for group 7 above.

## Group 5

MCP management tools (AC 4, 6). Commit on `ring-master/2026-12-11-0457-cortex-virtual-mcp-servers--g5`.

### Files

- `src/Domains/VirtualServer/Mcp/Requests/` (new):
  - `VirtualServerMcpRequest`, the base for every slug-taking request. It uses group 2's `ResolvesOwnedVirtualServer` as is: the MCP request base has no `server()` to collide with. It offers `serverRules()` (`slug` plus `ownerRules()`), `versionRules()` (adds `version`) and `version()`, one of the server's own versions or `Not found.`.
  - `ListVirtualServersMcpRequest` handles `all_owners` (global `cortex.virtual-servers.view`), `viewAnyOwned` for a pair, and `viewAny` otherwise, the same rules as `IndexVirtualServersRequest`.
  - `CreateVirtualServerMcpRequest` asks `create`, or `createOwned` on the owner.
  - `Show`, `Update` and `Delete` ask `view`, `update` and `delete` through `allowsOnServer()`, which adds `Owned` for an owned server.
  - The version requests: `List`, `Create`, `Show` and `Publish`. Each validates once, with the identifier rules plus `XData::rules(...)`, and builds its Data with `fromValidated()`.
- `src/Domains/VirtualServer/Mcp/Tools/`: nine tool shells on Keystone's `Tool`:
  - `list-virtual-servers-tool`, `create-virtual-server-tool`, `show-virtual-server-tool`, `update-virtual-server-tool`, `delete-virtual-server-tool`
  - `list-virtual-server-versions-tool`, `create-virtual-server-version-tool`, `show-virtual-server-version-tool`, `publish-virtual-server-version-tool`

  The eight that answer with a resource declare `outputSchema()`: `VirtualServerResource` / `VirtualServerVersionResource` `structuredSchema()`, or `collectionSchema()` with the list Data's pagination. Delete answers `Virtual server deleted.` as text (see Deviations).
- `src/Domains/VirtualServer/Concerns/DescribesVirtualServerPayload.php` (new, outside the list; see Deviations): the shared input schemas (server lookup, owner on create, owner scope of the list, server payload), each field described.
- `src/Mcp/CortexServer.php`: the nine tools appended to `TOOLS` (33 to 42) in two groups, and one sentence about virtual MCP servers in the server's instructions.
- Tests:
  - `tests/Feature/VirtualServerToolsTest.php` and `tests/Feature/VirtualServersParityTest.php` (new).
  - `tests/Feature/Mcp/OutputSchemaTest.php`: the structured tool count goes from 29 to 37.
  - `tests/Feature/HistoryTest.php` and `tests/Feature/OwnedVirtualAgentRoutesEnumerationTest.php`: outside the list (see Deviations).

### Tests

- `VirtualServerToolsTest` covers:
  - the nine tools in `TOOLS` (42) under their MCP names
  - `outputSchema()` on the eight structured tools
  - every input field described, and the owner pair on every tool
  - the list empty (`data: []` with `meta`) and paged
  - create, show, partial update and delete
  - `Not found.` for an unknown slug on each of the seven slug-taking tools
  - validation errors that change nothing (a management tool is refused even when registered)
  - versions: next number, publish on create, re-publishing an older one, show, newest first, and `Not found.` for an unknown number or a number only another server has, with no change
  - create or publish of a version refused for a caller with `view` but no `update`
  - `Unauthorized.` for a guest and for a signed-in caller without the ability on all nine tools, with no change
  - the ability each tool asks
  - owned create with the slug unique within the owner, the owner by route key, owner-first agents, and an owned agent refused on an unowned server
  - each slug-taking tool, with: the owner's server or the unowned one; a validation error for each malformed pair; `Unauthorized.` for a missing owner, and for an unreachable owner with or without that slug; `Not found.` for a reachable owner without the slug
  - the pair rules on list and create
  - `all_owners`: guest, scoped-only caller, global holder, a non-boolean, `owner_id` beside it, `owner_type` as a filter
  - the owner on update as a lookup key only
- `VirtualServersParityTest` covers:
  - each `cortex.virtual-servers.*` route has its tool, and the HTTP request and the MCP request name the same actions
  - the structured content equals the HTTP payload for: the server list (empty, filled, paged, owned, `all_owners`); create (MCP create against HTTP show, and HTTP create against MCP show); owned create; show (also with stale `missing` entries); update (both ways); the version list (empty and filled); version create (both ways); version show; publish (v2, then re-publishing v1 over HTTP against MCP show)
  - delete through both surfaces removes the server
  - the not-found answers for an unknown server and for another server's version
- Run: only this group's files, plus `tests/ArchTest.php`, the files touched outside the list, `tests/Feature/Mcp/`, `tests/Feature/Integration/`, `DocsTest`, `VirtualServerEntriesTest`, `VirtualServersTest` and `OwnedVirtualServersTest`. That is 173 + 621 tests, all passing. Pint passes on every changed file. The full suite was not run, as instructed. Per D-110, OpenApiTest's two stale-export failures are expected until group 9. This group adds no route, so it does not change them.

### Deviations

- **`delete-virtual-server-tool` declares no `outputSchema()`.** AC 4 says "each with `outputSchema()`". The HTTP route answers 204 with no body. Delete answers text, as `delete-virtual-agent-tool` and `delete-redirect-domain-tool` do, and an output schema would require structured content. `OutputSchemaTest` requires the declaration only for structured answers. This is returned as a decision.
- **Tool names** follow the plural list convention of the existing tools: `list-virtual-servers-tool` and `list-virtual-server-versions-tool`. AC 4's `list|...-virtual-server-tool` shorthand reads as the same names.
- **Files outside the list:**
  - `src/Domains/VirtualServer/Concerns/DescribesVirtualServerPayload.php` is new. `cortex/mcp-schemas` puts a schema fragment shared by two or more tools in a `Concerns` trait, as `DescribesVirtualAgentPayload`.
  - `tests/Feature/HistoryTest.php` pins `CortexServer::TOOLS` at 33. It now pins 42.
  - `tests/Feature/OwnedVirtualAgentRoutesEnumerationTest.php` collected every Cortex tool with a `slug` input as a virtual agent tool. It now collects only `Domains\VirtualAgent` tools, because the virtual server tools take a server's slug.
- **Listing scope is repeated.** `ListVirtualServersMcpRequest` repeats `IndexVirtualServersRequest`'s `all_owners` / owner scope logic (about 15 lines). A shared concern beside `ListsVirtualAgentsByOwner` would need changes to group 4's request. Group 4 already flagged this.

## Group 8

Audit and orphans (AC 16, 17).

### Files

- `src/Domains/VirtualServer/Events/`: five events are now Keen `Auditable`, each about the server:
  - `VirtualServerCreatedActionEvent`, `VirtualServerUpdatedActionEvent` and `VirtualServerDeletedActionEvent` give `owner_type` and `owner_id` (null for an unowned server).
  - `VirtualServerVersionCreatedActionEvent` gives the owner pair plus `published` (whether the new version was published on creation). Keen's own context still names the version (`version`: type, id, label), never its content.
  - `VirtualServerVersionPublishedActionEvent` gives the owner pair plus `version`, the published number, so a re-publish of an older version reads as such.
- New: `VirtualServersReassigningActionEvent` and `VirtualServersReassignedActionEvent`, the same shape as the agent pair. Keen records the finished event as `virtual_servers.reassigned`.
- `src/Domains/VirtualServer/Actions/ReassignVirtualServersAction.php` (new). It runs in one transaction. Before changing anything it refuses three cases:
  - an id that no server has
  - a slug that the target owner would hold twice, whether against one of its servers or between two moved servers
  - a moved server that lists an owned virtual agent belonging to neither the target owner nor no owner (AC 7)

  A pivot row whose agent is gone is a stale entry, so it does not block the move. The published instructions are cached by server id alone, so the cache is left as it is.
- `src/Domains/VirtualServer/Data/ReassignVirtualServersData.php` (new): `serverIds`.
- `src/Domains/VirtualServer/Exceptions/VirtualServerReassignmentException.php` (new, outside the list; see Deviations).
- `src/Domains/VirtualServer/Support/VirtualMcpServer.php`: `handle()` runs `parent::handle()` inside `Context::scope()`, with the hidden key `SERVING_CONTEXT` (`cortex.virtual_server_id`) set to the server id. `serving()` reads that key. The value is gone once the message is handled.
- `src/CortexServiceProvider.php`:
  - Labels: a virtual server is `{slug}` or `{slug} ({owner_type}:{owner_id})`. A server version is `{server label} v{n}`.
  - Context hook: it now also adds `virtual_server_id` to `VirtualAgentRanActionEvent` and `ConcreteAgentRanActionEvent` entries while `VirtualMcpServer::serving()` is set. The events and their `auditContext()` are unchanged, so the server id is kept, as AC 16 allows.
  - History rule: virtual servers follow the virtual agents' rule. An unowned server needs `view`, an owned one `viewOwned`. A server that is gone, or whose owner is gone, needs `cortex.audit.view`. A server version follows its server, or `cortex.audit.view` once the version is gone. `allowsVirtualAgentHistory()` became `allowsOwnedRecordHistory()`.
- `src/Domains/VirtualAgent/Console/OrphanedVirtualAgentsCommand.php`: adds `--servers` and `--agents`.
  - Without either option it lists agents only, as before. `--servers` lists servers only. `--agents --servers` lists both, as separate sections, agents first.
  - Every section is listed before any of them acts. The notes name the kinds listed.
  - `--delete`, `--reassign-type`/`--reassign-id`, `--include-unmapped`, `--force`, the confirmation questions, the usage errors and the exit codes apply to each section.
  - Agents act first, so servers can follow their agents to the same owner. A failing section stops the run before the next section changes anything.
  - Output for an agents-only run is unchanged.
- Tests:
  - `tests/Feature/VirtualServerAuditTest.php` (new)
  - `tests/Feature/AuditLabelsTest.php`, `tests/Feature/HistoryTest.php` and `tests/Feature/OrphanedVirtualAgentsCommandTest.php` (extended)
  - `tests/Feature/EventsTest.php`: outside the list. The action count goes from 50 to 51.

### Tests

- Audit:
  - The five events are `Auditable`.
  - Create (unowned and owned), update and delete each write one entry about the server, with the owner keys and the slug label. An unowned server is labelled by its slug, not its name.
  - Publishing v2 and then re-publishing v1 writes two `virtual_server_version.published` entries, with `version` 2 then 1, a `published_version_id` change, and the owner keys.
  - Version create writes `published` false or true.
  - No version content is in any entry.
- Runs through a server:
  - Over the serve route, a virtual agent's `virtual_agent.ran` and a concrete agent's `concrete_agent.ran` carry `virtual_server_id`. The run's own keys and the agent's owner keys are still there.
  - No prompt, argument or response text is in either entry.
  - Once the request is handled the hidden Context is empty, and later direct runs carry no server id.
  - The event's own `auditContext()` has no server id.
- Labels: unowned and owned servers, and server versions (`support v1`, `support (workspace:{id}) v2`).
- History, each mirroring the virtual agent case:
  - an owner's member reads that owner's server and not the same-slug server of another owner, over HTTP and MCP
  - a stranger is refused
  - a global `view` holder reads any server but not the whole history
  - an auditor reads everything
  - the whole history stays on `cortex.audit.view`
  - a deleted server or an orphaned owner needs `cortex.audit.view`
  - a version follows its server
- Orphans `--servers`, case for case with the agents file:
  - list, nothing to list, and unmapped types listed apart
  - `--agents --servers` as two sections, and agents only without `--servers`
  - delete through the action (with events, `virtual_server.deleted` entries and versions removed), both kinds deleted, unmapped servers left alone or deleted with `--include-unmapped`, nothing to delete, and the no/yes confirmation
  - reassign through the action (with events and a `virtual_servers.reassigned` entry), and a reassigned server accepted again by `connectable()`
  - reassign by morph alias, unmapped servers with `--include-unmapped`, a server moving with its orphaned agent when both sections run, and unowned agents kept
  - the no confirmation, nothing to reassign, and a bad target (a missing owner or an unknown type), which changes nothing
  - refusals that change nothing: a slug clash with the target, two moved servers sharing a slug, a listed agent of another owner, a listed agent of the dead owner left behind, and an agents-section failure stopping the run before servers
  - the action firing its starting event but no finished event on a refusal, and refusing an unknown id
  - the usage errors with `--servers`
- Run: only this group's files plus `EventsTest` and `AgentRunAuditTest` (149 tests, all pass), then `ArchTest`, `VirtualServerServingTest`, `VirtualServerAccessTest`, `VirtualServerCacheTest`, `VirtualServerActionsTest`, `VirtualServersParityTest` and `VirtualServerToolsTest` (197 tests, all pass). Pint passes on the changed files. I did not run the full suite, as instructed. Larastan cannot bootstrap here, for the same local reason groups 1, 3 and 6 report (the symlinked Atrium's `PennantPlugin`).

### Deviations

- **Files outside the list:**
  - `src/Domains/VirtualServer/Exceptions/VirtualServerReassignmentException.php`. The reassign action refuses with its own typed exception, as `ReassignVirtualAgentsAction` does with `VirtualAgentReassignmentException`.
  - `tests/Feature/EventsTest.php`: the action-count guard, 50 to 51.
  - The two new reassign events are in `Events/`, not `Events/Action/`, for the reason group 1 gives.
- **New CLI option `--agents`.** AC 17 says `--servers` "combines with `--agents`", but the NEX-11 command had no `--agents` option. It is added as an explicit opt-in for the agents section. With neither option the command behaves as before (agents only).
- **Audit context key name.** The server id on run entries is `virtual_server_id`. It is added by Cortex's context hook, not by the run events, so their own `auditContext()` is unchanged, which AC 16's condition allows. It is carried through Laravel's hidden `Context` (`Context::scope()`), so it never reaches log context and is gone once the message is handled.
- **Owner keys** for server entries come from each `Auditable` event's `auditContext()` (AC 16 says those events are `Auditable` with owner keys), not from the context hook that adds them to virtual agent entries.
- **Docs.** The README, UPGRADE and Boost skill lines for `--servers`/`--agents` and the new audit context key belong to group 10.

## Group 8 (retry)

### Files

- No code or test changes. Commit `2d4e392` already holds the group's work. I reviewed it against AC 16 and 17 and found no gap:
  - the five `Auditable` server events with owner keys, and the slug labels
  - a re-publish asserted in the audit test
  - the history rule for servers and their versions
  - `virtual_server_id` on agent runs through a server, with the run events' context shape unchanged
  - `--servers` mirroring the agents cases (list, delete, reassign, bad target, no owner), alone and with `--agents`

### Tests

- The group's four files with `EventsTest`, `AgentRunAuditTest` and `ArchTest`: 167 tests, 684 assertions, all pass.
- The files that touch the same areas (`tests/Arch`, `tests/Feature/Integration`, `tests/Feature/Mcp`, `tests/Modes`, the virtual server files of groups 1 to 7, and the policy, abilities, config, docs, tool-call and virtual agent action tests): 873 tests, all pass.
- `composer lint:check` passes, and `composer test:types` reports 100.0 %.
- I did not run the full suite, as instructed.
- `composer analyse` now bootstraps in this worktree. It reports 7 errors, none in this group's files, and all are the ones group 7 listed in group 2's files:
  - `arrayValues.list` in `CreateVirtualServerAction.php:44,45`, `VirtualServerResource.php:67,69` and `VirtualServerEntries.php:211`
  - `nullsafe.neverNull` in `VirtualServerEntryRule.php:185,186`

  `composer test` runs `analyse` first, so the gate fails on these errors until group 2's files are fixed.

### Deviations

- None beyond those listed for group 8 above.

## Group 9 (salvaged)

### What I found

- No index lock, and no merge or rebase in progress.
- The earlier build agent left all of its work uncommitted. The sources and tests looked complete:
  - the four screens (`index`, `create`, `[slug]` and `history` under `atrium/src/pages/virtual-servers/`)
  - `CortexServerForm` and `CortexServerVersions`
  - the virtual server types and helpers in `components/cortex.ts`
  - the manifest entries (four screens, one navigation item, and the history screen's subject) and the `screens` map
  - the locale strings
  - the two vitest files and the new `integration.test.ts` cases
  - the `OpenApiTest` 3.2.0 cases
  - the workbench version 3.2.0, with `VirtualServerRequest` read by reflection
  - a regenerated `openapi.json` and `client/src/schema.d.ts`
- `dist/atrium` had not been rebuilt.

### What I did and committed

- I re-ran `composer client:generate`. The export and the generated client came out identical to the salvaged files, and the client type-check passes.
- I ran `pnpm -C atrium install`, `typecheck`, `test` and `build`. Vitest reports 19 files and 203 tests, all passing.
- I committed the rebuilt `dist/atrium` with the sources.

### Deviations

- `atrium/src/routes.ts` gains the four layer routes, and `atrium/test/support.ts` gains the `virtualServer`, `ownedVirtualServer` and `serverVersions` fixtures. Neither file is in the group's file list. Both are needed: the `screens` map names these routes, and the tests use these fixtures. The fixtures follow the shape of AC 8. I committed both with the group.
- `tests/Feature/AtriumModuleTest.php` is unchanged. The existing freshness check covers the rebuilt `dist/atrium`.

### Left

- 9.4: I did not run `vendor/bin/pest`, as instructed. The gate runs it.

## Group 9

### Files

- `docs/agent/specs/2026-12-11-0457-cortex-virtual-mcp-servers/tasks.md`: 9.4 is ticked.
- `docs/agent/specs/2026-12-11-0457-cortex-virtual-mcp-servers/build.md`: this section.
- No code changed. Tasks 9.1 to 9.3 were finished and committed in `1e2ddb1` (see "Group 9 (salvaged)" above), and the worktree was clean when this retry started.

### Tests

- 9.4 (`vendor/bin/pest`): not run here, as instructed. The gate runs it after the build and covers AC 18 (`tests/Feature/OpenApiTest.php`) and AC 19 (`tests/Feature/AtriumModuleTest.php`, plus the vitest cases already run in the salvaged commit).

### Deviations

- No new deviations. The ones from the salvaged commit still apply: `atrium/src/routes.ts` and `atrium/test/support.ts` are outside the group's file list.

## Group 10

Docs and release (AC 20).

### Files

- `CHANGELOG.md`: `[Unreleased]` now compares from `v3.2.0`. The new `## [v3.2.0](…/compare/v3.1.0...v3.2.0) - 2026-12-11` release has an intro and three subsections:
  - Added: servers, the management API and its nine tools, serving under `cortex.mcp.virtual`, the five abilities, auditing, orphans `--servers`, and Atrium.
  - Changed: `CortexServer::TOOLS` goes from 33 to 42, the per-key `policies`/`tables` fallback, and `openapi.json` 3.2.0.
  - Upgrade notes.
- `README.md`:
  - The intro gets a virtual MCP servers bullet.
  - The Configuration block gets the `mcp.virtual` entry, and a second `> [!WARNING]` banner says:
    - the middleware must authenticate, and empty middleware means the route is not registered
    - the URL is the ULID, which is not a secret
    - exposed agents spend model tokens with no rate limit, cost cap or concurrency limit
    - the prompt cap is `AgentAsMcpTool::MAX_PROMPT_LENGTH`, named by reference and never by value
  - Five abilities are added to the Permissions table.
  - The Atrium counts change to seven navigation items and fifteen screens.
  - The API table gets five virtual-server rows.
  - OpenAPI is now `3.2.0`, and the MCP Server section says 42 tools.
  - A new `## Virtual MCP servers` section covers turning it on, the payload, the lists, `missing`, the tools, owners and orphans, and what a client gets: connect on every request, the shared 404, the not-published message, `run` filtering and re-checks, order, drift warnings. It also covers cost and auditing.
  - Auditing and History cover servers and `virtual_server_id`.
  - There is a short `## Upgrading to 3.2`.
- `UPGRADE.md` gets a new "Upgrading to 3.2 from 3.1" section covering:
  - the migration
  - the five abilities, denied by default
  - host policies and the six `*Owned` abilities, which fail closed
  - the nine tools, with `CortexServer::TOOLS` going from 33 to 42
  - the `policies`, `tables` and `mcp.virtual` keys, with a snippet
  - owner deletion
- `docs/policies.md`:
  - the policies list now includes the redirect-domain and both virtual-server entries, plus the per-key fallback
  - the bundled-policy table gets a `VirtualServerPolicy` row
  - the endpoint table gets nine rows
  - the orphans `--servers`/`--agents` paragraph
  - a new `## Virtual MCP servers` section: the abilities and hybrid rule table with six `*Owned` abilities, failing closed, lists and agents, and serving with `connect`, the shared 404 and `run` filtering
- `resources/boost/skills/cortex-development/SKILL.md`:
  - the description now mentions virtual servers
  - the config snippet gets `mcp.virtual`
  - the abilities list gets `cortex.virtual-servers.{view,create,update,delete,connect}`
  - the tool count is now 42
  - a new step "11. Virtual MCP servers"
  - two anti-patterns: the ULID is not a secret, and servers are never addressed by id in management
- `docs/agent/standards/cortex/domains.md`:
  - the frontmatter description gets `VirtualServer`
  - a `VirtualServer` domain entry covering `VirtualServerFactory`, `VirtualMcpServer`, `ServeVirtualServerController` and the D-101 note
  - `AgentAsMcpTool` is added under Top level
- `docs/agent/standards-feedback.md`: a D-101 row against `models/stored-identifiers`.
- `tests/Feature/DocsTest.php`:
  - two existing assertions move with the release: the `[Unreleased]` compare link now lives in the v3.2.0 heading test, and README OpenAPI expects `3.2.0`
  - new v3.2.0 docs-promise tests

### Tests

- New `DocsTest` cases:
  - The CHANGELOG has its v3.2.0 heading, Unreleased link and order. It points to UPGRADE.md, and its Added subsection has the key phrases. It names every new ability and every new tool, with names read from `CortexAbilities::ABILITIES` and `CortexServer::TOOLS`.
  - The README mentions `cortex.mcp.virtual` and shows it in the config block. Its warning banner holds the auth middleware, model cost, ULID and prompt-limit-by-reference lines. The README never contains the limit's value. Its `## Virtual MCP servers` section holds the key phrases. It names the management routes by their registered URIs and the nine tools by their served names, and gives the tool count as `count(CortexServer::TOOLS)`. Every ability in the registry is in its Permissions table.
  - The `config/cortex.php` banner before `'virtual'` has the same lines, and the shipped defaults match the README.
  - UPGRADE 3.2 has the abilities ("denied by default"), the six `*Owned` abilities, the nine tools, `CortexServer::TOOLS` and "33 to 42", the `policies`, `tables` and `mcp.virtual` keys, and the migration.
  - In `docs/policies.md`, the `## Virtual MCP servers` section has the policies, hybrid rule, global superset, fail-closed note, `runOwned`, 404, the five abilities and the six `*Owned` abilities. The endpoint table lists the nine tools.
  - The Boost skill covers the switch, URL, abilities, `connectOwned`, API, `--servers`, "42 MCP tools" and the nine tools.
  - `domains.md` has the `VirtualServer` domain, `VirtualMcpServer`, `VirtualServerFactory`, `AgentAsMcpTool` and the frontmatter.
  - `standards-feedback.md` has exactly one row for this spec, naming `models/stored-identifiers`, D-101 and the ULID.
- I ran only `tests/Feature/DocsTest.php`, from the worktree's Pest: 476 tests and 1529 assertions, all passing. Pint passes on the file. As instructed, I did not run the full suite or `composer test`; the gate runs them (10.3 is ticked for the gate).
- The tests were written before the docs but not run against the old docs. Each new case reads text that did not exist before this group: the v3.2.0 heading, the README and UPGRADE sections, the policies section and the D-101 row.

### Deviations

- **CHANGELOG heading form.** AC 20 says the CHANGELOG has `## v3.2.0`. The file's convention, which every earlier release and the v3.1.0 test pin, is a linked heading: `## [v3.2.0](…compare/v3.1.0...v3.2.0) - 2026-12-11`. I kept that convention, and the test asserts it through `changelogRelease('v3.2.0')`.
- **Stale facts in files outside this group, not changed here:**
  - `AGENTS.md` (which `CLAUDE.md` links to) still says `TOOLS` (33), leaves `VirtualServer` out of the domain list, and says `loadTranslationsFrom()` covers "the redirect-domain validation message only". It now also loads `virtual-servers.php`, as group 3 noted.
  - `docs/events.md` does not list the virtual server actions and their events.
  - `docs/agent/standards/cortex/runtime-exceptions.md` has no row for `VirtualServerNotPublishedException`, as group 3 noted.

  Each needs a small edit by whoever owns those files.

## Rework round 1

Fixes for the round 1 gate findings.

### Fixes

- **PHPStan (blocker), 7 errors.**
  - The redundant `array_values()` calls are gone. They wrapped values already typed `list<string>`: in `CreateVirtualServerAction` (`tools`, `concrete_agents`), in `VirtualServerResource::toArray()` (`tools`, `concrete_agents`) and in `VirtualServerEntries::names()` (the non-tool lists).
  - `VirtualServerEntryRule::names()` now uses `->` instead of `?->` on the left of `??`, because `??` already covers a null server.
  - `composer analyse` now reports 0 errors.
- **Generated files (blocker).** I ran `vendor/bin/ringside sync`, and `ringside check` passes now. The files it writes (`.agents/`, `docs/agent/standards.index.yml`, `docs/agent/standards.summary.md`) are git-ignored, so the commit has nothing from it.
- **Knock-on from the resource change.** Without `array_values()`, Scramble infers `tools` and `concrete_agents` on `VirtualServerResource` as `string[]` instead of `unknown[]`, so `OpenApiTest` flagged `openapi.json` as stale. I ran `composer client:generate` to regenerate `openapi.json` and `client/src/schema.d.ts`. Then I ran `pnpm -C atrium typecheck`, which passes, and `pnpm -C atrium build`, which updates `dist/atrium/build.json` so `AtriumModuleTest` passes. No module chunk changed.

### Tests

- `composer test:unit`: 1985 tests and 8565 assertions, all passing. `composer analyse` and `composer lint:check` pass too.

### Notes

- Scramble still describes `virtual_agents` and `missing` on `VirtualServerResource` as `string`, but they are a list and an object. This was already the case before this round, and the findings did not ask to change it.

## Rework round 2

Fixes for the round 2 gate findings.

### Fixes

- **Generated files (blocker).** `ringside check` failed in the worktree with "Generated files are stale or missing". I ran `composer exec ringside sync` in the worktree. It wrote 2 files and synced 40 standards, and `ringside check` passes now. Everything it writes (`.agents/`, `docs/agent/standards.index.yml`, `docs/agent/standards.summary.md`) is git-ignored, so the commit has nothing from it. The files go stale again whenever the worktree's ignored copies are cleaned or rebuilt, so the gate's environment has to run `ringside sync` before `ringside check`. No tracked file can fix this.

### Tests

- `composer test:unit`: 1985 tests and 8565 assertions, all passing.
