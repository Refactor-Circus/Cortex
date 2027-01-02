<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteAgent\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\CreateConcreteAgentVersionData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `CreateConcreteAgentVersionAction` threw after it announced
 * `ConcreteAgentVersionCreatingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class ConcreteAgentVersionCreatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $agent,
        public CreateConcreteAgentVersionData $data,
    ) {}
}
