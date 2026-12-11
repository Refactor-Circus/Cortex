# Tasks: Cortex: owned virtual agents

## Group 1: Owner schema, model and shared owner layer
depends on: none
files: database/migrations/2026_12_11_000001_add_owner_to_cortex_virtual_agents.php, src/Domains/VirtualAgent/Models/VirtualAgentModel.php, src/Domains/VirtualAgent/Exceptions/InvalidVirtualAgentOwnerException.php, src/Domains/VirtualAgent/Exceptions/DuplicateVirtualAgentSlugException.php, src/Support/Owners.php, src/Support/Concerns/ResolvesOwner.php, src/Support/Policies/AllowsForOwner.php, src/Support/Policies/Policy.php, src/Http/Request.php, src/Mcp/Request.php, src/Domains/RedirectDomain/Http/Requests/RedirectDomainRequest.php, src/Domains/RedirectDomain/Http/Requests/IndexRedirectDomainsRequest.php, src/Domains/RedirectDomain/Http/Requests/StoreRedirectDomainRequest.php, src/Domains/RedirectDomain/Mcp/Requests/RedirectDomainMcpRequest.php, src/Domains/RedirectDomain/Mcp/Requests/ListRedirectDomainsMcpRequest.php, src/Domains/RedirectDomain/Mcp/Requests/CreateRedirectDomainMcpRequest.php, src/Domains/RedirectDomain/Services/RedirectDomains.php, src/Domains/RedirectDomain/Policies/RedirectDomainPolicy.php, database/factories/VirtualAgentFactory.php, tests/Feature/OwnerMigrationTest.php, tests/Feature/OwnedVirtualAgentModelTest.php, tests/Feature/OwnerLayerTest.php, tests/Feature/RedirectDomainOwnerTest.php, tests/Feature/OwnedRedirectDomainPolicyTest.php, tests/Modes/RenamedTables/OwnedVirtualAgentsRenamedTablesTest.php
criteria: 1, 2, 3, 4

- [x] 1.1 Write tests: migration up/down (pre-seeded rows get `''`, same slug under two owners, `down()` duplicate-slug exception, clean `down()`, re-run safe, RenamedTables); model `owner_key` recompute, half pair and `:` rejected, not fillable, bypass limit; owner layer status table (422 half pair / bad type / over-length 64/128, 403 for missing or inaccessible owner identical to unauthorized, HTTP and MCP); redirect-domain half-named owner now 422; policy helper from a throwaway policy
- [x] 1.2 Write the migration (`owner_type`, `owner_id`, `owner_key` string(255), unique (`owner_key`, `slug`), old index dropped by columns if present) and the model's `owner()`, `scopeOwnedBy()` and `saving` hook
- [x] 1.3 Build `Support\Owners` (alias or class name, D-022), `ResolvesOwner` (`ownerRules()` with 64/128 maximums, memoized `owner()`, syntax → authorization → existence order) and `AllowsForOwner`; move redirect domains onto them
- [ ] 1.4 Run vendor/bin/pest; all green

## Group 2: Owner-aware authorization
depends on: 1
files: src/Domains/VirtualAgent/Policies/VirtualAgentPolicy.php, src/Domains/VirtualAgent/Policies/VirtualAgentVersionPolicy.php, tests/Feature/OwnedVirtualAgentPolicyTest.php, tests/Fixtures/Policies/OwnerUnawareVirtualAgentPolicy.php, tests/Fixtures/Policies/LegacySignatureVirtualAgentPolicy.php, tests/Fixtures/OwnerModel.php
criteria: 13, 14, 15, 17

- [ ] 2.1 Write tests: unowned unchanged; owned hybrid rule for the four combinations plus global superset; guests and orphaned owners refused; `viewAnyOwned`/`createOwned`/`viewOwned`/`runOwned`/`updateOwned`/`deleteOwned`/`publishOwned`; legacy-signature subclass loads; owner-unaware host policy refused for every owned operation; version policy defers
- [ ] 2.2 Implement the `*Owned` abilities on `VirtualAgentPolicy` with `AllowsForOwner`, and the version policy deferral for owned agents
- [ ] 2.3 Run vendor/bin/pest; all green

