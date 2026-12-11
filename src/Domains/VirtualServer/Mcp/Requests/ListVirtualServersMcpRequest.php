<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ListVirtualServersAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServersData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Cortex\Mcp\Request;

/**
 * One owner's virtual servers (`owner_type` and `owner_id`), the unowned
 * ones without them, or every owner's with `all_owners`, as over HTTP:
 *
 * - `all_owners` is for callers holding the global
 *   `cortex.virtual-servers.view` ability (NEX-11 D-011, D-015); `owner_type`
 *   alone then filters by owner type, and an `owner_id` is refused;
 * - an owner pair asks `viewAnyOwned` on that owner (`owner()` answers a
 *   malformed pair with a validation error and a missing owner as a refused
 *   caller first);
 * - neither asks `viewAny`.
 */
final class ListVirtualServersMcpRequest extends Request
{
    protected function authorize(): bool
    {
        if ($this->listsAllOwners()) {
            return $this->allowsAbility('cortex.virtual-servers.view');
        }

        $owner = $this->owner();

        return $owner === null
            ? $this->allows('viewAny', VirtualServerModel::class)
            : $this->allows('viewAnyOwned', VirtualServerModel::class, [$owner]);
    }

    protected function rules(): array
    {
        return ListVirtualServersData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $servers = app(ListVirtualServersAction::class)->execute(
            ListVirtualServersData::fromValidated($validated),
            $this->listedOwner(),
        );

        return VirtualServerResource::collection($servers)->toStructuredResponse();
    }

    /**
     * Whether the input asks for every owner's servers.
     */
    private function listsAllOwners(): bool
    {
        return filter_var($this->all()['all_owners'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === true;
    }

    /**
     * The owner whose servers to list: none across owners or without a pair.
     */
    private function listedOwner(): ?Model
    {
        return $this->listsAllOwners() ? null : $this->owner();
    }
}
