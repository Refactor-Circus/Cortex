<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ShowVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;

final class ShowVirtualServerMcpRequest extends VirtualServerMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allowsOnServer('view');
    }

    protected function rules(): array
    {
        return $this->serverRules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $server = app(ShowVirtualServerAction::class)->execute($this->server());

        return (new VirtualServerResource($server))->toStructuredResponse();
    }
}
