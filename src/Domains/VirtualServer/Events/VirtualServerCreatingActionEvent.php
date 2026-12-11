<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerData;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A virtual server is about to be created.
 */
final class VirtualServerCreatingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public CreateVirtualServerData $data,
    ) {}
}
