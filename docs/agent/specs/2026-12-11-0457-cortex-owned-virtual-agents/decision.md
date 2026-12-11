# Factory decision

- Status: approved (run wf_1f8ad37d-40d, 2 review rounds)
- Reasons: gate green; only nits left (0 nits, 0 open findings)
- Gate round 2: phpstan, pint, pest (1343 tests, 100% coverage), ringside check

## Impact on consumers

- Passed against the job: Dromedary, Tarmac.
- Not checked (install or setup failed before tests ran, unrelated to this job): Impex, PennantPlus, Polycart, Roster, Showroom (their locks pin laravel/framework v13.39 while Keystone and Atrium main require ^13.46, and `refactor-circus/keen ^3.0` did not resolve), Troupe (could not create a worktree at main).
