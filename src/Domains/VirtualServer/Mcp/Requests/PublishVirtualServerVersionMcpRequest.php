<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\PublishVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;

/**
 * Points the server at any of its own versions, an older one included
 * (D-108); a version of another server is not found under this one.
 */
final class PublishVirtualServerVersionMcpRequest extends VirtualServerMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allows('publish', $this->version());
    }

    protected function rules(): array
    {
        return $this->versionRules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $server = app(PublishVirtualServerVersionAction::class)->execute(
            $this->server(),
            (int) $validated['version'],
        );

        return (new VirtualServerResource($server))->toStructuredResponse();
    }
}
