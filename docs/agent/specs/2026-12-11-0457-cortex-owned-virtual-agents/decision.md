# Factory decision

- Status: needs-decision (stage build, run wf_3836ee71-3e9)
- Built: groups 1-4 (3 and 4 on their group branches `--g3`, `--g4`, not yet integrated)
- Earlier run wf_1d7ad800-2d5 escalated: groups 3 and 4 returned no result together (treated as an outage); their work was kept in place and finished by this run.

## Question

- Q-B01: pre-3.1.0 Keen history entries of existing unowned agents (AC 20 vs Keen's per-subject hook). See questions.yml.

## Notes from the build

- Group 3 added three traits outside its file list (ListsVirtualAgentsByOwner, ResolvesOwnedVirtualAgent, ScopesVirtualAgentsToOwners) and changed tests/Feature/Http/SettingsSummaryTest.php.
- Group 4 touched three group-3 actions (one line each, owner-aware cache key), added ForeignSubAgentException and changed CortexAbilitiesTest.
- Known risk from group 2: owner_type length on VirtualAgentModel fixtures; TestCase rollback hitting the owner migration's down() duplicate-slug exception.
