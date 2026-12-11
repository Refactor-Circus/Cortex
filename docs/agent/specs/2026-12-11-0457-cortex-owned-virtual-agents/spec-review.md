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

### Round 1, second revision (critic findings)

Changed in `spec.md`:
- Goal now lists all six outcomes (owned agents, audit and facade, shared owner layer with the redirect-domain 422, listing across owners, Atrium SDK bump and owner UI with search and picker, orphans command). Old addendum AC 25 to 28 moved into their themed sections and everything renumbered: settings flag is AC 12, orphans AC 21, Atrium search/picker AC 24, old AC 12-24 are now 13-23 and 25-27 as shifted. Old AC 28 (NEX-12 sequencing) moved to Out of scope. Why: criteria served goals the spec never stated. Note: `decisions.md` D-019 still says "AC 21" for the Atrium index; that is now AC 23 (decisions left untouched).
- AC 7: deferral wording removed, rule table final (guest 401, no ability 403, non-boolean 422, `all_owners` with `owner_id` 422, `owner_type` alone filters and may be empty), parity tests per row; ordering by `slug`, `owner_key` with a three-owner per-page-1 pagination test.
- AC 1/2: explicit-length and index-budget tests described but the numbers left pending (open question); half pair and `:` in `owner_type` throw in the `saving` hook, with tests; MySQL note in upgrade notes.
- AC 3 and 8: added identical status and body test for missing vs unauthorized owner, and unchanged-row/version/cache/no-audit assertions after refused writes. The 403 vs 404 split left pending (open question).
- AC 11: update-time shadow rule and four named tests. AC 14: scoped-permission fixture and four combinations plus global superset.
- AC 16: counting mechanism (`Gate::before` probe, `Permissions` spy), the single view check is the one in `viewAnyOwned`, N=1 vs 25, no per-agent policy calls; list/run divergence documented.
- AC 17: no longer claims fail-closed for per-agent checks; waits on the open question, and requires the owner-unaware host policy test in the final wording.
- AC 19: arch test for the single key builder. AC 20: history filter keys on slug plus owner, deleted/orphaned and pre-3.1.0 entries need `cortex.audit.view`, two-owner same-slug test; assumption on Keen hooks recorded in Risks and Out of scope (no Keen change; stop and raise a decision if it fails). The fallback itself stays an open question.
- AC 21 (orphans): unmapped types reported separately, `--delete`/`--reassign-*` only act on resolvable-type missing rows, `--include-unmapped`, chunked existence queries; reassign validates clash, references in both directions and shadowing, invalidates both cache keys; exit codes, answering no, missing target defined; half-given pair and combined flags left pending (open question); id-reuse note in output; test list extended.
- AC 22: hash assertion test, floor-raise rule (`pnpm build`/`typecheck` fails), raises recorded in `decisions.md`, unverifiable host claim dropped.
- AC 23: no-request error state limited to client-side syntax failures, server rejections error after the request, rendered owner text asserted.
- AC 26/27: route parameter type change under Changed, upgrade notes (migrate then deploy, cold cache, no old processes), id-reuse docs, docs test; arch rule plus parity for one action per operation.
- Out of scope: reworded move rule; added bulk assignment, owner autocomplete, Atrium orphan screen, Boost/README extras, no Keen change; NEX-12 sequencing. Risks: owner id reuse, Keen hooks, rolling deploys, morph-map link to orphans.

Not changed (open questions): morph-map validation of `owner_type`, Keen fallback, per-agent owned authorization, 403 vs 404 split, column maximums, orphan half-pair and combined flags.
