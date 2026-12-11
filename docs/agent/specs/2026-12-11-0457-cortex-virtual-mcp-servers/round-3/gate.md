VERDICT: PASS

Gate (round 3):
- `composer test`: phpstan passed (0 errors), pint passed, pest passed (1985 tests, 8565 assertions).
- `composer lint:check`: pint passed.
- `composer exec ringside check`: check passed.

Acceptance criteria to tests:
1. tests/Feature/VirtualServerMigrationTest.php, tests/Modes/RenamedTables/VirtualServersRenamedTablesTest.php
2. tests/Feature/VirtualServerModelTest.php, tests/Feature/EventsTest.php
3. tests/Feature/VirtualServerActionsTest.php, tests/Feature/VirtualServerVersionsTest.php
4. tests/Feature/VirtualServersParityTest.php, tests/Feature/Mcp/OutputSchemaTest.php
5. tests/Feature/VirtualServerEntriesTest.php, tests/Feature/VirtualServersTest.php
6. tests/Feature/OwnedVirtualServersTest.php
7. tests/Feature/OwnedVirtualServersTest.php
8. tests/Feature/VirtualServerResourcesTest.php
9. tests/Feature/VirtualServerPolicyTest.php, tests/Feature/CortexAbilitiesTest.php, tests/Feature/SuiteConfigTest.php
10. tests/Feature/VirtualServerRouteTest.php
11. tests/Feature/VirtualServerAccessTest.php
12. tests/Feature/VirtualServerServingTest.php, tests/Feature/AgentAsMcpToolTest.php
13. tests/Feature/VirtualServerCacheTest.php, tests/Feature/VirtualServerServingTest.php
14. tests/Feature/VirtualServerToolsTest.php, tests/Feature/AgentAsMcpToolTest.php
15. tests/Feature/VirtualServerServingTest.php
16. tests/Feature/VirtualServerAuditTest.php, tests/Feature/AuditLabelsTest.php, tests/Feature/HistoryTest.php
17. tests/Feature/OrphanedVirtualAgentsCommandTest.php
18. atrium/test/virtual-servers.test.ts, atrium/test/virtual-server.test.ts, atrium/test/integration.test.ts; dist/atrium rebuilt
19. tests/Feature/OpenApiTest.php
20. tests/Feature/DocsTest.php; CHANGELOG/README/UPGRADE/docs changed (review-only items)
