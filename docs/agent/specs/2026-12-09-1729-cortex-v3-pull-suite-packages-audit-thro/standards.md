# Standards for Cortex v3: pull suite packages, audit through Keen

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Keen moves to `require` and the `class_exists()` guards go, per the rule's pending rewrite (shaping D6); record the departure from the current text in standards-feedback |
| architecture/domain-modules | vendor/refactor-circus/standards/standards/architecture/domain-modules.md | refactor-circus/standards@dev-main | New `Domains/Integration` domain with its own provider in `DomainServiceProvider::$providers` |
| cortex/domains | docs/agent/standards/cortex/domains.md | local | Cortex's domain list and top-level classes change (Integration added, `ListCortexHistoryTool` and `loadHistoryRoutes()` removed); the file itself is updated |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | `CortexServiceProvider` drops `loadHistoryRoutes()`/`authorizeHistory()`; hooks, Keen rule and audit labels registered from `boot()` |
| architecture/container-bindings | vendor/refactor-circus/standards/standards/architecture/container-bindings.md | refactor-circus/standards@dev-main | `PackageIntegrations` singleton (code state); registries stay singletons and pull from it lazily |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | Per-package `{key}.cortex.*` reads with cast plus default; the `audit` banner is rewritten |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | Major release: removals and additions (`Cortex::packages()`, `ToolRegistry::register()` instances) documented in CHANGELOG and UPGRADE |
| cortex/optional-surfaces | docs/agent/standards/cortex/optional-surfaces.md | local | Surfaces and their flags: history leaves Cortex for Keen; no new Cortex surface flag |
| actions/actions-events | vendor/refactor-circus/standards/standards/actions/actions-events.md | refactor-circus/standards@dev-main | `RecordAgentToolCallAction` and its event pair; run events gain `Auditable` |
| cortex/actions | docs/agent/standards/cortex/actions.md | local | Cortex's action conventions for the new action |
| data/data-objects | vendor/refactor-circus/standards/standards/data/data-objects.md | refactor-circus/standards@dev-main | `RecordAgentToolCallData` as the action input |
| cortex/mcp-tools | docs/agent/standards/cortex/mcp-tools.md | local | `CortexServer::TOOLS` loses the history tool; Keen's arrives through the hook |
| cortex/publication-cache | docs/agent/standards/cortex/publication-cache.md | local | Instruction and description overrides served through the hooks still read through `PublicationCache` |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | New arch rule: no `RefactorCircus\Keystone\Audit` or `RefactorCircus\Keystone\Cortex` |
| testing/test-layers | docs/agent/standards/testing/test-layers.md | local | Fixture suite package tests for the pull; Keen-conditional skips removed |
