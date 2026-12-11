VERDICT: CHANGES

## Gate results

- `composer test`: FAILED at the phpstan step (`@analyse`), so Pest did not run. 7 errors:
  - `CreateVirtualServerAction.php` lines 44 and 45: `array_values` on a list has no effect.
  - `VirtualServerResource.php` lines 67 and 69: same.
  - `VirtualServerEntries.php` line 211: same.
  - `VirtualServerEntryRule.php` lines 185 and 186: unnecessary nullsafe `?->tools` and `?->concrete_agents` on the left of `??`.
- `composer lint:check`: passed (pint).
- `composer exec ringside check`: FAILED. Generated files are stale or missing; `vendor/bin/ringside sync` is needed.

## Acceptance criteria

Not proven. Pest did not run, so none of the criteria has a passing test. Test files exist for the areas below.

- AC 1: `tests/Feature/VirtualServerMigrationTest.php`, `tests/Modes/RenamedTables/VirtualServersRenamedTablesTest.php`
- AC 2: `tests/Feature/VirtualServerModelTest.php`
- AC 3: `tests/Feature/VirtualServerActionsTest.php`, `tests/Feature/VirtualServerVersionsTest.php`
- AC 4: `tests/Feature/VirtualServersParityTest.php`
- AC 5 to 7: `tests/Feature/VirtualServersTest.php`, `tests/Feature/OwnedVirtualServersTest.php`, `tests/Feature/VirtualServerEntriesTest.php`
- AC 8: `tests/Feature/VirtualServerResourcesTest.php`
- AC 9: `tests/Feature/VirtualServerPolicyTest.php`, `tests/Feature/CortexAbilitiesTest.php`
- AC 10: `tests/Feature/VirtualServerRouteTest.php`
- AC 11 to 15: `tests/Feature/VirtualServerAccessTest.php`, `tests/Feature/VirtualServerServingTest.php`, `tests/Feature/VirtualServerCacheTest.php`, `tests/Feature/AgentAsMcpToolTest.php`
- AC 16: `tests/Feature/VirtualServerAuditTest.php`
- AC 17: `tests/Feature/OrphanedVirtualAgentsCommandTest.php`
- AC 18: `atrium/test/virtual-server.test.ts`, `atrium/test/virtual-servers.test.ts`
- AC 19: `tests/Feature/OpenApiTest.php`
- AC 20: `tests/Feature/DocsTest.php`

## Required changes

1. Fix the 7 phpstan errors.
2. Run `vendor/bin/ringside sync` and commit the generated files.
3. Re-run the gate.
