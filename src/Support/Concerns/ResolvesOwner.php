<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Support\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use RefactorCircus\Cortex\Support\Owners;

/**
 * The owner an HTTP or MCP request names with `owner_type` and `owner_id`,
 * one way on both surfaces (`Http\Request`, `Mcp\Request`).
 *
 * `owner()` checks in a fixed order: (a) the pair's syntax, which answers
 * 422 (MCP: the validation error) for a half-named pair, a type that is
 * neither a morph alias nor a model class name, or a value over its maximum;
 * then (b) authorization and (c) existence, which answer alike: an owner
 * that does not exist is refused exactly as a caller who may not reach it
 * (403, MCP `Unauthorized.`), so owner ids cannot be probed (D-021). Ask it
 * from `authorize()`, so a refusal comes before any work.
 */
trait ResolvesOwner
{
    private ?Model $resolvedOwner = null;

    private bool $ownerResolved = false;

    /**
     * The input naming the owner, when there is one: both or neither.
     *
     * @return array<string, list<mixed>>
     */
    protected function ownerRules(): array
    {
        return [
            'owner_type' => ['bail', 'nullable', 'required_with:owner_id', 'string', 'max:'.Owners::TYPE_LENGTH, Owners::typeRule()],
            'owner_id' => ['bail', 'nullable', 'required_with:owner_type', 'string', 'max:'.Owners::ID_LENGTH],
        ];
    }

    /**
     * The owner named by `owner_type` and `owner_id`, or null for none.
     */
    protected function owner(): ?Model
    {
        if ($this->ownerResolved) {
            return $this->resolvedOwner;
        }

        /** @var array{owner_type?: string|null, owner_id?: string|null} $pair */
        $pair = Validator::validate(Arr::only($this->all(), ['owner_type', 'owner_id']), $this->ownerRules());

        $type = $pair['owner_type'] ?? null;
        $id = $pair['owner_id'] ?? null;
        $owner = null;

        if ($type !== null && $id !== null) {
            $owner = Owners::find($type, $id) ?? $this->refuseOwner();
        }

        $this->resolvedOwner = $owner;
        $this->ownerResolved = true;

        return $owner;
    }

    /**
     * Refuse a well-formed owner that does not exist, exactly as an
     * unauthorized caller is refused on this surface.
     */
    abstract protected function refuseOwner(): never;
}
