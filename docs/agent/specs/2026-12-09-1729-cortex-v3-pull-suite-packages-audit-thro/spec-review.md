
## Round 1

Changes to `spec.md`, and why.

- Risks: replaced the eight "Open design questions" with a pointer to `decisions.md` D-001 to D-008, so they are not read as open. Added a "Still open" line naming the four questions that really are open, without deciding them.
- Out of scope: "Auditing failed agent runs" now says "(decided, D-006)".
- Criteria 2-3: added `tests/Arch/NoLegacyReferencesTest.php` so the forbidden-string and `class_exists()` skip checks fail on regression.
- Criterion 5: stated unknown tool name (ignored), `[]` (no tools, server still registered) and a malformed value (treated as `null`).
- Criterion 7: `add()` is idempotent per key.
- Criterion 8: skipped registrations are reported (`Cortex::packages()->skipped()` plus a log warning), and a collision test shows no description override leaks between packages.
- Criterion 10: hook-added tools are re-read after resolution, so boot order does not matter. Stated what `get()` returns for instances.
- Criterion 11 and Design: the `McpHooks` callbacks use a non-throwing internal `find()` and return null for an unknown package. `for()` stays throwing. Added a test.
- Criterion 12: the "no `Tool::description()` call" claim is now a no-recursion test.
- Criterion 13: the listener tracks frames by `tool_invocation_id` and leaves only frames it entered. Spelled out the nested sequence, the unmatched close event, and surface restore when recording throws.
- Criterion 14: memoisation is checked with a counting tool class, including after `forgetInstance()`. Added an authorization test for pulled tools called by an agent (guest and unauthorised user denied).
- Criterion 15: stated assertions for `duration_ms`, the ids and the argument sentinel.
- Criterion 16: `provider` and `model` are null when the response lacks them. Usage keys left open.
- Criterion 17: one example per model and the `v{version}` format.
- Criteria 19-21: noted they are pending Keen's spec, listed the Keen v3 names in one place, and limited the checks to Keen's public surface.
- Criterion 22: added a (state to return) table and the unknown-tool result.
- Criteria 23-27: `DocsTest` now covers required and forbidden phrases for every doc. The CHANGELOG Breaking line now includes running Keen's migrations.
- Upgrade: "Run Keen's migrations" is its own step.

Not changed, because they depend on the open questions:
- Failure behaviour when a Keen audit write fails (no criterion added).
- Handling of pre-3.0 audit/history rows (no Out of scope bullet or UPGRADE note added).
- Exact token-usage context keys and the shape when usage is absent.
- Surface behaviour when `InvokingTool` has no closing event.
