<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;

/**
 * @extends Factory<VirtualServerModel>
 */
final class VirtualServerFactory extends Factory
{
    protected $model = VirtualServerModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $name = fake()->unique()->sentence(2),
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'tools' => [],
            'concrete_agents' => [],
        ];
    }

    /**
     * Make the server one of this owner's.
     */
    public function ownedBy(Model $owner): self
    {
        /** @var int|string $id */
        $id = $owner->getKey();

        return $this->state([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => (string) $id,
        ]);
    }

    /**
     * Give the server a published first instructions version.
     */
    public function published(string $content = 'Use the tools this server offers.'): self
    {
        return $this->afterCreating(function (VirtualServerModel $server) use ($content): void {
            $version = $server->versions()->create(['version' => 1, 'content' => $content]);

            $server->published_version_id = (string) $version->getKey();
            $server->save();
        });
    }
}
