<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `PublishToolDescriptionVersionAction` threw after it announced
 * `ToolDescriptionVersionPublishingActionEvent`. Carries what that event
 * does, plus the exception, which still reaches the caller.
 */
final class ToolDescriptionVersionPublishingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ToolDescriptionModel $description,
        public int $version,
    ) {}
}
