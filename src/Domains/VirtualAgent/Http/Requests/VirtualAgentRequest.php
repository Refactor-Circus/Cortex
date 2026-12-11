<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests;

use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ResolvesOwnedVirtualAgent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Http\Request;

/**
 * A request on one virtual agent, named by the route's `{agent}` slug and
 * looked up within the owner named by `owner_type` and `owner_id` (in the
 * query for GET and DELETE, in the body or the query for POST and PATCH),
 * or among unowned agents without them (`ResolvesOwnedVirtualAgent`).
 */
abstract class VirtualAgentRequest extends Request
{
    use ResolvesOwnedVirtualAgent;

    protected function agentSlug(): mixed
    {
        return $this->route('agent');
    }

    /**
     * The prompt version named in the route.
     */
    protected function version(): VirtualAgentVersionModel
    {
        /** @var VirtualAgentVersionModel */
        return $this->agent()->versions()->where('version', (int) $this->route('version'))->firstOrFail();
    }
}
