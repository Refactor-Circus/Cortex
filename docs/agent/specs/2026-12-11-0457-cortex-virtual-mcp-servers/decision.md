# Decision: approved

- Run: wf_b9c3f4fd-e66, 3 review rounds, gate green (`composer test`: phpstan, pint, pest 1985 tests; `ringside check`).
- Findings left: none. Nits: none.

## Impact
- Passed: Dromedary, Tarmac.
- Not checked (install failed, not caused by this job): Impex, PennantPlus, Polycart, Roster, Showroom (lock files pin laravel/framework 13.39 while Keystone and Atrium main need ^13.46; `refactor-circus/keen ^3.0` does not resolve from their repositories), Troupe (worktree at main could not be created).
