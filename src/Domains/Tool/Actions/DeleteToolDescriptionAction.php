<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionDeletedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionDeletingActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionDeletingFailedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class DeleteToolDescriptionAction extends Action
{
    public function __construct(private readonly PublicationCache $cache) {}

    protected function handle(ToolDescriptionModel $description): void
    {
        ToolDescriptionDeletingActionEvent::dispatch($description);

        try {
            $this->perform($description);
        } catch (Throwable $exception) {
            ToolDescriptionDeletingFailedActionEvent::dispatch($exception, $description);

            throw $exception;
        }

        ToolDescriptionDeletedActionEvent::dispatch($description);
    }

    private function perform(ToolDescriptionModel $description): void
    {
        DB::transaction(function () use ($description): void {
            $description->delete();

            DB::afterCommit(fn () => $this->cache->forget($this->cache->toolDescriptionsKey()));
        });
    }
}
