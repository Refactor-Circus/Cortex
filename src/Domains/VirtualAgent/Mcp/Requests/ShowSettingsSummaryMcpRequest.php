<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ShowSettingsSummaryAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Resources\SettingsSummaryResource;
use RefactorCircus\Cortex\Mcp\Request;

final class ShowSettingsSummaryMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return $this->allowsAbility('cortex.settings.view');
    }

    protected function handle(array $validated): ResponseFactory
    {
        return (new SettingsSummaryResource(app(ShowSettingsSummaryAction::class)->execute($this->user())))->toStructuredResponse();
    }
}
