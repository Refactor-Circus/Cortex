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
