## Round 1

Changed in spec.md (open questions left untouched: connect-refusal status, prompt max length value and source, re-publish of older versions, hiding unrunnable agents in tools/list):

- AC 1: defined "re-run safe", added schema-inspection test; pivot agent FK no longer cascades so stale virtual agents show as `missing` (keeps D-016 meaningful).
- AC 3: version number mechanism named (row lock, one retry on unique violation) with deterministic tests.
- AC 5: name pattern stated, 422 tests per list; tools restricted to those offered to agents (no management or history tools), run as the caller; author must be able to view an attached agent; write-time rule marked new (also noted in shape.md).
- AC 8: `missing` shape fixed.
- AC 9: cross-server publish and unauthorised version create criteria; per-key fallback for `policies` and `tables`.
- AC 10: `route` key covered; warning assertion via log spy and no re-warn; `route:cache` test form; guest with permissive middleware test.
- AC 11: rewritten as one rule. Every request (initialize, tools/list, tools/call) re-checks connect; separate tests for unknown, malformed, refused, guest; tools/call after revocation; missing owner gives 404. The refused-versus-unknown status split is deliberately left to the open question.
- AC 12: prompt max length left to the open question, tests parametrised; agent timeout applies, no cost or concurrency limits stated for README.
- AC 13 and 14: fixed message key and `isError` for not-published, refusal, validation and runtime failure; cache tests.
- AC 15: drift explanation, log-spy assertion and dedupe test.
- AC 16: audit context for run events unchanged unless no shape change is needed; no prompts in context tested.
- AC 17: orphans cases listed and mirrored from NEX-11 tests.
- AC 20: UPGRADE contents (abilities, 33 to 42 tools, new keys) and a docs test; rest review-only.
- Out of scope: unpublish, version deletion and Atrium server delete added; re-publish stays open.

Why: findings from scope, risk and testability critics, applied without deciding the open questions.
