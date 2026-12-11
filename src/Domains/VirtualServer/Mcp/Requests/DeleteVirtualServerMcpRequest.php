<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\Response;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\DeleteVirtualServerAction;

/**
 * Deletes the server with its versions and agent links; the agents stay.
 * Answers text, as the HTTP route answers 204 with no body.
 */
final class DeleteVirtualServerMcpRequest extends VirtualServerMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allowsOnServer('delete');
    }

    protected function rules(): array
    {
        return $this->serverRules();
    }

    protected function handle(array $validated): Response
    {
        app(DeleteVirtualServerAction::class)->execute($this->server());

        return Response::text('Virtual server deleted.');
    }
}
