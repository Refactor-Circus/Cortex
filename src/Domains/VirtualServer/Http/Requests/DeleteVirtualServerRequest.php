<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\Response;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\DeleteVirtualServerAction;

final class DeleteVirtualServerRequest extends VirtualServerRequest
{
    public function authorize(): bool
    {
        return $this->allowsOnServer('delete');
    }

    public function persist(): Response
    {
        app(DeleteVirtualServerAction::class)->execute($this->virtualServer());

        return response()->noContent();
    }
}
