<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;

/**
 * @extends Factory<VirtualAgentModel>
 */
final class VirtualAgentFactory extends Factory
{
    protected $model = VirtualAgentModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $name = fake()->unique()->sentence(2),
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'provider' => null,
            'model' => null,
            'settings' => null,
            'tools' => [],
            'concrete_sub_agents' => [],
        ];
    }

    /**
     * Make the agent one of this owner's.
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
     * Give the agent a published first prompt version.
     */
    public function published(string $content = 'You are a helpful assistant.'): self
    {
        return $this->afterCreating(function (VirtualAgentModel $agent) use ($content): void {
            $version = $agent->versions()->create(['version' => 1, 'content' => $content]);

            $agent->published_version_id = (string) $version->getKey();
            $agent->save();
        });
    }
}
