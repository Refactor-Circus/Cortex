# Decision

Status: approved (round 2). Gate green (composer test: PHPStan 0, Pint, type coverage 100%, Pest 998 passed); no findings or nits left. Brief risk: high (breaking major). One red gate round, fixed in rework round 1.

Impact check disabled: consumers migrate to Cortex 3 in their own specs.

## Rework (D-014, D-015): approved
- Run: wf_1da90f02-0d1, 2026-12-09, 2 rounds, gate green, no nits.
- Pulled package tools are registered as `{key}__{tool}`; an invalid or over-64-character name throws `CortexException`.
- Impact: the consumers' `main` (Keystone 2.1) can't install against Cortex 3; each has its own v3 job (Impex #28, PennantPlus #17, Polycart #17, Roster #21, Showroom in progress).
