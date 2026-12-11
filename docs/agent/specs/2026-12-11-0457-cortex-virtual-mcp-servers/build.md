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
