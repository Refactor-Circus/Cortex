# Tasks: Cortex: virtual MCP servers

Owned-record rules follow `docs/agent/standards/cortex/owned-records.md` (from NEX-11's post-mortem): fixtures use a short owner type (workbench `Organization` or a morph alias), never a model class over 64 characters. Every group lists every file it changes, shared ones included; a fix needed in another group's file is reported, not made.

## Group 1: Schema, models, policies and abilities
depends on: none
files: database/migrations/2026_12_11_000002_create_cortex_virtual_server_tables.php, src/Domains/VirtualServer/Models/VirtualServerModel.php, src/Domains/VirtualServer/Models/VirtualServerVersionModel.php, src/Domains/VirtualServer/Events/Model/*.php, src/Domains/VirtualServer/Policies/VirtualServerPolicy.php, src/Domains/VirtualServer/Policies/VirtualServerVersionPolicy.php, src/Domains/VirtualServer/VirtualServerServiceProvider.php, src/Domains/VirtualServer/routes.php, src/Domains/DomainServiceProvider.php, src/Support/Tables.php, src/Support/Authorization/CortexAbilities.php, config/cortex.php, database/factories/VirtualServerFactory.php, database/factories/VirtualServerVersionFactory.php, tests/TestCase.php, tests/ArchTest.php, tests/Feature/VirtualServerMigrationTest.php, tests/Feature/VirtualServerModelTest.php, tests/Feature/VirtualServerPolicyTest.php, tests/Feature/CortexAbilitiesTest.php, tests/Fixtures/Policies/OwnerUnawareVirtualServerPolicy.php, tests/Modes/RenamedTables/VirtualServersRenamedTablesTest.php
criteria: 1, 2, 9

- [ ] 1.1 Write tests: migration up/down and re-run, unique (owner_key, slug) across two owners, RenamedTables keys; model events for every hook, immutable versions, owner_key recompute; policy matrix (unowned abilities, owned hybrid rule, global superset, guests, owner-unaware host policy refused for every `*Owned`, version policy defers); new abilities listed
- [ ] 1.2 Write the migration, models, model events, policies, `Tables` keys, `cortex.tables`/`cortex.policies`/`cortex.mcp.virtual` config with banner, `CortexAbilities` entries, and `VirtualServerServiceProvider` (registered by `DomainServiceProvider`, loading an empty `routes.php`)
- [ ] 1.3 Run vendor/bin/pest; all green

## Group 2: Management API and MCP tools
depends on: 1
files: src/Domains/VirtualServer/routes.php, src/Domains/VirtualServer/Actions/*.php, src/Domains/VirtualServer/Data/*.php, src/Domains/VirtualServer/Events/Action/*.php, src/Domains/VirtualServer/Exceptions/DuplicateVirtualServerEntryException.php, src/Domains/VirtualServer/Http/Controllers/*.php, src/Domains/VirtualServer/Http/Requests/*.php, src/Domains/VirtualServer/Mcp/Requests/*.php, src/Domains/VirtualServer/Mcp/Tools/*.php, src/Domains/VirtualServer/Concerns/ResolvesOwnedVirtualServer.php, src/Domains/VirtualServer/Resources/VirtualServerResource.php, src/Domains/VirtualServer/Resources/VirtualServerVersionResource.php, src/Domains/VirtualServer/Support/VirtualServerEntries.php, src/Mcp/CortexServer.php, tests/Feature/Mcp/OutputSchemaTest.php, tests/Feature/VirtualServersTest.php, tests/Feature/VirtualServerVersionsTest.php, tests/Feature/VirtualServersParityTest.php, tests/Feature/OwnedVirtualServersTest.php, tests/Feature/VirtualServerEntriesTest.php
criteria: 3, 4, 5, 6, 7, 8

- [ ] 2.1 Write tests: CRUD and version flow over HTTP and MCP with parity (lists also empty); next version number and retry; publish any version of the server, 404 for another server's version; input rules (registered tools, slugs owner-first then unowned, concrete names, MCP name format, cross-list collision 422 on the later field); owner pair rules 422/403/404 and `all_owners`; unowned server refusing an owned agent and owned server refusing another owner's agent; resources with `schema()` and `missing`
- [ ] 2.2 Implement actions with Data and starting/finished events, requests (owner via `ResolvesOwner`), controllers, routes, resources and the nine MCP tools; add them to `CortexServer::TOOLS` (33 → 42)
- [ ] 2.3 Run vendor/bin/pest; all green

## Group 3: Serving virtual servers over MCP
depends on: 1
files: src/Domains/VirtualServer/VirtualServerServiceProvider.php, src/Domains/VirtualServer/Support/VirtualMcpServer.php, src/Domains/VirtualServer/Services/VirtualServerFactory.php, src/Domains/VirtualServer/Exceptions/VirtualServerNotPublishedException.php, src/Support/AgentAsMcpTool.php, src/Support/PublicationCache.php, resources/lang/en/virtual-servers.php, tests/Feature/VirtualServerRouteTest.php, tests/Feature/VirtualServerServingTest.php, tests/Feature/AgentAsMcpToolTest.php, tests/Feature/VirtualServerCacheTest.php, tests/Arch/PublicationCacheKeyTest.php
criteria: 10, 11, 12, 13, 14, 15

- [ ] 3.1 Write tests: route registration for `enabled` false/null/'true'/true and empty middleware (warning), `route` key and `route:cache`; connect checked on initialize, tools/list and tools/call (revoked access, call without list); identical 404 bodies for unknown, malformed, refused and orphaned-owner servers on all three request types, middleware guest 401; tools built from tools/virtual/concrete agents; prompt schema with `MAX_PROMPT_LENGTH` (at and over the limit); not-published message; instructions cache (publish, re-publish older version, update, delete); tools/list hides agents the caller cannot run and a direct call returns `Unauthorized.`; runtime failure and cycle errors; tool-wins collision and stale entries with `WarningLimiter`. Build test rows directly (the factory is group 2's; use models from group 1)
- [ ] 3.2 Implement `VirtualMcpServer`, `VirtualServerFactory`, `AgentAsMcpTool`, the not-published exception and message, the server key in the `PublicationCache` key builder, and the serve-route registration in `VirtualServerServiceProvider`
- [ ] 3.3 Run vendor/bin/pest; all green

## Group 4: Audit and orphans
depends on: 2, 3
files: src/CortexServiceProvider.php, src/Domains/VirtualServer/Events/Action/*.php, src/Domains/VirtualServer/Support/VirtualMcpServer.php, src/Domains/VirtualAgent/Console/OrphanedVirtualAgentsCommand.php, src/Domains/VirtualServer/Actions/ReassignVirtualServersAction.php, src/Domains/VirtualServer/Data/ReassignVirtualServersData.php, tests/Feature/VirtualServerAuditTest.php, tests/Feature/HistoryTest.php, tests/Feature/AuditLabelsTest.php, tests/Feature/OrphanedVirtualAgentsCommandTest.php
criteria: 16, 17

- [ ] 4.1 Write tests: server create/update/delete/publish (incl. re-publish) audited with owner context and labels; per-server history follows `view`, whole history `cortex.audit.view`; agent runs through a server carry the server id; orphans `--servers` list, delete, reassign, usage errors, no change on failure
- [ ] 4.2 Implement `Auditable` events, labels and history rule, the server id in agent-run context, and `--servers` with its reassign action
- [ ] 4.3 Run vendor/bin/pest; all green

## Group 5: OpenAPI, client and Atrium module
depends on: 2, 3, 4
files: openapi.json, client/src/schema.d.ts, workbench/app/Providers/WorkbenchServiceProvider.php, atrium/src/integration.json, atrium/src/atrium.ts, atrium/src/pages/virtual-servers/*.vue, atrium/src/components/CortexServerForm.vue, atrium/src/components/CortexServerVersions.vue, atrium/src/components/cortex.ts, atrium/src/locales/*, atrium/test/virtual-servers.test.ts, atrium/test/virtual-server.test.ts, atrium/test/integration.test.ts, dist/atrium/*, tests/Feature/OpenApiTest.php, tests/Feature/AtriumModuleTest.php
criteria: 18, 19

- [ ] 5.1 Write vitest cases: list and owner filter requests, owner pair on detail calls, `missing` markers, versions and publish; screens declared in integration.json and the screens map
- [ ] 5.2 Regenerate `openapi.json` (`info.version` 3.2.0) and the client with `composer client:generate`
- [ ] 5.3 Build the screens with Nuxt UI only; `pnpm -C atrium install`, `typecheck`, `test`, `build`; commit `dist/atrium`
- [ ] 5.4 Run vendor/bin/pest; all green

## Group 6: Docs and release
depends on: 5
files: CHANGELOG.md, README.md, UPGRADE.md, docs/policies.md, resources/boost/skills/cortex-development/SKILL.md, docs/agent/standards/cortex/domains.md, docs/agent/standards-feedback.md, tests/Feature/DocsTest.php
criteria: 20

- [ ] 6.1 Write docs-promise tests for the `## v3.2.0` heading, config banner lines and new abilities
- [ ] 6.2 Write the CHANGELOG, README (banner: auth middleware, model cost, ULID URL, prompt limit by reference), UPGRADE, `docs/policies.md`, Boost skill and `domains.md`; log D-101 in `standards-feedback.md`
- [ ] 6.3 Run composer test; all green
