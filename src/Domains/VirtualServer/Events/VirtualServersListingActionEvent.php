<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServersData;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A page of virtual servers is about to be listed.
 */
final class VirtualServersListingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ListVirtualServersData $filters,
    ) {}
}
