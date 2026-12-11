---
description: "Before handing off any change: composer analyse with 0 errors, lint, the touched tests plus ArchTest; a route or resource change regenerates openapi.json, the client and dist/atrium in the same commit; a tool that cannot bootstrap is reported as blocked; ringside sync runs before ringside check in a fresh worktree."
tags: [cortex, tooling, phpstan, openapi, atrium, ringside]
kind: tooling
status: proposed
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
evidence:
  - "round-1/gate.md: composer test FAILED at phpstan, Pest did not run, ACs not proven; ringside check FAILED"
  - "round-2/gate.md: only blocker is ringside check"
  - "build.md Rework round 1 and 2: generated files are git-ignored, nothing to commit; gate must run ringside sync before ringside check"
  - "decisions.md D-110 (OpenApiTest stale between group 4 and 9), D-111 (no pnpm)"
  - "build.md Group 4 deviations: client:generate breaks AtriumModuleTest until dist/atrium is rebuilt"
  - "build.md Groups 1, 3, 6, 8: Larastan could not bootstrap; full suite not run as instructed"
  - "build.md Rework round 1 Notes: Scramble describes virtual_agents and missing as string"
---
# Verification Before Hand-off

Every change is proven by the same checks the gate runs, before it is handed off, so one static-analysis error never hides the whole test result.

## Every change

- `composer analyse` reports 0 errors, `composer lint:check` passes, and the change's tests plus `tests/ArchTest.php` pass.
- `composer test` runs `analyse` before Pest: a single PHPStan error means Pest never runs and no acceptance criterion is proven.
- If Larastan, Pest or a build tool cannot bootstrap (a missing class from a symlinked sibling, no pnpm), the change is reported as blocked with the error. Never skip the check and leave it to the gate.

```bash
composer analyse && composer lint:check && vendor/bin/pest tests/ArchTest.php tests/Feature/VirtualServer*Test.php
```

## API and front-end artifacts

These files are generated in a chain, and each step's test fails while the step before it is stale:

1. A change that adds or changes a `cortex.*` route or a resource's fields runs `composer client:generate` (`openapi.json`, `client/src/schema.d.ts`). `OpenApiTest` checks it.
2. The client is an Atrium build input, so the same change runs `pnpm -C atrium install`, `typecheck`, `test` and `build`. `AtriumModuleTest` checks `dist/atrium`.
3. All of these are committed together with the change. Never leave `OpenApiTest` red for a later change to fix.

- Read the export for each new resource field, not only its freshness. Scramble infers types from `toArray()`: a list or an object typed as `string` (or `unknown[]`) is a bug to fix in the resource before committing.

## Ringside

- `ringside check` needs the generated files (`.agents/`, `docs/agent/standards.index.yml`, `docs/agent/standards.summary.md`), which are git-ignored. In a fresh worktree run `composer exec ringside sync` first. Its output is never committed, so a stale-files failure cannot be fixed by a commit.
