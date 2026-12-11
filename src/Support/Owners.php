<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The owner of a Cortex record: any host model, named by `owner_type` (its
 * morph alias, or its class name when the host has no alias for it, D-022)
 * and `owner_id` (its route key, or else its key), and stored by its key.
 *
 * Owned records also carry an `owner_key`, `''` for no owner and
 * `{owner_type}:{owner_id}` otherwise, so one non-null column scopes their
 * unique indexes. A type may not contain `:`, which keeps the key
 * unambiguous, and the maximum lengths below keep the longest key within
 * the column and the (`owner_key`, `slug`) index within MySQL's utf8mb4
 * budget (D-023).
 */
final class Owners
{
    /**
     * The longest `owner_type` accepted.
     */
    public const int TYPE_LENGTH = 64;

    /**
     * The longest `owner_id` accepted.
     */
    public const int ID_LENGTH = 128;

    /**
     * The length of the stored `owner_key` column.
     */
    public const int KEY_LENGTH = 255;

    /**
     * What joins the type and the id in an `owner_key`.
     */
    public const string SEPARATOR = ':';

    /**
     * The model class an `owner_type` names: a morph alias, or an Eloquent
     * model class name. Null for anything else, a type containing the
     * separator included.
     *
     * @return class-string<Model>|null
     */
    public static function modelClass(string $type): ?string
    {
        if ($type === '' || str_contains($type, self::SEPARATOR)) {
            return null;
        }

        $class = Relation::getMorphedModel($type) ?? $type;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class;
    }

    /**
     * The owner a type and identifier name, by its route key first and then
     * by its key, or null when the type names no model or no row matches.
     */
    public static function find(string $type, int|string $id): ?Model
    {
        $class = self::modelClass($type);

        if ($class === null) {
            return null;
        }

        $model = new $class;

        if ($model->getRouteKeyName() !== $model->getKeyName()) {
            $owner = $class::query()->where($model->qualifyColumn($model->getRouteKeyName()), $id)->first();

            if ($owner !== null) {
                return $owner;
            }
        }

        return $class::query()->whereKey($id)->first();
    }

    /**
     * The `owner_key` of a stored type and id: `''` without an owner.
     */
    public static function key(?string $type, int|string|null $id): string
    {
        if ($type === null || $id === null) {
            return '';
        }

        return $type.self::SEPARATOR.$id;
    }

    /**
     * The `owner_key` records of this owner carry, `''` for none.
     */
    public static function keyFor(?Model $owner): string
    {
        if ($owner === null) {
            return '';
        }

        /** @var int|string $id */
        $id = $owner->getKey();

        return self::key($owner->getMorphClass(), (string) $id);
    }

    /**
     * The validation rule an `owner_type` must pass: no separator, and a
     * morph alias or an Eloquent model class name.
     *
     * @return Closure(string, mixed, Closure): void
     */
    public static function typeRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            if (str_contains($value, self::SEPARATOR)) {
                $fail('The owner type may not contain "'.self::SEPARATOR.'".');

                return;
            }

            if (self::modelClass($value) === null) {
                $fail('The owner type must be a morph alias or an Eloquent model class name.');
            }
        };
    }
}
