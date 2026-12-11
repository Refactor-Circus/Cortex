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
