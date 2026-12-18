# Tasks: Keystone 4 and Keen 4

## Group 1: Requirements, discovery and Cortex's history
depends on: none
files: composer.json, src/Domains/Integration/Support/PackageIntegration.php, src/Domains/Integration/Services/PackageIntegrations.php, src/Domains/Integration/IntegrationServiceProvider.php, src/Mcp/CortexServer.php, src/CortexServiceProvider.php, config/cortex.php, tests/TestCase.php, tests/Support/FileDatabaseMigrations.php, tests/Fixtures/Chronicle/**, tests/Fixtures/Hooked/HookedAcmeTool.php, tests/Fixtures/Alpha/Mcp/AlphaServer.php, tests/Feature/Integration/PullPackagesTest.php, tests/Feature/Integration/NamespacedToolsTest.php, tests/Feature/AgentToolCallsTest.php, tests/Feature/ToolRegistryTest.php, tests/Feature/HistoryTest.php, tests/Feature/ComposerTest.php, tests/Feature/SuiteConfigTest.php
criteria: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11

- [x] 1.1 Write tests: context-built tools, Chronicle history tool on/off/audit off, authorization on call, throwing context fallback, Cortex history flags (route and tool), config defaults, requirements, stray-request guard
- [x] 1.2 Implement discovery, drop hookTools, Cortex history opt-in, config flags, test base
- [x] 1.3 Run composer test:unit; all green

## Group 2: Docs
depends on: 1
files: README.md, AGENTS.md, UPGRADE.md, CHANGELOG.md, resources/boost/skills/cortex-development/SKILL.md, docs/agent/standards/cortex/*.md, tests/Feature/DocsTest.php, tests/Feature/OpenApiTest.php
criteria: 12

- [x] 2.1 Update DocsTest pins for Keystone 4 / Keen 4
- [x] 2.2 Rewrite the docs
- [x] 2.3 Run composer test:unit; all green
