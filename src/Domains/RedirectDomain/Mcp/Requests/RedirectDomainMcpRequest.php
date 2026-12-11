<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\RedirectDomain\Mcp\Requests;

use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Mcp\Request;

/**
 * A redirect-domain tool call. The owner, when one is named, comes from the
 * shared owner layer (`ownerRules()`, `owner()`), answering as over HTTP: a
 * validation error for a half-named pair or an unknown type, and
 * `Unauthorized.` for an owner that does not exist.
 */
abstract class RedirectDomainMcpRequest extends Request
{
    /**
     * The input naming a stored domain.
     *
     * @return array<string, array<int, string>>
     */
    protected function domainRules(): array
    {
        return [
            'id' => ['required', 'string'],
        ];
    }

    protected function domain(): RedirectDomainModel
    {
        return RedirectDomainModel::query()->whereKey((string) $this->get('id'))->firstOrFail();
    }
}
