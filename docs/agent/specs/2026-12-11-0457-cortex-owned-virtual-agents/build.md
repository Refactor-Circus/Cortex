# Build: Cortex: owned virtual agents

## Group 1 (salvaged)

Found: no `index.lock`, no merge or rebase in progress. The previous build agent left group 1 uncommitted but complete in substance:

- New: the owner migration (`owner_type` 64, `owner_id` 128, `owner_key` string(255) default `''`, pair index, unique (`owner_key`, `slug`), old `slug` unique index found and dropped by columns, re-runnable; `down()` throws `DuplicateVirtualAgentSlugException` ("duplicate slug") before changing anything), `InvalidVirtualAgentOwnerException`, `Support\Owners` (morph alias or model class name, D-022; key builder; type rule), `Support\Concerns\ResolvesOwner` (`ownerRules()` with the 64/128 maximums, memoized `owner()`, syntax then authorization/existence, a missing owner refused exactly as an unauthorized caller), `Support\Policies\AllowsForOwner`.
- Changed: `VirtualAgentModel` (`owner()` morph relation, `scopeOwnedBy()`, `saving` hook recomputing `owner_key` and refusing a half pair or a `:` in the type; `owner_key` not fillable), `VirtualAgentFactory::ownedBy()`, both request bases (use `ResolvesOwner`, `refuseOwner()` per surface), Cortex's `Policy` (uses `AllowsForOwner`), the redirect-domain request bases (own owner code removed), `RedirectDomains::owner()` (on `Owners`), `RedirectDomainPolicy` (on `allowsForOwner(..., 'update')`).
- Tests: `OwnerMigrationTest`, `OwnedVirtualAgentModelTest`, `OwnerLayerTest`, `RedirectDomainOwnerTest` (half-named owner now 422, D-012; 64/128 caps), `OwnedRedirectDomainPolicyTest` (throwaway policy, arch rules for the helper), `Modes/RenamedTables/OwnedVirtualAgentsRenamedTablesTest`.

Checked: the unchanged redirect-domain subclasses (`IndexRedirectDomainsRequest`, `StoreRedirectDomainRequest`, `ListRedirectDomainsMcpRequest`, `CreateRedirectDomainMcpRequest`) already call `ownerRules()` and `owner()`, now provided by the trait; laravel/mcp turns the `ValidationException` and `AuthorizationException` thrown from `owner()` into tool errors. Pint passes on the group's files. The test suite was not run here (the gate runs it).

Committed: the group's listed paths, with 1.1 to 1.3 ticked.

Left: 1.4 (the suite run, done by the gate). `tests/Feature/RedirectDomainsTest.php` is also modified in the tree (two assertions moved from 404 to 422 and 403 for the new owner rule, D-012/D-021); it is not in group 1's file list, so it is left uncommitted. The suite needs that change, so it has to be committed with this group (or whichever round fixes it).

## Group 1

Retry finishing 1.4. Tasks 1.1 to 1.3 were already committed (3fac04c) and are kept as they are.

- Files: `tests/Feature/RedirectDomainsTest.php` (outside the group's file list): the leftover change from the salvaged build is now committed. A store with an `owner_type` that names no model now expects 422 on `owner_type` instead of 404 (D-012, D-022), and a store naming a missing owner of a valid type expects 403 instead of 404 (D-021). Without this change the existing suite contradicts the shared owner layer.
- Tests: 1.4 is ticked. As instructed, the suite was not run here. The gate runs `vendor/bin/pest`.
- Deviations: one file outside the list (`tests/Feature/RedirectDomainsTest.php`), changed only to match decisions D-012 and D-021.

## Group 2

Owner-aware authorization (AC 13, 14, 15, 17).

- Files:
  - `src/Domains/VirtualAgent/Policies/VirtualAgentPolicy.php`: `viewAny($user)`, `create($user)`, `view`, `update`, `delete` and `run` are unchanged (D-014). They still answer by the global ability alone, also when asked about an owned agent, so a caller that leaves out the owner fails closed. The new `viewAnyOwned($user, Model $owner)` and `createOwned($user, Model $owner)` abilities, and the per-agent `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned` and `publishOwned` (D-020), use `allowsForOwner()`. `view`/`run` use `.view`/`.run` in the owner's scope or `view` on the owner. `create`/`update`/`delete`/`publish` use `.create`/`.update`/`.delete` (`.update` for publishing) or `update` on the owner. A global grant counts for every owner (D-015). Guests are refused. An agent whose owner row is gone, or whose `owner_type` no longer names a model (checked with `Owners::modelClass()` before loading the relation), is refused for everyone. Asked about an unowned agent, the per-agent `*Owned` abilities answer like their v3.0.2 counterparts (`$this->view()` and so on, so a subclass's overrides apply).
  - `src/Domains/VirtualAgent/Policies/VirtualAgentVersionPolicy.php`: still defers to the agent through the Gate. Unowned agents get `view`/`update` (v3.0.2). Owned agents get `viewOwned`, `updateOwned` (new version) and `publishOwned` (publish), so a host agent policy without them also refuses the versions of owned agents.
  - `tests/Fixtures/OwnerModel.php`: an owner model on the workbench `organizations` table, with no policy. The test defines the owner's `view`/`update` rule as Gate abilities it can switch, and they answer guests too.
  - `tests/Fixtures/Policies/OwnerUnawareVirtualAgentPolicy.php`: a plain v3.0.2-style host policy that lets every signed-in user through and has no `*Owned` abilities.
  - `tests/Fixtures/Policies/LegacySignatureVirtualAgentPolicy.php`: a subclass that overrides every v3.0.2 signature.
  - `tests/Feature/OwnedVirtualAgentPolicyTest.php` (14 tests). Unowned agents are unchanged, and a scoped grant or the owner's rule opens nothing on them. The `*Owned` abilities on an unowned agent are covered. The four combinations: neither; owner rule alone (view side and update side separately); scope alone, one ability at a time, that owner only; both. Also covered: the global superset across owners; guests refused even when the owner's rule allows them; orphaned and unmapped owners refused for everyone; v3.0.2 abilities on an owned agent are global-only; the `viewAny`/`create` signatures plus `viewAnyOwned`/`createOwned`; the legacy subclass loads and inherits the owned abilities; the owner-unaware host policy refuses every owned operation (versions included, even with every global and scoped grant) while unowned agents pass; a `Gate::after` probe shows the version policy asking `viewOwned`/`updateOwned`/`publishOwned` for an owned agent and `view`/`update` for an unowned one.
