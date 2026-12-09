VERDICT: PASS

# Gate, round 2

- `composer test`: passed (PHPStan 0 errors, Pint passed, type coverage 100%, Pest 998 passed / 3624 assertions).
- `composer lint:check`: passed.
- `composer exec ringside check`: passed.

## Criteria

1. tests/Feature/ComposerTest.php (requires Keen and Keystone and no other suite package; builds on Keystone 3, Keen 3 and laravel/ai; keeps Keen out of require-dev; aliases main as the 3.0 branch); tests/TestCase.php boots Keen.
2. tests/Arch/NoLegacyReferencesTest.php (names nothing Keystone v3 removed); tests/ArchTest.php.
3. KeenInCiTest.php deleted; NoLegacyReferencesTest (skips no test on class_exists(); spots a test skipped on class_exists()); Compat/MorphAliasesTest.php, DeleteMcpInstructionActionTest.php.
4-10. tests/Feature/Integration/PullPackagesTest.php, tests/Feature/ToolRegistryTest.php (instance registration), fixtures under tests/Fixtures/Acme, Beta, Hooked.
11-12. tests/Feature/Integration/IntegrationOverridesTest.php.
13-15, 18 (tool calls). tests/Feature/AgentToolCallsTest.php (with tests/Fixtures/CountingAcmeTool.php, ThrowingAuditTrail.php).
16, 18 (runs). tests/Feature/AgentRunAuditTest.php.
17. tests/Feature/AuditLabelsTest.php (one test per model).
19-21. tests/Feature/HistoryTest.php; CortexAbilitiesTest.php, SuiteConfigTest.php.
22. tests/Feature/Integration/PackageIntegrationTest.php.
23-24, 26-27. tests/Feature/DocsTest.php; config/cortex.php, README.md, UPGRADE.md, CHANGELOG.md.
25. tests/Feature/OpenApiTest.php; openapi.json, client/src/schema.d.ts.
28. `composer test` passed.
