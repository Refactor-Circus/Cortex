---
description: "Cortex's Testbench TestCase pins the environment: array cache and cortex.cache.store, testing database with foreign key constraints, provider order Ai, Mcp, Cortex, package migrations; per-test config via config()->set or a TestCase subclass."
tags: [cortex, testing, testbench, environment]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-owned-virtual-agents
evidence:
  - "round-1/gate.md: OwnerMigrationTest failures from TestCase.php:60 hitting DuplicateVirtualAgentSlugException in the migration's down()"
  - "build.md Group 2 'Found, outside this group' and 'Rework round 1' (tests/TestCase.php drops cached migrators on in-memory SQLite)"
  - "/Users/jay/Projects/packages/Cortex--2026-12-11-0457-cortex-owned-virtual-agents-record/tests/TestCase.php lines 60-67 and getPackageProviders() (Ai, Mcp, Passport, Keen, Cortex)"
  - "build.md 'Rework round 1': OwnerLayerTest compares bodies with app.debug off; 'once per request' turns off cortex.audit.enabled because the second query was Keen's AuditRecorder::starting() fresh()"
---

# Testbench Environment

Complements [[test-layers]]: what `RefactorCircus\Cortex\Tests\TestCase` (Orchestra Testbench) pins, and how tests change it.

## Pinned environment (don't undo these)

- `cache.default => array` and `cortex.cache.store => array`: the `PublicationCache` availability probe would otherwise find a running local Redis and leak published state across tests.
- `database.default => testing` with `foreign_key_constraints => true`: FK violations must fail in tests.
- Providers in this order: `AiServiceProvider`, `McpServiceProvider`, `PassportServiceProvider`, `KeenServiceProvider`, then `CortexServiceProvider`.
- Package, workbench and Keen migrations load in `defineDatabaseMigrations()`.
- No rollback on teardown: on the in-memory SQLite connection `tearDown()` drops Testbench's cached migrators, because the database goes with its connection. A guarded `down()` (the owner migration refuses while two owners share a slug) never runs after a test; a test of `down()` calls it itself.

## Per-test config

- Call `config()->set(...)` at the start of the test, or use a dedicated `TestCase` subclass (`RenamedTablesTestCase` under `tests/Modes/`). Never mutate the shared `TestCase` for one feature.
- A test that compares two error bodies sets `app.debug` to false: debug bodies carry stack traces that differ by line.
- A query-count test turns off `cortex.audit.enabled`, or counts Keen's audit snapshot queries in: `AuditRecorder` re-reads the subject.

```php
config()->set('app.debug', false);
config()->set('cortex.audit.enabled', false);
```
