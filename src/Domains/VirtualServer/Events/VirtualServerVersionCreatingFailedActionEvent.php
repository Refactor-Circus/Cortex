<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `CreateVirtualServerVersionAction` threw after it announced
 * `VirtualServerVersionCreatingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class VirtualServerVersionCreatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public VirtualServerModel $server,
        public CreateVirtualServerVersionData $data,
    ) {}
}
