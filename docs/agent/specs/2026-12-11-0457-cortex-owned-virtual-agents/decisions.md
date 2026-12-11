# Decisions

D-001 to D-009 are recorded in `shape.md`.

## D-010: The user wants server owner support (NEX-12) and wants both specs to branch off main. The server spec reuses the owner layer (`Support\Owners`, `ResolvesOwner`, the policy helper) that this spec creates, and that layer is not on main. How should the server spec get it?
- Choice: Branch the server spec off main and have it depend on this spec's merge: build it after this one merges, then rebase.
- Rationale: User: both specs branch off main; NEX-12 waits for NEX-11 and rebases.
- Date: 2026-12-11
- Raised by: spec review

## D-011: What is the public API shape for listing agents across owners?
- Choice: A separate boolean such as `all_owners=true`, with no sentinel value.
- Rationale: Typed parameter, no magic value.
- Date: 2026-12-11
- Raised by: spec review

## D-012: Should the redirect-domain half-named-owner fix (404 becomes 422) ship as part of this release?
- Choice: Yes. Apply the shared owner layer to redirect domains, document the 404-to-422 change in the CHANGELOG, and add tests.
- Rationale: Accepted recommendation.
- Date: 2026-12-11
- Raised by: spec review

## D-013: Should owned agents appear in Atrium global search and the runnable-agents picker?
- Choice: In scope: the Atrium search source and picker send the owner pair or `all_owners` for callers allowed to see them.
- Rationale: User chose to include owned agents in global search and the picker.
- Date: 2026-12-11
- Raised by: spec review

## D-014: How should owner-aware list and create authorization be exposed on VirtualAgentPolicy?
- Choice: Keep `viewAny` and `create` unchanged and add new `viewAnyOwned` and `createOwned` abilities
- Rationale: Keeps host policy subclasses loading.
- Date: 2026-12-11
- Raised by: spec review

## D-015: Do global `cortex.virtual-agents.*` abilities also grant access to owned agents?
- Choice: Yes: a global ability is a superset, so owned agents pass for holders of it
- Rationale: Admins who list across owners can also open and run them.
- Date: 2026-12-11
- Raised by: spec review

## D-016: What happens to owned agents when their owner row is deleted?
- Choice: Provide an explicit cleanup or reassign command, with no cascade
- Rationale: Keeps audit and version history; frees stuck slugs on demand.
- Date: 2026-12-11
- Raised by: spec review

## D-017: May an unowned virtual agent reference an owned agent as a sub-agent?
- Choice: No: refuse with 422, and unowned agents may reference only unowned or concrete agents
- Rationale: Shared agents must not run a tenant's agent.
- Date: 2026-12-11
- Raised by: spec review

## D-018: Who may read Keen history entries for owned agents?
- Choice: Filter history entries for owned agents by the owner-scoped view check
- Rationale: One agent's history follows its view rule; whole history stays on cortex.audit.view.
- Date: 2026-12-11
- Raised by: spec review

## D-019: How does the Atrium module learn that the user may list across owners, so it can show 'Any owner' (AC 21)?
- Choice: Add a flag to the existing settings-summary read (`cortex.settings-summary.show`)
- Rationale: Atrium's permission set gives modules no client-side ability check (verified in Atrium 0ae94c3); one small documented field.
- Date: 2026-12-11
- Raised by: spec review
