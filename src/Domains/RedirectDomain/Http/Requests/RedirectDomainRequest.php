<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\RedirectDomain\Http\Requests;

use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Http\Request;

/**
 * A redirect-domain request. The owner, when one is named, comes from the
 * shared owner layer (`ownerRules()`, `owner()`): a half-named pair or an
 * unknown type answers 422, an owner that does not exist 403, as an owner
 * the caller may not manage does.
 */
abstract class RedirectDomainRequest extends Request
{
    /**
     * The domain named in the route, by id.
     */
    protected function domain(): RedirectDomainModel
    {
        $id = $this->route('domain');

        abort_unless(is_string($id), 404);

        return RedirectDomainModel::query()->whereKey($id)->firstOrFail();
    }
}
