# Spec review

## Round 1

Revised `spec.md` for the review findings. Items tied to the open questions were left undecided and are marked "pending decision" in the spec.

Changed:
- Goal: now names audit carry-through, the facade argument, the reusable owner layer (NEX-12) and the Atrium SDK bump as a prerequisite delivered in the same release. Why: several ACs served an unstated goal.
- AC 1: owner_type may not contain `:`; key length bounded; old index dropped by column array and only if present; `down()` is documented as lossy and throws a named `CortexException` subclass; migration test cases listed, including RenamedTables. Why: ambiguity, rename breakage, untestable "clear message".
- AC 2: tests for fillable, mass-assignment and recompute; bypass paths and morph-map drift documented.
- AC 3: check order (syntax, authorization, existence); per-case status table; missing owner id answers like an unauthorized caller so ids cannot be probed. Redirect-domain claim narrowed to valid input.
- AC 4: arch rule and a throwaway-policy test replace "public within Cortex".
- AC 5, 8, 10: pair is a lookup key only on every slug route, with its location per method; a mismatch answers 404, never a silent update. Enumeration test derived from the router and `CortexServer::TOOLS`.
- AC 7: rule table of cases not dependent on the request shape; shape left open.
- AC 11: shadow-prevention rule (422) and run-time resolution by the same owner rule.
- AC 14, 16: fixture subclass overriding the old signatures must still load; owned checks use only owner-aware abilities and the Gate denies when a host policy lacks them; contract documented, with a test.
- AC 15: counted calls and expected numbers (one owner `view` check, one scope lookup, same for N=1 and N=25).
- AC 18: one cache key builder; invalidation tests.
- AC 19: exact label format and context keys.
- AC 20: full tag hash, Composer floors unchanged unless the build fails, Atrium host constraint verified; build checked via `AtriumModuleTest` and `build.json`.
- AC 21 (merged old AC 22): specific-owner filter inputs, error state for an invalid pair, vitest cases listed.
- AC 22 (old 23): `info.version` 3.1.0 and the `WorkbenchServiceProvider` pin.
- AC 23 (old 24): observable doc checks. Old AC 26 dropped as redundant with the definition of done.
- AC 24 (old 25): parity matrix defined.
- Design Routes: `getRouteKeyName()` stays `slug`; URL tests; 404 registration checked. Atrium screen checked against the redirect-domains screen and nuxt-ui-guard.
- Out of scope: settings-summary counts added; other omissions listed as pending decisions.

Left open (not decided here): redirect-domain 422 fix shipping, `owner=any` shape and Atrium capability signal, policy exposure, global abilities for owned agents, owner deletion, unowned-to-owned sub-agent references, Keen history access, global search and picker, and how the server spec gets the owner layer.