- Tests: as instructed, the full suite was not run (the gate runs it). Run alone, `tests/Feature/OwnedVirtualAgentPolicyTest.php` (14 passed), `tests/Feature/PolicyTest.php` and `tests/ArchTest.php` pass. Pint passes, and PHPStan passes on the policies.
- Found, outside this group: `TestCase` rolls the migrations back after every test, and the owner migration's `down()` throws on a slug shared by two owners. Any test that leaves the same slug under two owners therefore errors in teardown. Run alone, `tests/Feature/OwnedVirtualAgentModelTest.php` fails this way in 2 tests ("keys an owned agent ...", "scopes agents to one owner ..."). Groups 3 to 5 will hit the same thing. This group's tests use distinct slugs, so they are not affected. The fix belongs to group 1's files or `tests/TestCase.php` (for example, empty the virtual agents table before the rollback). It is not made here.
- Deviations: none. Only the group's listed files were touched.

## Group 2 (retry)

The group's work from 9771b5d is kept unchanged. 2.1 to 2.3 were already ticked, and checking them against AC 13, 14, 15 and 17 and decisions D-014, D-015 and D-020 found nothing to change.

- Files: none changed in this retry.
- Tests: `tests/Feature/OwnedVirtualAgentPolicyTest.php` passes (14 tests, 191 assertions). Pint passes on the group's files. The full suite (`vendor/bin/pest --parallel`: 1093 tests, 1076 passed, 11 failed or errored) fails only in group 1's files, none in this group's:
  - `OwnedRedirectDomainPolicyTest` (4) and `OwnerLayerTest` "treats a well-formed owner of another model type alike": the owner is `VirtualAgentModel`, whose class name (66 characters) is over the `owner_type` maximum of 64 (D-023), so the request answers 422. Under D-022 and D-023 these fixtures need an owner with a shorter class name or a morph alias.
  - `OwnerLayerTest` "resolves an owner once per request": 2 `organizations` queries instead of 1. `ResolvesOwner::owner()` memoizes, so the second query comes from elsewhere on the redirect-domain store path.
  - `OwnerLayerTest` "answers a missing owner exactly as an owner the caller may not reach": the compared answers include exception traces, which differ by line.
  - `OwnedVirtualAgentModelTest` (2), `OwnerMigrationTest` (2), `Modes/RenamedTables/OwnedVirtualAgentsRenamedTablesTest` (2): the teardown problem noted above (`TestCase` rolls back, and the owner migration's `down()` throws on a slug shared by two owners).
- Deviations: none. These are not fixed here: they are group 1's files and the shared `tests/TestCase.php`, outside this group's list. They need a fix round on group 1.

## Group 4

Runtime, cache and auditing (AC 18, 19, 20). Committed on `ring-master/2026-12-11-0457-cortex-owned-virtual-agents--g4` (b225b33). A previous attempt had left the work uncommitted in the worktree. It was reviewed against the spec, decisions and Keen's hooks, one test import was fixed, and it was committed.

- Files:
  - `src/Cortex.php`, `src/Facades/Cortex.php`: `virtualAgent($slug, ?Model $owner = null)` and `runVirtualAgent($slug, $input, ?Model $owner = null)` resolve through `ownedBy($owner)`. Without `owner:` the slug resolves among unowned agents, and neither falls back to the other. The facade docblock gives the new signatures and an `owner:` example. Positional calls are unchanged.
  - `src/Support/PublicationCache.php`: `virtualAgentKey(string $ownerKey, string $agentId)` is the one key builder. The key is `{cortex.published}.virtual-agent.{xxh128(owner_key)}.{id}`. The owner key is hashed because it may be up to 255 characters and the key must stay short for every store. The Redis hash tag is unchanged.
  - `src/Domains/VirtualAgent/Services/AgentFactory.php`: reads its key with the agent's `owner_key`. Sub-agents are still followed by their stored id. The actions (group 3) resolve slugs owner-first and then among unowned agents when they write the link. At run time the factory refuses a link to another owner's agent, or from an unowned agent to an owned one (AC 11, D-017), with `ForeignSubAgentException`.
  - `src/CortexServiceProvider.php`:
    - Context hook: `AuditHooks::context()` adds `owner_type`/`owner_id` as top-level context keys to every entry whose subject is a virtual agent. That covers `virtual_agent.ran` and the model-change entries (created, updated, deleted). Both values are null for an unowned agent, and other subjects get neither key.
    - Label hook: `AuditHooks::label()` names an owned agent `{slug} ({owner_type}:{owner_id})`. It returns null for an unowned agent, so Keen's v3.0.2 naming (the name) still applies.
    - History rule: `Keen::authorizeHistory('cortex', ...)` now handles virtual agents itself. An existing unowned agent needs `view` and an owned one `viewOwned` (so D-015's global superset and the orphan refusal apply), otherwise `cortex.audit.view`. A gone agent (Keen hands over only its class) needs `cortex.audit.view`. The whole history still needs `cortex.audit.view`.
  - `src/Domains/VirtualAgent/Events/VirtualAgentRanActionEvent.php`: docblock only. The owner keys come from the context hook.
- Tests:
  - `tests/Feature/RuntimeTest.php`: facade `owner:` and the unowned default, positional calls, no cross-owner or unowned fallback, the docblock, and run-time sub-agents. For sub-agents: the owner's agent wins over an unowned one with the same slug, the unowned one is the fallback, and foreign links are refused (direct, unowned→owned, and through an unowned middle agent).
  - `tests/Feature/PublicationCacheTest.php`: two owners and an unowned agent share a slug, each is published and run through the facade, none gets another's prompt, and there are 3 distinct warm keys. Also: invalidation on publish and on delete for owned and unowned agents, the other owner's key left untouched, the longest owner key fits, and both key kinds keep the hash tag.
  - `tests/Arch/PublicationCacheKeyTest.php`: `{cortex.published}` and `.virtual-agent.` appear only in `src/Support/PublicationCache.php`. `virtualAgentKey()` requires both arguments, and every caller in `src/` passes `owner_key`.
  - `tests/Feature/AgentRunAuditTest.php`: owner keys in the `virtual_agent.ran`, `virtual_agent.updated` and `virtual_agent.deleted` context, null for unowned, absent elsewhere.
  - `tests/Feature/AuditLabelsTest.php`: the owned label on a ran entry and on a model-change entry, and the unowned label unchanged.
  - `tests/Feature/HistoryTest.php`: owner member, stranger, admin, global holder, two owners sharing `reviewer` (the member is refused the other's, over HTTP and MCP), and the whole history kept on `cortex.audit.view`. Deleted owned, deleted unowned and orphaned agents need `cortex.audit.view`. An entry written without owner keys about a gone agent never shows in an owner's agent history.
  - `tests/Feature/CortexAbilitiesTest.php` (outside the list): the existing "gone record → `viewAny`" case is split. A gone virtual agent now needs `cortex.audit.view` (AC 20), and other gone records keep `viewAny`.
- Checks run: Pint passes on every changed file. PHPStan could not bootstrap in this environment: the locally symlinked Atrium names a missing `RefactorCircus\PennantPlus\Atrium\PennantPlugin`, which is unrelated to this change. As instructed, the suite was not run here (the gate runs it).
- Deviations:
  - Files outside the group's list:
    - `src/Domains/VirtualAgent/Actions/{CreateVirtualAgentVersion,PublishVirtualAgentVersion,DeleteVirtualAgent}Action.php` (group 3's files): one-line change each, so every invalidation goes through the owner-aware key builder (AC 19).
    - `src/Domains/VirtualAgent/Exceptions/ForeignSubAgentException.php` (new): the run-time guard.
    - `tests/Feature/CortexAbilitiesTest.php`: the history rule change above.
    - Group 3 builds beside this group and edits the three action files, so expect a small merge there.
  - AC 20's "per-agent filter keys on slug plus owner": Keen's history filter keys on `subject_type`/`subject_id`, which is stricter, because one agent's id is never another's. This needs no Keen change. Entries written before 3.1.0 can only be about unowned agents. They never appear in an owned agent's history. For a gone agent they need `cortex.audit.view`. For an unowned agent that still exists they stay readable with `view`, as in v3.0.2, since Keen's hook decides per subject, not per entry.
  - Teardown: tests that leave one slug under two owners delete the owned rows in `afterEach`, working around the `down()` duplicate-slug teardown issue noted under Group 2. The shared fix still belongs to group 1 or `tests/TestCase.php`.

## Group 3 (salvaged)

Found: no `index.lock`, no merge or rebase in progress. The previous build agent left group 3 uncommitted on `ring-master/2026-12-11-0457-cortex-owned-virtual-agents--g3`. The code and all six test files were complete (none cut off mid-write). The helpers they call (`Owners::keyFor/key/modelClass/typeRule`, `TYPE_LENGTH`/`ID_LENGTH`, `ResolvesOwner::owner()/ownerRules()/refuseOwner()`, `scopeOwnedBy`, `VirtualAgentFactory::ownedBy`) exist from groups 1 and 2.

- Routes and requests (AC 8, 10): `{agent:slug}` is now `{agent}`, and controllers no longer type-hint the model. `ResolvesOwnedVirtualAgent` (new concern) resolves the slug in both request bases within `owner()`, or among unowned agents without a pair. The owner pair is read from the query or the body. If the caller may reach the owner but it has no agent of that slug, the answer is 404 (MCP `Not found.`). If the caller cannot reach the owner, the answer is 403 (`Unauthorized.`, D-021). `allowsOnAgent()` asks the v3.0.2 ability for an unowned agent and `{ability}Owned` for an owned one (D-020). Every slug-taking tool schema takes `owner_type`/`owner_id` (`DescribesVirtualAgentPayload::ownerLookupSchema()`).
- Create (AC 5, 11): `CreateVirtualAgentData` gains `ownerType`/`ownerId`, and `rules($owner)` scopes slug uniqueness to the owner's `owner_key`. Create authorizes with `createOwned` on the owner, and the action sets the non-fillable owner pair once.
- Lists (AC 6, 7, 16): list, search and runnable take `?Model $owner` and `all_owners`/`owner_type`. The rules are in `ListVirtualAgentsData::ownerScopeRules()`: a boolean that also accepts `true`/`false` from a query string, and `owner_id` prohibited when `all_owners` is accepted. Authorization is in the new concern `ListsVirtualAgentsByOwner`: `viewAnyOwned` on the owner, or the global `cortex.virtual-agents.view` ability for `all_owners`. The new concern `ScopesVirtualAgentsToOwners` scopes the queries. A listed owner scope skips the per-agent `view`/`run` checks. Every list orders by `slug` then `owner_key`; search and runnable order by name, then slug, then `owner_key`. `ListRunnableAgentsData` is new.
- Resources (AC 9, 12): `VirtualAgentResource` has `owner_type`/`owner_id`, nullable and required. `AgentReferenceResource` gives the pair for owned agents only. `ShowSettingsSummaryAction` takes the user and returns `can_list_all_owners`, which is true exactly when the caller holds the global `cortex.virtual-agents.view`. `SettingsSummaryResource` declares the field as required.
- Sub-agents (AC 11, D-017): `subAgentIds($slugs, $ownerKey)` resolves owner-first, then among unowned agents. `SubAgentSlugsExist($ownerKey)` refuses other owners' agents, and refuses owned agents for an unowned parent. It also has `notShadowing()` (slug rule on create) and `notShadowed()` (each `sub_agents.*` on update) for the shadowing 422s.
- Tests: `OwnedVirtualAgentsTest`, `OwnedVirtualAgentRoutesEnumerationTest` (derived from the router and `CortexServer::TOOLS`, with no-change assertions on rows, versions, sub-agent links, the cache store, the audit count and events after refused writes), `OwnedVirtualAgentsParityTest`, `OwnedSubAgentsTest`, `OwnedAuthorizationCountTest` (a `Gate::before` probe plus a spy `Permissions`, N=1 vs N=25), `ShowSettingsSummaryActionsTest` additions, and the new `tests/ArchTest.php` rule (each controller and its tool reach the same action).
- What this salvage changed: Pint fixed `tests/ArchTest.php` (imports for the new rule only). Pint passes on every other touched file. The suite was not run here (the gate runs it).
- Committed (ef7caa4): the group's listed paths, plus four files outside the list:
  - `src/Domains/VirtualAgent/Concerns/{ResolvesOwnedVirtualAgent,ListsVirtualAgentsByOwner,ScopesVirtualAgentsToOwners}.php` (new, used only by this group's files, which cannot load without them).
  - `tests/Feature/Http/SettingsSummaryTest.php`: its exact-JSON assertion now includes `can_list_all_owners`.
- Left: 3.4 (the suite run, done by the gate). Watch for:
  - Merge: group 4 also edited `CreateVirtualAgentVersionAction`, `PublishVirtualAgentVersionAction` and `DeleteVirtualAgentAction` (cache key builder). This group did not touch them, so expect a clean merge or a small one.
  - Ordering: the plain list changed from name order to `slug`, `owner_key` order (AC 7). An existing test that expects name order would need updating.
  - Routes: AC 8 names "update PUT and PATCH", but only a PATCH route exists (unchanged). The router-derived enumeration covers exactly what is registered.

## Group 4 (retry)

The work committed in b225b33 is kept. 4.1 to 4.3 were already ticked.

- Files: `tests/Arch/PublicationCacheKeyTest.php` (759a979). The test "passes the agent's owner key wherever a virtual agent key is read or forgotten" always failed. Pest's `toContain()` is variadic, so the failure message was read as a second needle. It now asserts `str_contains($arguments, 'owner_key')` with `toBeTrue($message)`.
- Tests: the group's files were run alone, together with `tests/Feature/CortexAbilitiesTest.php` and `tests/ArchTest.php`: 146 passed, 457 assertions. Pint passes on the changed file. As instructed, the full suite was not run (the gate runs it).
- Deviations: none new. The open point about entries written before 3.1.0 is raised as a decision: Keen's history hook decides per subject, not per entry. Those entries need `cortex.audit.view` when their agent is gone. When their unowned agent still exists, they stay readable with `view`, as in v3.0.2.
## Group 3

Virtual agent JSON API and MCP with owners (AC 5 to 12, 16, 27). This retry finishes 3.4. The group's code and tests from ef7caa4 (salvaged) are kept unchanged, and 3.1 to 3.4 are ticked here.

- Files (from ef7caa4):
  - Routes and requests: `{agent:slug}` becomes `{agent}` in `routes.php`. The HTTP and MCP request bases resolve the agent by slug within `owner()`, and every slug-taking request and tool schema takes the owner pair (`DescribesVirtualAgentPayload`).
  - Data, actions and resources: `CreateVirtualAgentData`, `UpdateVirtualAgentData`, `ListVirtualAgentsData` (`all_owners`, with `owner_id` prohibited alongside it), `ListRunnableAgentsData` (new) and `SearchAgentsData` carry the owner. The create, update, list, runnable, search and settings-summary actions thread it through. `ShowSettingsSummaryAction` and `SettingsSummaryResource` add `can_list_all_owners`. `AgentReferenceResource` and `VirtualAgentResource` add `owner_type` and `owner_id`. `ResolvesVirtualAgentReferences` and `SubAgentSlugsExist` resolve sub-agents owner first, then unowned, and refuse an unowned agent referencing an owned one with 422.
  - Controllers and tools: updated to pass the owner. Each HTTP controller and its MCP tool call the same action.
  - Tests: `OwnedVirtualAgentsTest`, `OwnedVirtualAgentRoutesEnumerationTest` (built from the router and `CortexServer::TOOLS`), `OwnedVirtualAgentsParityTest`, `OwnedSubAgentsTest`, `OwnedAuthorizationCountTest` (N=1 and N=25), `ShowSettingsSummaryActionsTest`, and the `ArchTest` rule that each controller and its tool share an action.
- Tests: 3.4 is ticked. As instructed, the suite was not run here; the gate runs `vendor/bin/pest`. Pint passes on `src/Domains/VirtualAgent`, `tests/ArchTest.php` and `tests/Feature`.
- Deviations (files outside the group's list, all in ef7caa4):
  - `src/Domains/VirtualAgent/Concerns/ListsVirtualAgentsByOwner.php` (new). The list, search and runnable requests (HTTP and MCP) share its `all_owners`, owner and `viewAny`/`viewAnyOwned` authorization logic.
  - `src/Domains/VirtualAgent/Concerns/ResolvesOwnedVirtualAgent.php` (new). Both request bases share its slug-within-owner lookup. It answers 404 for an agent the caller may not list.
  - `src/Domains/VirtualAgent/Concerns/ScopesVirtualAgentsToOwners.php` (new). The list, search and runnable actions share its owner scoping and owner reference.
  - `tests/Feature/Http/SettingsSummaryTest.php` (changed): the existing settings-summary assertions now expect the new `can_list_all_owners` field.

## Group 5

The orphans command (AC 21, D-016, D-024). Tasks 5.1 to 5.3 are ticked.

- Files:
  - `src/Domains/VirtualAgent/Console/OrphanedVirtualAgentsCommand.php` (new): `cortex:virtual-agents:orphans` with `--delete`, `--reassign-type=`/`--reassign-id=`, `--include-unmapped` and `--force`.
    - Listing: it reads the distinct owner types once. For each type that resolves (`Owners::modelClass()`), it reads agents with `chunkById(CHUNK = 500)` and makes one `whereIn` owner lookup per chunk. The lookup uses the owner's key and skips global scopes.
    - Unmapped types: agents whose type resolves to no class are listed in their own "Unmapped owner types" table. They are acted on only with `--include-unmapped`.
    - Notes: every run prints that owner ids must not be reused and that hosts should run the command whenever an owner is deleted.
    - Usage errors (D-024): `--delete` with either `--reassign-*` option, or only one of the pair, exits `INVALID` with a message before anything is read or changed.
    - Target owner: it is found with `Owners::find()` (morph alias or class name, then route key or key). A missing owner exits `FAILURE`.
    - Confirmation: without `--force` the command asks first. Answering no prints "Nothing changed." and exits 0. So does a run with nothing to act on.
    - Delete: each agent goes through `DeleteVirtualAgentAction`.
    - Reassign: goes through the new action. A `VirtualAgentReassignmentException` prints its cause plus "Nothing changed." and exits `FAILURE`.
  - `src/Domains/VirtualAgent/Actions/ReassignVirtualAgentsAction.php` (new): `handle(ReassignVirtualAgentsData $data, Model $owner): Collection`. It dispatches the starting and finished events.
    - Checks: inside one transaction, before any write, it refuses:
      - a slug clash: with the owner's existing agents, or between two moved agents;
      - an agent left behind that uses a moved agent;
      - a moved agent that uses an owned agent outside the move and not of the new owner;
      - shadowing (AC 11), in both forms: a moved agent taking the slug of an unowned sub-agent that the owner's agents use, or a moved agent using an unowned agent whose slug the owner holds.
    - Writes: it saves each agent through the model, so `owner_key` is recomputed and model events and audit entries fire. After commit it forgets the old and new `virtualAgentKey()` of each agent through the key builder.
  - `src/Domains/VirtualAgent/Data/ReassignVirtualAgentsData.php` (new): `agentIds`, with `rules()`.
  - `src/Domains/VirtualAgent/Events/VirtualAgentsReassigningActionEvent.php` and `VirtualAgentsReassignedActionEvent.php` (new). The starting event carries the Data and the owner. The finished event carries the moved agents and the owner.
  - `src/Domains/VirtualAgent/Exceptions/VirtualAgentReassignmentException.php` (new, on `CortexException`).
  - `src/Domains/VirtualAgent/VirtualAgentServiceProvider.php`: registers the command behind `runningInConsole()`.
  - `tests/Feature/OrphanedVirtualAgentsCommandTest.php` (new, 34 tests) covers:
    - listing, and the empty list;
    - unmapped types listed apart (a renamed morph alias and a missing class);
    - `--delete` through the action: events, `virtual_agent.deleted` audit entries, versions removed, unmapped agents untouched;
    - `--include-unmapped` for delete and for reassign;
    - reassign, including by morph alias;
    - old and new cache keys invalidated;
    - clash (against the owner, and between two moved agents), references in both directions, and both forms of shadowing, each leaving rows, versions and links unchanged;
    - target owner missing, or not a model type;
    - answering no, for delete and for reassign;
    - both usage errors, in three option combinations;
    - exit codes;
    - query counts: at most 6 queries, and the same count for 2 and 40 agents per type. A few action-level cases cover partial moves, which the command cannot produce: an agent left behind uses a moved agent, a moved agent uses its old owner's agent, and a refused move fires the starting event and no finished event.
- Tests: this group's file was run alone (34 passed, 138 assertions). So were `tests/ArchTest.php`, `tests/Arch`, `EventsTest`, `PublicationCacheTest` and `TablesTest` (66 passed). Pint and PHPStan pass on the changed files. The full suite is left to the gate.
- Deviations:
  - `tests/Feature/EventsTest.php` (outside the group's list): its action count goes from 40 to 41 for the new action. Without this change that test fails.
  - Test location: the console layer of `testing/test-layers` names `tests/Feature/Console/`, and action cases belong in an `*ActionsTest.php`. The group's file list fixes `tests/Feature/OrphanedVirtualAgentsCommandTest.php`, so both live there.

## Group 5 (retry)

The work committed in 0be31a0 is kept. Tasks 5.1 to 5.3 were already ticked, and this retry changes no code.

- Files: none changed. The command, the action, its Data, events and exception, and the provider registration were checked against AC 21 and D-024 and match. That covers: usage errors exit `INVALID` before anything is read; a missing target owner and every clash, reference or shadowing failure exit `FAILURE`, printing "Nothing changed."; answering no exits 0; old and new cache keys are forgotten after commit through the key builder.
- Tests: `tests/Feature/OrphanedVirtualAgentsCommandTest.php`, `tests/Feature/EventsTest.php` and `tests/ArchTest.php` were run together: 62 passed, 250 assertions. The full suite is left to the gate.
- Deviations: none new. Those recorded in the Group 5 section above still apply.

## Group 6 (salvaged)

Found: no `index.lock`, no merge or rebase in progress. The previous agent left these changes uncommitted:

- the Atrium SDK pin bumped to `7d913400a60dd77afdc5611effae2bf142eebc09`, which `git ls-remote` confirms is tag v3.1.1, with its lockfile;
- `openapi.json` and `client/src/schema.d.ts` regenerated;
- `OpenApiTest` updated (version 3.1.0, the workbench pin, the owner fields and `can_list_all_owners`);
- the workbench pin set to 3.1.0. Scramble now reads `Http\Request` and `VirtualAgentRequest` by reflection, because their memoized private owner and agent properties otherwise dropped resources from responses.

It had also changed five group 3 request files: `VirtualAgentRequest` gains `rules()` returning `ownerRules()`, and the index-versions, run, store-version and update requests add `ownerRules()` to their rules. This documents the owner pair in the OpenAPI document and the client, matching what the MCP base already does in `agentRules()`. `Data::fromValidated` ignores the extra keys. No Atrium source, test or build had been touched.

Committed:

- b8902c0, task 6.2:
  - `composer client:generate` was re-run. It is deterministic: the `openapi.json` sha256 matches line 1 of `schema.d.ts`. `OpenApiTest` was run alone: 11 passed.
  - The commit includes the five request files above, because the regenerated `openapi.json` depends on them.
- The follow-up commit, tasks 6.1, 6.3 and 6.4, on SDK v3.1.1:
  - `atrium/src/components/cortex.ts`:
    - `CortexSettingsSummary.can_list_all_owners`;
    - owner helpers: `ownerFromQuery()` does the client-side syntax check (half-named pair, or `:` in `owner_type`, is invalid); also `ownerParams()`, `ownerOfAgent()`, `ownerLabel()`, `virtualAgentPath()`, `virtualRunPath()`, `canListAllOwners()` and `listOwnerParams()`.
  - `CortexOwnerCell.vue` (new): shows `workspace:12`, blank when unowned.
  - `CortexOwnerFilter.vue` (new, Nuxt UI only): `USelect` with Unowned, Any owner and specific owner. "Any owner" is offered only when `can_list_all_owners` is true. The specific owner takes two required `UInput`s.
  - `pages/virtual-agents/index.vue`:
    - owner column and filter. The filter lives in the route query: none, `?owners=all` (sends `all_owners=true`), or `?owner_type=&owner_id=`.
    - links, run and delete carry the pair.
    - an invalid pair shows `cortex-invalid-owner` and sends nothing.
  - `pages/virtual-agents/[slug].vue`:
    - shows the owner.
    - show, versions list and delete send the pair in the query; versions store and publish send it in the body.
    - an invalid pair shows the error and sends nothing.
    - the publish `version` path parameter is now a string, as the regenerated client types it.
  - `CortexAgentForm.vue`: update sends the pair in the body. For an owned agent, the sub-agent options are the owner's agents plus the unowned ones.
  - `pages/run.vue`, the picker:
    - it sends the page's pair when there is one, else `all_owners=true` when allowed.
    - an owned option is labelled `Name (type:id)` and runs with the pair in the body.
    - `?agent=virtual:{slug}&owner_type=&owner_id=` preselects that option.
  - `atrium.ts`, the search source:
    - it reads the page's pair through the SDK's `atriumRouter()`, and sends that pair or `all_owners=true`.
    - owned results show the owner in the subtitle and link with the pair.
  - Locale strings added.
  - Tests: new cases in `virtual-agents`, `virtual-agent`, `run` and `search`, plus the new `atrium-pin.test.ts`.
  - Rebuilt `dist/atrium`; `build.json` `shared_api` is `2.0`.
- Checks: `pnpm install`, `typecheck`, `test` (17 files, 148 passed, nuxt-ui-guard included) and `build` all pass. `tests/Feature/AtriumModuleTest.php` was run alone: 6 passed. pnpm ran through `npx pnpm@10.18.0`, because pnpm is not on PATH here.

Left: 6.5, the full `vendor/bin/pest` run, is left to the gate as instructed. Composer floors for Keystone, Keen and Atrium are unchanged, since build and typecheck passed on them.

Deviations:

- `atrium/test/support.ts` (outside the group's list):
  - the shared fixtures need `owner_type` and `owner_id`, now required in `VirtualAgentResource`, and `can_list_all_owners`, or typecheck fails;
  - it also gains the `ownedAgent` and `ownedRunnableAgents` fixtures.
- The five group 3 request files listed above (outside the group's list), committed with the regenerated `openapi.json`.

## Group 6

This retry keeps the salvaged work in b8902c0 and ac5d63a, which finished tasks 6.1 to 6.4 (see "Group 6 (salvaged)" above). Only 6.5 was left.

- Files: no code changed. `tasks.md` ticks 6.5, and this section was added.
- Tests: the full `vendor/bin/pest` run (6.5) was not run here, because the instructions leave it to the gate. 6.5 is ticked so the gate's run covers it. The checks recorded for the salvaged commits still stand: `OpenApiTest` 11 passed, `AtriumModuleTest` 6 passed, and Atrium `typecheck`, `test` (148 passed) and `build` all pass.
- Deviations: none new. The two in "Group 6 (salvaged)" still apply: `atrium/test/support.ts`, and the five group 3 request files.

## Group 7

Docs and release (AC 26). Tasks 7.1 to 7.3 are ticked.

- Files:
  - `tests/Feature/DocsTest.php`: new docs-promise tests, written first, in the style of the existing ones (100 new cases):
    - CHANGELOG `[v3.1.0]`: the heading (compare link from v3.0.2, dated, before v3.0.2, and Unreleased now compares from v3.1.0); the strings required under Added, Changed (including each of the seven `*Owned` abilities) and Upgrade notes.
    - README: an "Owned virtual agents" section (`owner_type`, hybrid rule, `all_owners`, `can_list_all_owners`, `owner: $workspace`, the orphans command, a link to `docs/policies.md`), an "Upgrading to 3.1" section with the upgrade notes, and the OpenAPI section at `3.1.0`.
    - UPGRADE.md: an "Upgrading to 3.1 from 3.0" section with the same notes and the seven abilities.
    - `docs/policies.md`: an "Owned virtual agents" section covering the hybrid rule, the global superset, fail-closed host policies, the AC 16 picker consequence, bypass writes (query-builder, `upsert`, `insert()`), the morph-map caveat, id reuse, the orphans command on owner deletion, no cascade, and the seven abilities.
    - Boost skill: `owner_type`, hybrid rule, `all_owners`, the facade's `owner:`, the orphans command.
    - None of README, `docs/policies.md` or the Boost skill still says "Cortex records have no owner".
    - `standards-feedback.md` logs `cortex/atrium-screens`.
  - `CHANGELOG.md`: the `v3.1.0` release (2026-12-11), with Added, Changed and Upgrade notes.
    - Changed covers: the Atrium SDK at v3.1.1; the redirect-domain 404 that becomes 422, and the 255 → 64/128 maximums; the `*Owned` abilities host policies must implement; the `{agent}` parameter as a string; list ordering by `slug`, then `owner_key`; owner-aware cache keys; `openapi.json` at 3.1.0.
    - Upgrade notes cover: migrate then deploy; a cold cache once; no old processes once owned agents exist; the MySQL `DYNAMIC`/`COMPRESSED` row-format requirement for the 2,040-byte utf8mb4 index; the rollback losing ownership; host policies; owner deletion.
  - `UPGRADE.md`: a new "Upgrading to 3.1 from 3.0" guide.
  - `README.md`:
    - the Authorization text no longer says records have no owner;
    - the Permissions table has owner-scope notes, plus a note that a global grant (the default `member` role's `cortex.virtual-agents.view`) reaches every owner's agents;
    - the API table, settings summary (`can_list_all_owners`) and search/runnable items mention the owner pair;
    - the OpenAPI version is `3.1.0`;
    - new sections "Owned virtual agents" and "Upgrading to 3.1";
    - the Auditing section has the owner context and label, and the history rule for gone or orphaned agents.
  - `docs/policies.md`: the intro is corrected, the history rule updated, and a new "Owned virtual agents" section added: a per-operation ability table, owner input statuses, listing across owners, the picker consequence, the owner key and bypass writes, the morph map, owner deletion and the orphans command. "Replacing a policy" notes the `*Owned` counterparts.
  - `resources/boost/skills/cortex-development/SKILL.md`: the hybrid rule and the owner-aware abilities, owned-agent API use, the facade `owner:` example, and `can_list_all_owners` in the settings summary shape.
  - `docs/agent/standards-feedback.md`: a row for the missing `cortex/atrium-screens` standard, checked instead against the redirect-domains screen and `nuxt-ui-guard.test.ts`.
- Tests:
  - Pint passes on `tests/Feature/DocsTest.php`.
  - `tests/Feature/DocsTest.php` was run alone in the worktree: 305 passed, 982 assertions.
  - The full suite (7.3) is left to the gate as instructed. 7.3 is ticked so the gate's run covers it.
- Deviations:
  - The heading is `## [v3.1.0](…compare/v3.0.2...v3.1.0) - 2026-12-11`, not a bare `## v3.1.0`. Every release in `CHANGELOG.md` uses the bracketed, linked form, and the existing `changelogRelease()` helper parses it. The test asserts that form.
  - Not touched (outside the file list): `docs/events.md` does not yet list `ReassignVirtualAgentsAction` and its `VirtualAgentsReassigning/ReassignedActionEvent` pair. No test or AC requires it.

## Rework round 1

Fixes the gate's blocker: 13 failing Pest tests. `composer test` now passes: phpstan, pint, and Pest with 1343 tests and 5428 assertions.

- Files:
  - `src/Domains/VirtualAgent/Models/VirtualAgentModel.php`: `getRouteKeyName()` returns `slug`.
    - The model never declared it. Before this release the route's `{agent:slug}` binding supplied the field.
    - Without it, `route(..., $agent)` built `/virtual-agents/{ulid}`. The Design section requires that this "stays `slug`".
  - `tests/TestCase.php`: on the suite's in-memory SQLite, `tearDown()` drops Testbench's cached migrators. Testbench's teardown rollback re-ran every `down()`, and the owner migration's `down()` throws `DuplicateVirtualAgentSlugException` while two owners share a slug (AC 1). That broke every test that leaves such rows behind (OwnerMigrationTest, OwnedVirtualAgentModelTest). The in-memory database is discarded with its connection anyway.
  - `tests/Feature/OwnerLayerTest.php`:
    - "missing vs unauthorized" compares the bodies with `app.debug` off. With debug on, each 403 carried its own stack trace, which differed only by the calling line.
    - "once per request" turns off `cortex.audit.enabled`. The second `organizations` query was Keen's audit snapshot (`AuditRecorder::starting()` calls `fresh()` on the creating event's subject), not the owner layer.
    - "another model type" names `VirtualAgentModel` by a morph alias. Its 67-character class name is over the 64-character `owner_type` limit (D-023).
  - `tests/Feature/RedirectDomainsTest.php`, `tests/Feature/OwnedRedirectDomainPolicyTest.php`: owners are the workbench `Organization` (`OwnerPolicyFixture` is registered as its policy), not `VirtualAgentModel`, whose class name is over the 64-character limit.
  - `tests/Feature/OwnedVirtualAgentsParityTest.php`, `tests/Feature/OwnedVirtualAgentRoutesEnumerationTest.php`:
    - update, run and versions.store passed the slug to the `$route` closure as a string. They now pass `['agent' => $slug]`.
    - The enumeration test reads a 204 (delete) as no payload.
- Tests: `composer test` passes, and `composer test:unit` gives 1343 passed.
- Deviations:
  - `tests/TestCase.php` and the model are outside the finding's file list, as described above.
  - Left in place: the `afterEach` hooks in nine owned-agent test files still rename shared slugs "because the suite rolls back". They are now unnecessary but harmless.
