<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteAgent\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentOverrideDeletedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentOverrideDeletingActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentOverrideDeletingFailedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class DeleteConcreteAgentOverrideAction extends Action
{
    public function __construct(private readonly PublicationCache $cache) {}

    protected function handle(ConcreteAgentOverrideModel $override): void
    {
        ConcreteAgentOverrideDeletingActionEvent::dispatch($override);

        try {
            $this->perform($override);
        } catch (Throwable $exception) {
            ConcreteAgentOverrideDeletingFailedActionEvent::dispatch($exception, $override);

            throw $exception;
        }

        ConcreteAgentOverrideDeletedActionEvent::dispatch($override);
    }

    /**
     * Removes the prompt versions and the toolset override together.
     */
    private function perform(ConcreteAgentOverrideModel $override): void
    {
        DB::transaction(function () use ($override): void {
            $override->delete();

            DB::afterCommit(fn () => $this->cache->forget($this->cache->concreteAgentsKey()));
        });
    }
}
