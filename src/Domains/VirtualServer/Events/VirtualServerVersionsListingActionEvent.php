<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServerVersionsData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A page of a virtual server's versions is about to be listed.
 */
final class VirtualServerVersionsListingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public VirtualServerModel $server,
        public ListVirtualServerVersionsData $filters,
    ) {}
}
