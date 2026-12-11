<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A host's owner of virtual agents (a workspace, say), on the workbench's
 * `organizations` table. It has no policy of its own: a test decides who may
 * `view` or `update` one with `Gate::define()`, so each combination of the
 * owner's rule and a scoped grant can be set up.
 *
 * @property string $id
 * @property string $name
 * @property string $slug
 */
#[Fillable(['name', 'slug'])]
final class OwnerModel extends Model
{
    use HasUlids;

    protected $table = 'organizations';
}
