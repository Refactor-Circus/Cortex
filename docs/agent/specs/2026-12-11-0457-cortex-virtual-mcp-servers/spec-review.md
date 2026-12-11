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

### Round 1, second pass (critic findings)

- AC 10 and AC 11: one rule for guests. A guest stopped by the auth middleware gets the middleware's 401; a guest that reaches the policy and is refused `connect` gets the same 404 as unknown and malformed (D-106). Removed "401 or 403". The identical-bodies test now covers unknown, malformed, refused (including the policy-refused guest) and orphaned-owner, on `initialize`, `tools/list` and `tools/call`. Why: the two ACs contradicted each other and one body test left gaps.
- Out of scope: replaced the "open question" sentence with "Re-publishing an older version is supported (D-108)", as D-108 settled it.
- AC 3, AC 13, AC 16: added a v2 then v1 publish test (pointer, served content, cache forgotten, other-server version still 404), a cache test case for re-publish, and a re-publish in the Keen audit assertion. Why: AC 3 allowed it with no test.
- AC 14: added hiding tests (virtual, concrete, `runOwned`; direct `tools/call` gives `isError` true with `Unauthorized.`), no leak of name or description, and stated that filtering leaves `missing` and stale-entry warnings unchanged. Why: the filter was untested and its scope unclear.
- AC 14, AC 12, Design: over-limit prompt added to the validation case with the field message; the Design section names `AgentAsMcpTool::MAX_PROMPT_LENGTH` as the single source, README refers to it. Why: D-107 was missing from AC 14's message list.
- Open questions untouched.
