# Tasks: Cortex: virtual MCP servers

Owned-record rules follow `docs/agent/standards/cortex/owned-records.md` (from NEX-11's post-mortem): fixtures use a short owner type (workbench `Organization` or a morph alias), never a model class over 64 characters. Every group lists every file it changes, shared ones included; a fix needed in another group's file is reported, not made.

## Group 1: Schema, models, policies and abilities
depends on: none
files: database/migrations/2026_12_11_000002_create_cortex_virtual_server_tables.php, src/Domains/VirtualServer/Models/VirtualServerModel.php, src/Domains/VirtualServer/Models/VirtualServerVersionModel.php, src/Domains/VirtualServer/Events/Model/*.php, src/Domains/VirtualServer/Policies/VirtualServerPolicy.php, src/Domains/VirtualServer/Policies/VirtualServerVersionPolicy.php, src/Domains/VirtualServer/VirtualServerServiceProvider.php, src/Domains/VirtualServer/routes.php, src/Domains/DomainServiceProvider.php, src/Support/Tables.php, src/Support/Authorization/CortexAbilities.php, config/cortex.php, database/factories/VirtualServerFactory.php, database/factories/VirtualServerVersionFactory.php, tests/TestCase.php, tests/ArchTest.php, tests/Feature/VirtualServerMigrationTest.php, tests/Feature/VirtualServerModelTest.php, tests/Feature/VirtualServerPolicyTest.php, tests/Feature/CortexAbilitiesTest.php, tests/Fixtures/Policies/OwnerUnawareVirtualServerPolicy.php, tests/Modes/RenamedTables/VirtualServersRenamedTablesTest.php
criteria: 1, 2, 9

- [x] 1.1 Write tests: migration up/down and re-run, unique (owner_key, slug) across two owners, RenamedTables keys; model events for every hook, immutable versions, owner_key recompute; policy matrix (unowned abilities, owned hybrid rule, global superset, guests, owner-unaware host policy refused for every `*Owned`, version policy defers); new abilities listed
- [x] 1.2 Write the migration, models, model events, policies, `Tables` keys, `cortex.tables`/`cortex.policies`/`cortex.mcp.virtual` config with banner, `CortexAbilities` entries, and `VirtualServerServiceProvider` (registered by `DomainServiceProvider`, loading an empty `routes.php`)
- [x] 1.3 Run vendor/bin/pest; all green

## Group 2: Actions, Data, entries and resources
depends on: 1
files: src/Domains/VirtualServer/Actions/*.php, src/Domains/VirtualServer/Data/*.php, src/Domains/VirtualServer/Events/Action/*.php, src/Domains/VirtualServer/Exceptions/DuplicateVirtualServerEntryException.php, src/Domains/VirtualServer/Exceptions/InvalidVirtualServerOwnerException.php, src/Domains/VirtualServer/Concerns/ResolvesOwnedVirtualServer.php, src/Domains/VirtualServer/Resources/VirtualServerResource.php, src/Domains/VirtualServer/Resources/VirtualServerVersionResource.php, src/Domains/VirtualServer/Support/VirtualServerEntries.php, tests/Feature/VirtualServerActionsTest.php, tests/Feature/VirtualServerEntriesTest.php, tests/Feature/VirtualServerResourcesTest.php
criteria: 3, 5, 7, 8

- [x] 2.1 Write tests at the action and resource level (no routes or tools): create/update (`Missing`)/delete/list (`all_owners`)/show and version create (next number after `lockForUpdate()`, two sequential creates give n and n+1) and publish any version of the server; input rules from the Data (registered tools, slugs owner-first then unowned, concrete names, MCP name format, cross-list collision on the later field); an unowned server refusing an owned agent and an owned server refusing another owner's agent; resources' `schema()` and `missing`
- [x] 2.2 Implement the actions with Data and starting/finished events, `VirtualServerEntries`, the owner concern the requests will use, and both resources
- [x] 2.3 Run vendor/bin/pest; all green

## Group 3: Agents as MCP tools and the publication cache key
depends on: 1
files: src/Support/AgentAsMcpTool.php, src/Support/PublicationCache.php, src/Domains/VirtualServer/Exceptions/VirtualServerNotPublishedException.php, resources/lang/en/virtual-servers.php, tests/Feature/AgentAsMcpToolTest.php, tests/Arch/PublicationCacheKeyTest.php
criteria: 12

- [x] 3.1 Write tests: `AgentAsMcpTool` wraps virtual and concrete agents (name, description, prompt schema with `MAX_PROMPT_LENGTH`, at and over the limit), runtime failure and cycle errors become MCP errors; the server key in the `PublicationCache` key builder (arch test keeps passing on every OS); the not-published exception and its translation
- [x] 3.2 Implement `AgentAsMcpTool`, the server key, the exception and `resources/lang/en/virtual-servers.php`
- [x] 3.3 Run vendor/bin/pest; all green

## Group 4: HTTP management API
depends on: 2
files: src/Domains/VirtualServer/routes.php, src/Domains/VirtualServer/Http/Controllers/*.php, src/Domains/VirtualServer/Http/Requests/*.php, tests/Feature/VirtualServersTest.php, tests/Feature/VirtualServerVersionsTest.php, tests/Feature/OwnedVirtualServersTest.php
criteria: 4, 6

- [x] 4.1 Write HTTP tests: CRUD and version routes (lists also empty), 404 for another server's version, owner pair rules 422/403/404 and `all_owners`, guest 401 and signed-in 403
- [x] 4.2 Implement requests (owner via `ResolvesOwner`), controllers and routes, built on group 2's actions and resources
- [x] 4.3 Run vendor/bin/pest; all green

## Group 5: MCP management tools
depends on: 4
files: src/Domains/VirtualServer/Mcp/Requests/*.php, src/Domains/VirtualServer/Mcp/Tools/*.php, src/Mcp/CortexServer.php, tests/Feature/Mcp/OutputSchemaTest.php, tests/Feature/VirtualServersParityTest.php, tests/Feature/VirtualServerToolsTest.php
criteria: 4, 6

- [ ] 5.1 Write tests: the nine tools with `outputSchema()`, owner pair rules (`Unauthorized.` for an inaccessible owner), and HTTP/MCP parity for every route (lists also empty)
- [ ] 5.2 Implement the MCP requests and tools and add them to `CortexServer::TOOLS` (33 → 42)
- [ ] 5.3 Run vendor/bin/pest; all green

## Group 6: Serve route and connect checks
depends on: 2
files: src/Domains/VirtualServer/VirtualServerServiceProvider.php, src/Domains/VirtualServer/Support/VirtualMcpServer.php, tests/Feature/VirtualServerRouteTest.php, tests/Feature/VirtualServerAccessTest.php
criteria: 10, 11

- [x] 6.1 Write tests: route registration for `enabled` false/null/'true'/true and empty middleware (warning), `route` key and `route:cache`; `connect`/`connectOwned` checked on initialize, tools/list and tools/call (revoked access, call without list); identical 404 bodies for unknown, malformed, refused and orphaned-owner servers on all three request types; middleware guest 401
- [x] 6.2 Implement the serve-route registration and `VirtualMcpServer`'s server resolution and connect check (its tools come in group 7)
- [x] 6.3 Run vendor/bin/pest; all green

## Group 7: Serving tools, publication and serve-time rules
depends on: 3, 6
files: src/Domains/VirtualServer/Support/VirtualMcpServer.php, src/Domains/VirtualServer/Services/VirtualServerFactory.php, src/Domains/VirtualServer/VirtualServerServiceProvider.php, tests/Feature/VirtualServerServingTest.php, tests/Feature/VirtualServerCacheTest.php
criteria: 12, 13, 14, 15

- [x] 7.1 Write tests: tools built from registered tools, virtual agents and concrete agents; not-published MCP error; instructions cache (publish, re-publish an older version, update, delete); tools/list hides agents the caller cannot run (one check per agent) and a direct call returns `Unauthorized.`; tool-wins collision and stale entries skipped with `WarningLimiter`
- [x] 7.2 Implement `VirtualServerFactory` and the tools, instructions and cache of `VirtualMcpServer`
- [x] 7.3 Run vendor/bin/pest; all green

## Group 8: Audit and orphans
depends on: 5, 7
files: src/CortexServiceProvider.php, src/Domains/VirtualServer/Events/Action/*.php, src/Domains/VirtualServer/Support/VirtualMcpServer.php, src/Domains/VirtualAgent/Console/OrphanedVirtualAgentsCommand.php, src/Domains/VirtualServer/Actions/ReassignVirtualServersAction.php, src/Domains/VirtualServer/Data/ReassignVirtualServersData.php, tests/Feature/VirtualServerAuditTest.php, tests/Feature/HistoryTest.php, tests/Feature/AuditLabelsTest.php, tests/Feature/OrphanedVirtualAgentsCommandTest.php
criteria: 16, 17

- [ ] 8.1 Write tests: server create/update/delete/publish (incl. re-publish) audited with owner context and labels; per-server history follows `view`, whole history `cortex.audit.view`; agent runs through a server carry the server id; orphans `--servers` list, delete, reassign, usage errors, no change on failure
- [ ] 8.2 Implement `Auditable` events, labels and history rule, the server id in agent-run context, and `--servers` with its reassign action
- [ ] 8.3 Run vendor/bin/pest; all green

## Group 9: OpenAPI, client and Atrium module
depends on: 8
files: openapi.json, client/src/schema.d.ts, workbench/app/Providers/WorkbenchServiceProvider.php, atrium/src/integration.json, atrium/src/atrium.ts, atrium/src/pages/virtual-servers/*.vue, atrium/src/components/CortexServerForm.vue, atrium/src/components/CortexServerVersions.vue, atrium/src/components/cortex.ts, atrium/src/locales/*, atrium/test/virtual-servers.test.ts, atrium/test/virtual-server.test.ts, atrium/test/integration.test.ts, dist/atrium/*, tests/Feature/OpenApiTest.php, tests/Feature/AtriumModuleTest.php
criteria: 18, 19

- [ ] 9.1 Write vitest cases: list and owner filter requests, owner pair on detail calls, `missing` markers, versions and publish; screens declared in integration.json and the screens map
- [ ] 9.2 Regenerate `openapi.json` (`info.version` 3.2.0) and the client with `composer client:generate`
- [ ] 9.3 Build the screens with Nuxt UI only; `pnpm -C atrium install`, `typecheck`, `test`, `build`; commit `dist/atrium`
- [ ] 9.4 Run vendor/bin/pest; all green

## Group 10: Docs and release
depends on: 9
files: CHANGELOG.md, README.md, UPGRADE.md, docs/policies.md, resources/boost/skills/cortex-development/SKILL.md, docs/agent/standards/cortex/domains.md, docs/agent/standards-feedback.md, tests/Feature/DocsTest.php
criteria: 20

- [ ] 10.1 Write docs-promise tests for the `## v3.2.0` heading, config banner lines and new abilities
- [ ] 10.2 Write the CHANGELOG, README (banner: auth middleware, model cost, ULID URL, prompt limit by reference), UPGRADE, `docs/policies.md`, Boost skill and `domains.md`; log D-101 in `standards-feedback.md`
- [ ] 10.3 Run composer test; all green
