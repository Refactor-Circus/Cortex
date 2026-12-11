<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A version of a virtual server's instructions was created.
 */
final class VirtualServerVersionCreatedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public VirtualServerModel $server,
        public VirtualServerVersionModel $version,
    ) {}
}
