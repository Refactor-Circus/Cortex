# Post-mortem: Cortex: owned virtual agents (NEX-11)

## Summary

Cortex 3.1.0 gives virtual agents an optional polymorphic owner (`owner_type`/`owner_id`/`owner_key`). It adds a shared owner layer (`Support\Owners`, `ResolvesOwner`, `AllowsForOwner`), owner-aware policies (`*Owned` abilities), owner-aware cache keys, audit context and labels, an orphans command, the Atrium UI, docs and the release. The job was large: 27 acceptance criteria, 7 task groups and 25 decisions.

It took four factory runs on one day, three of them before any review round happened. Run 4 (wf_1f8ad37d-40d) was approved after 2 review rounds. PR #31 was opened and merged. No human left PR review comments. The human-visible corrections were all in the run history: a setup fix (Cortex PR #30), a hand integration, and a Windows CI fix made after the PR opened.

## Metrics

- Factory runs: 4 (escalated, escalated, needs-decision, approved).
- Review rounds: 2. Round 1 was a gate CHANGES with 13 failing Pest tests out of 1343. Round 2 passed everything with 0 open findings.
- Spec review passes: 2. Decisions: 25 (D-001 to D-009 in shape.md, D-010 to D-024 from spec review, D-025 from the build).
- Escalations: 2 (runs 1 and 2). One needs-decision (run 3, D-025).
- Deviations: roughly 12 recorded in build.md as files outside a group's list. Examples: `tests/Feature/RedirectDomainsTest.php`, `tests/Feature/CortexAbilitiesTest.php`, `tests/Feature/EventsTest.php`, `atrium/test/support.ts`, five group 3 request files, the three cache-invalidating actions, and `tests/TestCase.php` with the model in the rework.
- Gate in round 2: phpstan, pint, pest (1343 tests, 5428 assertions, 100% coverage) and `ringside check` all green.
- Human review comments: 0. A human fix after approval: 1 (Windows CI).
- Consumers: Dromedary and Tarmac passed. Impex, PennantPlus, Polycart, Roster, Showroom and Troupe were not checked.

## What went well

- The spec review was thorough. The two passes produced D-020 (`*Owned` per-agent abilities, so an owner-unaware host policy fails closed), D-021 (403 for an unreachable or missing owner, so ids cannot be probed) and D-023 (length limits within the MySQL index budget). The code reviewers found no real security or compat defect.
- Most decisions were settled before the build. Only one (D-025) came out of the build.
- Salvage worked. Uncommitted work from killed agents (groups 1, 3 and 6) was checked and committed without redoing it.
- Tests were built from the AC. Router-derived enumeration tests, a count test (N=1 vs N=25), parity tests and arch rules made the gate's AC mapping concrete in round 2.
- The rework was small. Round 1 needed one source line (`VirtualAgentModel::getRouteKeyName()` returning `slug`) plus test and TestCase changes. Round 2 passed all four reviewers at once.

## What cost rounds

1. Run 1 was a setup failure. `composer local:install` rejected sibling dev-main under `^3.0`. It was fixed outside the job in Cortex PR #30.
2. Run 2 lost groups 3 and 4. Both returned no structured output, and the run was treated as an outage with no salvage.
3. Run 3 left the group branches unintegrated. They were merged by hand (only tasks.md and build.md conflicted), which left 14 test failures. The build also raised D-025.
4. Round 1 gate: 13 failures, all from tests that were not run before the gate.
   - Parallel groups were told "the suite was not run here (the gate runs it)". So cross-group interactions only appeared at the gate. Group 2's retry in build.md already listed 11 failures in group 1's files and did nothing about them, because they were outside its file list.
   - Owner fixtures used `VirtualAgentModel` as the owner. Its class name is 66 to 67 characters, over the 64-character `owner_type` limit (D-023).
   - `getRouteKeyName()` was missing. The `{agent:slug}` to `{agent}` change dropped the only thing that supplied `slug`, so `route()` built ULID URLs.
   - The owner migration's `down()` throws on a shared slug. `TestCase` teardown rolls back, so every test that leaves one slug under two owners errored. This was noted in group 2 and not fixed until the rework.
   - Test bugs: closure arguments passed as a string instead of an array, exception traces compared in debug mode, and a Keen audit snapshot read as a second owner query.
5. Late fix (after approval). `tests/Arch/PublicationCacheKeyTest.php` failed on Windows CI because of native path separators. It was fixed by hand before merge.

## Root causes

- **spec_gap**: the file lists per group did not cover shared files (`tests/TestCase.php`, the model, `tests/Feature/RedirectDomainsTest.php`, the cache-invalidating actions). The AC for the `{agent}` route change named the `slug` route key, but no task owned adding it to the model. Evidence: build.md group 2 "Found, outside this group", group 4 deviations, rework round 1.
- **spec_gap**: D-025 (how pre-3.1.0 Keen history entries are treated) was an open question from spec review and was only decided during the build.
- **implementer_error**: group 1 chose a fixture owner (`VirtualAgentModel`) that its own D-023 limit rejects, and wrote a `down()` that its own TestCase teardown trips. Group 4's first arch test always failed (the variadic `toContain` misuse, fixed in 759a979).
- **standards_gap**: no standard says to write path assertions in a separator-neutral way. Nothing says that a test which inspects source paths must also run on Windows.
- **tooling**: the factory did not salvage groups 3 and 4 in run 2. Parallel group branches were left unintegrated in run 3, and the factory told group agents not to run the suite, so integration failures first showed at the gate. The Phpstan bootstrap failed locally (a symlinked Atrium names a missing PennantPlus class).
- **tooling**: `composer local:install` and consumer checks failed in the environment. Six of eight consumers could not be verified (their locks pin laravel/framework v13.39 against ^13.46, and keen ^3.0 did not resolve).
- **reviewer_noise**: none material. Round 1 had no reviewer findings, only the gate.

## What human review caught

No person commented on the PR. The one item a human caught after the factory approved:

- The Windows CI failure in `tests/Arch/PublicationCacheKeyTest.php` (native path separators). The factory's gate runs on one OS (macOS), so it missed it.

## Proposed follow-ups

- Run the suite once after integration and before the gate, or let each group run the tests that touch its changed files. At least have a group fix, or escalate at once, failures that it finds in other groups' files.
- Add a Windows leg to the factory gate, or a standards rule: arch and path tests normalise `DIRECTORY_SEPARATOR`.
- Salvage returned-nothing groups the same way as killed ones (run 2), and integrate group branches automatically with a conflict policy for `tasks.md` and `build.md`.
- Add a spec checklist item: when a route binding changes (`{agent:slug}` to `{agent}`), the model keeps the binding key and a URL test covers it.
- Open an issue to make the owner migration's `down()` safe for test teardown. Remove the redundant `afterEach` slug renames in nine test files (left in place by the rework).
- Fix consumer-check setup (lock pins, Troupe's worktree) so that future breaking changes like the `*Owned` abilities and the 404 to 422 change are checked against consumers.
- Add `ReassignVirtualAgentsAction` and its events to `docs/events.md` (left out of group 7).

## Accepted proposals (2026-12-11)

- Global (queued in docs/agent/standards-proposals/global/): testing/arch-tests, http/routes, http/authorization.
- Project (status: proposed): cortex/owned-records (new), cortex/testbench-environment, cortex/publication-cache.

## Rejected proposals

None.
