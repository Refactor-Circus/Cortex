<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;

/**
 * The virtual agent an HTTP or MCP request names by slug, looked up within
 * the owner the request names with `owner_type` and `owner_id` (a lookup key
 * only, never a change), or among unowned agents without one. One way on
 * both surfaces, so they answer alike:
 *
 * - a malformed pair answers 422 (MCP: the validation error), and a missing
 *   owner as a refused caller (403, MCP `Unauthorized.`), from `owner()`;
 * - an owner the caller may not list the agents of answers 403 too, never
 *   404, so neither owner ids nor slugs can be probed through it (D-021);
 * - an owner the caller may reach without an agent of that slug, or no pair
 *   and no unowned agent of that slug, answers 404 (MCP `Not found.`).
 *
 * The agent found is then checked with `allowsOnAgent()`: the v3.0.2 ability
 * for an unowned agent, its owner-aware twin (`viewOwned`, `runOwned`, ...,
 * D-020) for an owned one.
 */
trait ResolvesOwnedVirtualAgent
{
    private ?VirtualAgentModel $resolvedAgent = null;

    /**
     * The slug the request names the agent by.
     */
    abstract protected function agentSlug(): mixed;

    /**
     * The owner the request names, or null for none (`ResolvesOwner`).
     */
    abstract protected function owner(): ?Model;

    /**
     * Refuse the caller exactly as an unauthorized one is refused.
     */
    abstract protected function refuseOwner(): never;

    /**
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    abstract protected function allows(string $ability, Model|string $subject, array $arguments = []): bool;

    protected function agent(): VirtualAgentModel
    {
        return $this->resolvedAgent ??= $this->findAgent($this->agentSlug());
    }

    /**
     * Check an agent ability: `$ability` for an unowned agent, `{$ability}Owned`
     * for an owned one.
     */
    protected function allowsOnAgent(string $ability): bool
    {
        $agent = $this->agent();

        return $this->allows($agent->owner_type === null ? $ability : $ability.'Owned', $agent);
    }

    private function findAgent(mixed $slug): VirtualAgentModel
    {
        $owner = $this->owner();

        $agent = is_string($slug) && $slug !== ''
            ? VirtualAgentModel::query()->ownedBy($owner)->where('slug', $slug)->first()
            : null;

        if ($agent instanceof VirtualAgentModel) {
            return $agent;
        }

        // Only a caller who may list the owner's agents learns that it has
        // none of that slug.
        if ($owner !== null && ! $this->allows('viewAnyOwned', VirtualAgentModel::class, [$owner])) {
            $this->refuseOwner();
        }

        throw (new ModelNotFoundException)->setModel(VirtualAgentModel::class, is_string($slug) ? [$slug] : []);
    }
}
