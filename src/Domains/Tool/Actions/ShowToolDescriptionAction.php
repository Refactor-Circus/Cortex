<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Actions;

use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionShowingActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionShowingFailedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionShownActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ShowToolDescriptionAction extends Action
{
    protected function handle(string $tool): ToolDescriptionModel
    {
        ToolDescriptionShowingActionEvent::dispatch($tool);

        try {
            $result = $this->perform($tool);
        } catch (Throwable $exception) {
            ToolDescriptionShowingFailedActionEvent::dispatch($exception, $tool);

            throw $exception;
        }

        ToolDescriptionShownActionEvent::dispatch($result);

        return $result;
    }

    private function perform(string $tool): ToolDescriptionModel
    {
        return ToolDescriptionModel::query()
            ->where('tool', $tool)
            ->with('publishedVersion')
            ->firstOrFail();
    }
}
