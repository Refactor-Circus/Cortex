<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteServer\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\ConcreteServer\Data\UpdateConcreteServerToolsData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `UpdateConcreteServerToolsAction` threw after it announced
 * `ConcreteServerToolsUpdatingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class ConcreteServerToolsUpdatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $server,
        public UpdateConcreteServerToolsData $data,
    ) {}
}
