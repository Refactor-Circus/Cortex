<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy;

/**
 * A host subclass of the bundled policy written against v3.0.2: it overrides
 * every existing ability with its v3.0.2 signature (`viewAny($user)`,
 * `create($user)`, ...), so it only loads while those signatures stay as
 * they were (D-014). Each override asks the parent, so the answers are the
 * bundled ones.
 */
final class LegacySignatureVirtualAgentPolicy extends VirtualAgentPolicy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return parent::viewAny($user);
    }

    public function create(?Authenticatable $user): bool
    {
        return parent::create($user);
    }

    public function view(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return parent::view($user, $agent);
    }

    public function update(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return parent::update($user, $agent);
    }

    public function delete(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return parent::delete($user, $agent);
    }

    public function run(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return parent::run($user, $agent);
    }
}
