<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ReassignVirtualServersData;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * Virtual servers are about to be moved to another owner.
 */
final class VirtualServersReassigningActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ReassignVirtualServersData $data,
        public Model $owner,
    ) {}
}
