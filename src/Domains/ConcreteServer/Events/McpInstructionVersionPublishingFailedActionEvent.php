<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteServer\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `PublishMcpInstructionVersionAction` threw after it announced
 * `McpInstructionVersionPublishingActionEvent`. Carries what that event
 * does, plus the exception, which still reaches the caller.
 */
final class McpInstructionVersionPublishingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public McpInstructionModel $instruction,
        public int $version,
    ) {}
}
