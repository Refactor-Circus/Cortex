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

## Group 2

Pull suite packages and serve their overrides (criteria 4-12, 22).

### Files

- `src/Domains/Integration/IntegrationServiceProvider.php` (new): binds the `PackageIntegrations` singleton; `boot()` adds every package through `PackageRegistry::each()`, then registers the `McpHooks` instructions and description callbacks through the non-throwing `find()`.
- `src/Domains/Integration/Support/PackageIntegration.php` (new, `final readonly`): `active()`, `serverName()`, `tags()`, `tools()`, `instructions()`, `description()` from `{key}.cortex.*`, without `class_exists()`. A tool is "owned" when it is on the package's server (declared `TOOLS` plus `McpHooks::toolsFor()`, unfiltered); `description()` is null for an unowned tool and for one whose name another registration won in `ToolRegistry`. A hook or tool that throws while being named is reported and left out.
- `src/Domains/Integration/Services/PackageIntegrations.php` (new): `add()` (idempotent per key), `for()` (throws), `find()` (`@internal`), `all()` (active, in registration order), `skipped()`; `@internal` `registerServers()` / `registerTools()` (called by the registries' loaders), `lost()` and `toolName()` (memoized per class). A skip is recorded once per registry instance and logged once with `Log::warning` (context `kind`, `name`, `package`). Cortex's own key is never pulled: its server is built in and `tools()` is `[]`.
- `src/Domains/Integration/Exceptions/PackageNotFoundException.php` (new, 404): thrown by `for()` for an unknown key.
- `src/Domains/DomainServiceProvider.php`: registers `IntegrationServiceProvider`.
- `src/Domains/ConcreteServer/Services/McpServerRegistry.php`: every read (`has`, `get`, `nameFor`, `names`, `all`, ...) loads the built-in server and config once, then pulls packages not yet pulled into this instance; `register()` loads config only, so a runtime name registered before the first read wins and the package's is reported as skipped.
- `src/Domains/Tool/Services/ToolRegistry.php`: same loader shape; the pull runs on every read, so tools hooked on after resolution are registered (criterion 10). `register(string $name, string|Tool|McpTool $tool, array $tags = [])` keeps instances as given; `get()` returns an AI instance as given and wraps an MCP instance in `McpServerTool`; `summaries()`/`all()`/namespace tags use the instance's class.
- `src/Cortex.php`, `src/Facades/Cortex.php`: `packages(): PackageIntegrations` and its `@method` line.
- Fixtures: `tests/Fixtures/Acme/` (`AcmeServiceProvider`, `AcmeServer` with `ProbeAcmeTool`/`ProbeAcmeRequest`, `EchoAcmeTool`, `GatedAcmeTool` checking `acme.gated.use` through Keystone's `Authorizer`), `tests/Fixtures/Beta/` (`BetaServer` with its own `EchoAcmeTool`), `tests/Fixtures/Hooked/HookedAcmeTool.php` (name settable per instance).
- Tests: `tests/Feature/Integration/{PullPackagesTest,PackageIntegrationTest,IntegrationOverridesTest}.php` (new), `tests/Feature/ToolRegistryTest.php` (instance registration).
- `tests/TestCase.php` (outside the group's list): sets `keen.cortex.enabled` false, see Deviations.

### Tests

- `composer test:unit`: 849 of 850 passed. The one failure is `OpenApiTest` "matches a fresh export of the workbench", left for group 4 (D-013). `ServerBaseTest` and `ToolBaseTest` pass again.
- `composer analyse`: passed (0 errors). `composer lint:check`: passed. `composer test:types`: 100%.

### Deviations

- `tests/TestCase.php` is not in the group's list. Keen defines a server (`KeenServer`), so Cortex now pulls Keen's four audit tools into every test's `ToolRegistry` and Keen's server into `McpServerRegistry`, which broke existing exact-list assertions (`ToolRegistryTest`, `PerformanceTest` and others). The base test case turns Keen's pull off with `keen.cortex.enabled = false`; the integration tests use the `acme`/`beta` fixtures and also set `keen.history.mcp` false where they count Acme's own tools.
- Task 2.2 suggested "a `CortexException` factory for an unknown package". `CortexException` is abstract and cannot build itself, so `for()` throws a new `Domains\Integration\Exceptions\PackageNotFoundException` (a `CortexException`, same pattern as `ToolNotFoundException::forName()`). `src/Exceptions/CortexException.php` is unchanged.
- `add()` does not register directly: when a registry has already been pulled into, `add()` triggers a read on it, and the read does the registration. The result is the same as the Design text (a package added after resolution is registered), and the skip logic lives in one place.
- Known limitation, not covered by this group: `ServerToolResolver::registeredTool()` (ConcreteServer) rebuilds a registered tool from its class. A concrete server's tool override that names an instance-registered tool whose constructor needs arguments (Keen's `ListHistoryTool`) reports that entry as failed and skips it.
