VERDICT: CHANGES

# Gate, round 2

- `composer test`: passed (phpstan 0 errors, pint passed, pest passed).
- `composer lint:check`: passed.
- `composer exec ringside check`: FAILED (exit 1): "Generated files are stale or missing. Run: vendor/bin/ringside sync".

## Blocker

1. Ringside generated files are stale or missing. Run `composer exec ringside sync` in the worktree and commit the result.

## Acceptance criteria

1. tests/Feature/VirtualServerMigrationTest.php, tests/Modes/RenamedTables/VirtualServersRenamedTablesTest.php
2. tests/Feature/VirtualServerModelTest.php, tests/Feature/EventsTest.php
3. tests/Feature/VirtualServerActionsTest.php, tests/Feature/VirtualServerVersionsTest.php
4. tests/Feature/VirtualServersParityTest.php, tests/Feature/Mcp/OutputSchemaTest.php
5. tests/Feature/VirtualServerEntriesTest.php, tests/Feature/VirtualServersTest.php
6. tests/Feature/OwnedVirtualServersTest.php
7. tests/Feature/OwnedVirtualServersTest.php
8. tests/Feature/VirtualServerResourcesTest.php, atrium/test/virtual-server.test.ts
9. tests/Feature/VirtualServerPolicyTest.php, tests/Feature/CortexAbilitiesTest.php, tests/Fixtures/Policies/OwnerUnawareVirtualServerPolicy.php
10. tests/Feature/VirtualServerRouteTest.php
11. tests/Feature/VirtualServerAccessTest.php
12. tests/Feature/AgentAsMcpToolTest.php, tests/Feature/VirtualServerServingTest.php
13. tests/Feature/VirtualServerCacheTest.php
14. tests/Feature/VirtualServerToolsTest.php, tests/Feature/VirtualServerServingTest.php
15. tests/Feature/VirtualServerServingTest.php
16. tests/Feature/VirtualServerAuditTest.php, tests/Feature/AuditLabelsTest.php, tests/Feature/HistoryTest.php
17. tests/Feature/OrphanedVirtualAgentsCommandTest.php
18. atrium/test/virtual-servers.test.ts, atrium/test/virtual-server.test.ts, atrium/test/integration.test.ts
19. tests/Feature/OpenApiTest.php
20. tests/Feature/DocsTest.php
