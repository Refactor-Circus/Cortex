<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `PublishVirtualAgentVersionAction` threw after it announced
 * `VirtualAgentVersionPublishingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class VirtualAgentVersionPublishingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public VirtualAgentModel $agent,
        public int $version,
    ) {}
}
