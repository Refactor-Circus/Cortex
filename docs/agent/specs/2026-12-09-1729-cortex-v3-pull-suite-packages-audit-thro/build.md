# Build: Cortex v3: pull suite packages, audit through Keen

## Group 1

Build on Keystone v3 and Keen v3, drop the legacy integration (criteria 1, 2, 3, 19, 20, 21).

### Files

- `composer.json`: `require` gets `refactor-circus/keen` `^3.0` and `refactor-circus/keystone` `^3.0`; Keen leaves `require-dev`; `branch-alias.dev-main` is `3.0.x-dev`.
- `composer.local.json` (gitignored, not committed): a copy of `composer.json` with `minimum-stability: dev` and path repositories, listed first, to the Keystone and Keen v3 job worktrees (`3.0.x-dev`). Installed with `COMPOSER=composer.local.json composer update`; `vendor/refactor-circus/{keystone,keen}` are symlinks to those worktrees.
- `phpunit.xml.dist`: `tests/Arch` joins the `Arch` testsuite.
- `src/CortexServiceProvider.php`: `definition()` no longer calls `authorizeHistory()`; `boot()` no longer calls `loadHistoryRoutes()` and registers the same history rule through `Keen::authorizeHistory('cortex', ...)` (private `registerHistoryRule()`); docblock no longer mentions `registerCortex()`.
- `src/Mcp/CortexServer.php`: `ListCortexHistoryTool` removed from `TOOLS` (33 left).
- `src/Mcp/Tools/ListCortexHistoryTool.php`: deleted.
- `tests/TestCase.php`: boots `KeenServiceProvider` and loads Keen's migrations (path from the installed provider class).
- `tests/ArchTest.php`: `RefactorCircus\Cortex` uses neither `RefactorCircus\Keystone\Audit` nor `RefactorCircus\Keystone\Cortex`.
- `tests/Arch/NoLegacyReferencesTest.php` (new): scans `src/`, `config/`, `tests/` (not itself) for the criterion 2 strings and for a test skipped on `class_exists()`, and checks the detector on sample sources.
- `tests/Feature/ComposerTest.php`: Keen and Keystone `^3.0` plus `laravel/ai` in `require`, exactly those two suite packages, no Keen in `require-dev`, branch alias `3.0.x-dev`.
- `tests/Feature/HistoryTest.php`: rewritten for Keen's history (criteria 19-21).
- `tests/Feature/CortexAbilitiesTest.php`, `tests/Feature/SuiteConfigTest.php`: Keen's `Audit\History` replaces Keystone's; new cases for a gone record (`viewAny`) and for `Keen::decidesHistory()` / `Keen::allowsHistory()`.
- `tests/Feature/Compat/KeenInCiTest.php`: deleted.
- `tests/Feature/Compat/MorphAliasesTest.php`, `tests/Feature/DeleteMcpInstructionActionTest.php`: Keen cases run unconditionally (no `class_exists()` skip, no per-test Keen boot).
- `tests/Feature/Mcp/OutputSchemaTest.php` (outside the group's list): structured-tool count 30 → 29, because the history tool is gone.
- `docs/agent/standards-feedback.md`: row for Keen in `require` and no `class_exists()` guards (`architecture/dependencies`, shaping D6).

### Tests

- The group's files (`tests/Arch`, `ArchTest`, `HistoryTest`, `CortexAbilitiesTest`, `SuiteConfigTest`, `ComposerTest`, `MorphAliasesTest`, `DeleteMcpInstructionActionTest`, `OutputSchemaTest`): 125 passed.
- `composer lint:check`: passed. `composer analyse`: passed (0 errors).
- `composer test:unit`: 787 of 790 passed. The 3 failures belong to later groups:
  - `ServerBaseTest` "serves the published override in the server context" and `ToolBaseTest` "applies overrides to the package management tools": Keystone v3 dropped the `CortexIntegration` lookup in `Mcp\Server`/`Mcp\Tool`, so Cortex's own instruction and description overrides come back with group 2's `McpHooks` callbacks (criteria 11, 12).
  - `OpenApiTest` "matches a fresh export of the workbench": `openapi.json` is regenerated in group 4 (criterion 25). The fresh export also degrades several collection responses to "Array of items" and drops the `AgentReferenceResource`, `McpServerResource` and `ToolResource` schemas; group 4 should check why before it commits the regenerated file.

### Deviations

- Touched `tests/Feature/Mcp/OutputSchemaTest.php`, which is not in the group's file list, to update a count that removing the history tool changed.
- `HistoryTest` checks the provider source with regexes (`/loadHistoryRoutes\s*\(/`, `/->\s*authorizeHistory\s*\(/`), so the test file does not itself contain the strings the legacy scan forbids.
- Task 1.7 is not ticked: the suite is not fully green until groups 2 and 4 land.
