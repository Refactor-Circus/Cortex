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

## D-020: How should per-agent owned authorization reach a host-supplied policy so an owner-unaware host policy fails closed?
- Choice: Add owner-aware per-agent abilities `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned`, `publishOwned`, called only for owned agents; the Gate denies when a host policy lacks them.
- Rationale: Matches viewAnyOwned/createOwned; an owner-unaware host policy cannot expose another owner's agent.
- Date: 2026-12-11
- Raised by: spec review (pass 2)

## D-021: Which response for an owner the caller cannot access (or that does not exist), versus an accessible owner without that slug?
- Choice: 403 (MCP `Unauthorized.`) for an inaccessible or nonexistent owner; 404 only for an accessible owner without that slug.
- Rationale: Owner ids cannot be probed.
- Date: 2026-12-11
- Raised by: spec review (pass 2)

## D-022: Which `owner_type` values does the shared owner layer accept?
- Choice: A morph alias or an Eloquent model class name, anything else 422 (today's redirect-domain rule).
- Rationale: Existing redirect-domain owners keep working.
- Date: 2026-12-11
- Raised by: spec review (pass 2)

## D-023: What maximum lengths apply to `owner_type`, `owner_id` and `owner_key`?
- Choice: `owner_type` max 64, `owner_id` max 128, `owner_key` string(255); validated in ownerRules() for virtual agents and redirect domains, tested at the limit.
- Rationale: Keeps the (owner_key, slug) unique index within MySQL utf8mb4 limits; set once for NEX-12 too.
- Date: 2026-12-11
- Raised by: spec review (pass 2)

## D-024: How does the orphans command treat a half-given reassign pair or --delete combined with --reassign-*?
- Choice: Usage error with a non-zero exit code; nothing is changed
- Rationale: Deterministic and testable for a destructive command.
- Date: 2026-12-11
- Raised by: spec review (pass 2)

## D-025: How should pre-3.1.0 Keen history entries of an existing unowned agent be treated?
- Choice: Keep them readable with `view` on the unowned agent, as in v3.0.2; entries about gone agents need `cortex.audit.view`.
- Rationale: Keen's history hook decides per subject, not per entry; agents have ULID keys, so pre-3.1.0 entries can only concern unowned agents and never show in an owned agent's history. No Keen change.
- Date: 2026-12-11
- Raised by: factory build (group 4)
