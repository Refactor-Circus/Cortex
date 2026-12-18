# Verification: Keystone 4 and Keen 4

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: requires keystone/keen ^4.0 | pass | tests/Feature/ComposerTest.php "builds on Keystone 4, Keen 4 and laravel/ai" |
| Criterion 2: no McpHooks::tools()/toolsFor(), hookTools() gone; instructions/description hooks kept | pass | `grep` over src finds none; src/Domains/Integration/IntegrationServiceProvider.php keeps `instructions()`/`description()`; tests/Feature/DocsTest.php "no longer names Keystone's removed tool hooks"; tests/Feature/Integration/IntegrationOverridesTest.php green |
| Criterion 3: tools from createContext(), flattened, class strings and instances, first of a name, cortex.tools filter | pass | tests/Feature/Integration/PullPackagesTest.php "criterion 10: the tools the server builds its context with" (registers…, keeps the first tool of a name…, applies the package's tool list…, reads the context once per tool registry); NamespacedToolsTest D-015 tests via AlphaServer::createContext() |
| Criterion 4: fixture with Keen::historyTools() on/off/not true/audit off | pass | PullPackagesTest "criterion 10: Keen's history tool, added in createContext()" (offers…, offers none while the flag is off or anything but true, …does not audit, …Keen switches history off, …does not declare it) |
| Criterion 5: authorization kept on agent call | pass | PullPackagesTest "keeps the tool's authorization when an agent calls it" |
| Criterion 6: throwing context reported, TOOLS offered | pass | PullPackagesTest "reports a context that throws and offers the declared tools instead" |
| Criterion 7: config flags, env, default true | pass | tests/Feature/SuiteConfigTest.php "keeps the 2.x keys…", "reads the Keen history flags from the environment as booleans" |
| Criterion 8: route on / off | pass | tests/Feature/HistoryTest.php "serves cortex.history.index at /cortex/history…", "registers no history route while cortex.keen.history.routes is off"; OpenApiTest green |
| Criterion 9: tool on / off / audit off / once / never to agents | pass | HistoryTest "serves the history route and tool by default", "offers no history tool while cortex.keen.history.mcp is anything but true", "offers neither the route nor the tool while cortex.audit.enabled is off", "adds the history tool once however often the context is built"; PullPackagesTest "never offers Cortex's own history tool" |
| Criterion 10: no removed Keen API | pass | `grep -rn redact src` finds nothing; Keen 4's `AuditHooks` has no `redact()` and phpstan passes |
| Criterion 11: Http::preventStrayRequests() | pass | tests/TestCase.php setUp(); full suite green with it |
| Criterion 12: docs | pass | tests/Feature/DocsTest.php (487 green), incl. "documents the Keen history flags Cortex opts in with" |
| Tasks | pass | every box ticked |
| Full gate | pass | `composer test`: phpstan 0 errors, pint passed, type coverage 100%, pest 2016 passed |
| Standards drift | pass | `vendor/bin/ringside check` passed (after `ringside sync` refreshed a generated, gitignored file) |

## Failures

None.

## Notes

- Built against unmerged Keystone 4.0 and Keen 4.0 job worktrees through the gitignored `composer.local.json` (Keystone pinned `4.0.x-dev as 3.0.99`, since Keen 4's manifest still requires `keystone ^3.0.1`). `composer local:install` regenerates that file and would drop the links; reinstall with `COMPOSER=composer.local.json composer update`.
- The file-database tests failed before this work with Keen's tables missing; `FileDatabaseMigrations` now loads Keen's migrations.
