# Factory decision

- Status: escalated
- Stage: prepare (workspace setup)
- Run: wf_366e070e-f74, 2026-12-11

## Reasons

- `composer local:install` failed in the job worktree. `bin/composer-local.php` copies `composer.json`'s `refactor-circus/keen ^3.0` and `refactor-circus/keystone ^3.0` unchanged, while the sibling path repositories (`../Keen`, `../Keystone`) provide `dev-main` / `3.0.x-dev`. With `minimum-stability: stable` the path versions are not installable and, having higher priority, block the VCS tags too.
- Nothing was built; no group ran. The bug is on `main` (the main checkout's own `composer.local.json` predates v3 and still pins `dev-main`, so it never hit this).

## Nits

None.
