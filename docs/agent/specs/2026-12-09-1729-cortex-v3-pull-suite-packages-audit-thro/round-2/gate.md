VERDICT: PASS

# Gate, round 2

- `composer test`: passed (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 1036 passed / 3788 assertions).
- `composer lint:check`: passed.
- `composer exec ringside check`: "ringside: check passed."

## Acceptance criteria

| # | Proof |
| --- | --- |
| 1 | tests/Feature/ComposerTest.php ("requires Keen and Keystone and no other suite package", "builds on Keystone 3, Keen 3 and laravel/ai", "keeps Keen out of require-dev", "aliases main as the 3.0 branch"); tests/TestCase.php |
| 2 | tests/Arch/NoLegacyReferencesTest.php, tests/ArchTest.php |
| 3 | KeenInCiTest.php deleted; tests/Arch/NoLegacyReferencesTest.php; Compat/MorphAliasesTest.php, DeleteMcpInstructionActionTest.php |
| 4-8, 10 | tests/Feature/Integration/PullPackagesTest.php; tests/Feature/ToolRegistryTest.php |
| 9 | tests/Feature/Integration/PullPackagesTest.php, PackageIntegrationTest.php |
| 11-12 | tests/Feature/Integration/IntegrationOverridesTest.php; ToolBaseTest |
| 13-14 | tests/Feature/AgentToolCallsTest.php (fixtures CountingAcmeTool, GatedAcmeTool, ProbeAcmeTool) |
| 15, 18 | tests/Feature/AgentToolCallsTest.php (ThrowingAuditTrail fixture) |
| 16 | tests/Feature/AgentRunAuditTest.php ("makes both run events Keen Auditable" and run-entry cases) |
| 17 | tests/Feature/AuditLabelsTest.php (one test per model) |
| 19-21 | tests/Feature/HistoryTest.php; CortexAbilitiesTest.php; SuiteConfigTest.php |
| 22 | tests/Feature/Integration/PackageIntegrationTest.php |
| 23-24, 26-27 | tests/Feature/DocsTest.php; SuiteConfigTest.php |
| 25 | tests/Feature/OpenApiTest.php; openapi.json, client/src/schema.d.ts |
| 28 | `composer test` passed |
| 34 | tests/Feature/Integration/NamespacedToolsTest.php |