## Group 3: Virtual agent JSON API and MCP with owners
depends on: 2
files: src/Domains/VirtualAgent/routes.php, src/Domains/VirtualAgent/Http/Requests/*.php, src/Domains/VirtualAgent/Mcp/Requests/*.php, src/Domains/VirtualAgent/Mcp/Tools/*.php, src/Domains/VirtualAgent/Http/Controllers/*.php, src/Domains/VirtualAgent/Data/*.php, src/Domains/VirtualAgent/Actions/CreateVirtualAgentAction.php, src/Domains/VirtualAgent/Actions/UpdateVirtualAgentAction.php, src/Domains/VirtualAgent/Actions/DeleteVirtualAgentAction.php, src/Domains/VirtualAgent/Actions/ShowVirtualAgentAction.php, src/Domains/VirtualAgent/Actions/ListVirtualAgentsAction.php, src/Domains/VirtualAgent/Actions/ListRunnableAgentsAction.php, src/Domains/VirtualAgent/Actions/SearchAgentsAction.php, src/Domains/VirtualAgent/Actions/ShowSettingsSummaryAction.php, src/Domains/VirtualAgent/Actions/RunVirtualAgentAction.php, src/Domains/VirtualAgent/Actions/CreateVirtualAgentVersionAction.php, src/Domains/VirtualAgent/Actions/ListVirtualAgentVersionsAction.php, src/Domains/VirtualAgent/Actions/ShowVirtualAgentVersionAction.php, src/Domains/VirtualAgent/Actions/PublishVirtualAgentVersionAction.php, src/Domains/VirtualAgent/Concerns/ResolvesVirtualAgentReferences.php, src/Domains/VirtualAgent/Concerns/DescribesVirtualAgentPayload.php, src/Domains/VirtualAgent/Support/SubAgentSlugsExist.php, src/Domains/VirtualAgent/Resources/VirtualAgentResource.php, src/Domains/VirtualAgent/Http/Resources/SettingsSummaryResource.php, src/Domains/VirtualAgent/Http/Resources/AgentReferenceResource.php, tests/ArchTest.php, tests/Feature/OwnedVirtualAgentsTest.php, tests/Feature/OwnedVirtualAgentRoutesEnumerationTest.php, tests/Feature/OwnedVirtualAgentsParityTest.php, tests/Feature/OwnedSubAgentsTest.php, tests/Feature/OwnedAuthorizationCountTest.php, tests/Feature/ShowSettingsSummaryActionsTest.php
criteria: 5, 6, 7, 8, 9, 10, 11, 12, 16, 27

- [ ] 3.1 Write tests: owner-scoped create and slug uniqueness; list/search/runnable with and without owner; `all_owners` rule table and stable ordering pagination; router- and `CortexServer::TOOLS`-derived enumeration of slug-taking operations with no-change assertions after refused writes; resource owner fields; owner lookup-only on update; sub-agent rules incl. shadowing and unowned→owned 422; settings summary `can_list_all_owners`; authorization call counts for N=1 and N=25; HTTP/MCP parity matrix; ArchTest rule that each HTTP controller and MCP tool call the same action
- [ ] 3.2 Replace `{agent:slug}` with `{agent}` resolved in the request bases within `owner()`; owner pair on every slug-taking request and tool schema
- [ ] 3.3 Thread the owner through Data, actions, resources, `ResolvesVirtualAgentReferences` and `SubAgentSlugsExist`; add `all_owners` and `can_list_all_owners`
- [ ] 3.4 Run vendor/bin/pest; all green

## Group 4: Runtime, cache and auditing
depends on: 2
files: src/Cortex.php, src/Facades/Cortex.php, src/Domains/VirtualAgent/Services/AgentFactory.php, src/Domains/VirtualAgent/Support/DbAgent.php, src/Support/PublicationCache.php, src/Domains/VirtualAgent/Events/VirtualAgentRanActionEvent.php, src/CortexServiceProvider.php, tests/Feature/RuntimeTest.php, tests/Feature/PublicationCacheTest.php, tests/Feature/AgentRunAuditTest.php, tests/Feature/AuditLabelsTest.php, tests/Feature/HistoryTest.php, tests/Arch/PublicationCacheKeyTest.php
criteria: 18, 19, 20

- [ ] 4.1 Write tests: facade `owner:` resolution and default unowned; two owners sharing a slug never share a cached prompt; invalidation on publish and delete through one key builder (arch test); run-time sub-agent resolution owner-first then unowned; `owner_type`/`owner_id` in `virtual_agent.ran` and model-saved audit context; label `{slug} ({owner_type}:{owner_id})`; per-agent history needs `view` (member, stranger, admin, two owners sharing a slug, pre-3.1.0 and deleted entries need `cortex.audit.view`)
- [ ] 4.2 Implement the owner-aware key builder, `AgentFactory`/`DbAgent` owner resolution, facade argument, audit context, label and history rule (Keen's existing hooks only; stop and raise a decision if they cannot do it)
- [ ] 4.3 Run vendor/bin/pest; all green

## Group 5: Orphans command
depends on: 3, 4
files: src/Domains/VirtualAgent/Console/OrphanedVirtualAgentsCommand.php, src/Domains/VirtualAgent/Actions/ReassignVirtualAgentsAction.php, src/Domains/VirtualAgent/Data/ReassignVirtualAgentsData.php, src/Domains/VirtualAgent/Events/VirtualAgentsReassigningActionEvent.php, src/Domains/VirtualAgent/Events/VirtualAgentsReassignedActionEvent.php, src/Domains/VirtualAgent/Exceptions/VirtualAgentReassignmentException.php, src/Domains/VirtualAgent/VirtualAgentServiceProvider.php, tests/Feature/OrphanedVirtualAgentsCommandTest.php
criteria: 21

- [ ] 5.1 Write tests: list, unmapped listed separately, `--delete`, `--include-unmapped`, reassign, clash/reference (both directions)/shadowing failures change nothing, cache keys invalidated, target owner missing, answering no, both usage errors (D-024), exit codes, chunked query count
- [ ] 5.2 Implement the command (registered behind `runningInConsole()`) and the reassign action with its Data and events
- [ ] 5.3 Run vendor/bin/pest; all green

## Group 6: OpenAPI, client and Atrium module
depends on: 3, 4, 5
files: openapi.json, client/src/schema.d.ts, workbench/app/Providers/WorkbenchServiceProvider.php, atrium/package.json, atrium/pnpm-lock.yaml, atrium/src/pages/virtual-agents/index.vue, atrium/src/pages/virtual-agents/[slug].vue, atrium/src/pages/run.vue, atrium/src/components/cortex.ts, atrium/src/components/CortexAgentForm.vue, atrium/src/components/CortexVersions.vue, atrium/src/components/CortexOwnerCell.vue, atrium/src/components/CortexOwnerFilter.vue, atrium/src/atrium.ts, atrium/src/locales/*, atrium/test/virtual-agents.test.ts, atrium/test/virtual-agent.test.ts, atrium/test/search.test.ts, atrium/test/run.test.ts, atrium/test/atrium-pin.test.ts, dist/atrium/*, tests/Feature/OpenApiTest.php
criteria: 22, 23, 24, 25

- [ ] 6.1 Write tests: vitest cases for the owner column text, filter requests (default, `all_owners=true`, specific pair), detail-page calls carrying the pair, client-side invalid pair sends nothing, server rejection error state, search and picker requests and owner label; pin test asserting the full v3.1.1 hash
- [ ] 6.2 Regenerate `openapi.json` (`info.version` 3.1.0, workbench pin) and `client/src/schema.d.ts` with `composer client:generate`
- [ ] 6.3 Bump the Atrium SDK pin to v3.1.1, adapt the module to the SDK changes, build the owner column, filter, detail and search/picker changes with Nuxt UI only
- [ ] 6.4 `pnpm -C atrium install`, `typecheck`, `test`, `build`; commit `dist/atrium` (`build.json` `shared_api` 2.0)
- [ ] 6.5 Run vendor/bin/pest; all green

## Group 7: Docs and release
depends on: 6
files: CHANGELOG.md, README.md, UPGRADE.md, docs/policies.md, resources/boost/skills/cortex-development/SKILL.md, docs/agent/standards-feedback.md, tests/Feature/DocsTest.php
criteria: 26

- [ ] 7.1 Write docs-promise tests for the required strings and the `## v3.1.0` heading
- [ ] 7.2 Write the v3.1.0 CHANGELOG (Added/Changed incl. redirect 422 and length limits, `*Owned` abilities, `{agent}` parameter type), upgrade notes, `docs/policies.md` (hybrid rule, bypass writes, id reuse, orphans command), README and Boost skill; log the missing `cortex/atrium-screens` standard in `standards-feedback.md`
- [ ] 7.3 Run composer test; all green
