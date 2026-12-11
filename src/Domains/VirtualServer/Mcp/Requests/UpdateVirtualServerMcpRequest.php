<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\UpdateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;

/**
 * Changes the fields given. The owner pair only names the server to change,
 * never a new owner.
 */
final class UpdateVirtualServerMcpRequest extends VirtualServerMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allowsOnServer('update');
    }

    protected function rules(): array
    {
        return $this->serverRules() + UpdateVirtualServerData::rules($this->server());
    }

    protected function handle(array $validated): ResponseFactory
    {
        $server = app(UpdateVirtualServerAction::class)->execute(
            $this->server(),
            UpdateVirtualServerData::fromValidated($validated),
        );

        return (new VirtualServerResource($server))->toStructuredResponse();
    }
}
