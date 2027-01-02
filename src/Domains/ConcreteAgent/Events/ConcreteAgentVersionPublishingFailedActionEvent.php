<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteAgent\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `PublishConcreteAgentVersionAction` threw after it announced
 * `ConcreteAgentVersionPublishingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class ConcreteAgentVersionPublishingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ConcreteAgentOverrideModel $override,
        public int $version,
    ) {}
}
