<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ReassignVirtualAgentsData;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * Virtual agents are about to be moved to another owner.
 */
final class VirtualAgentsReassigningActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ReassignVirtualAgentsData $data,
        public Model $owner,
    ) {}
}
