<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ShowVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;

final class ShowVirtualServerVersionMcpRequest extends VirtualServerMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allows('view', $this->version());
    }

    protected function rules(): array
    {
        return $this->versionRules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $version = app(ShowVirtualServerVersionAction::class)->execute(
            $this->server(),
            (int) $validated['version'],
        );

        return (new VirtualServerVersionResource($version))->toStructuredResponse();
    }
}
