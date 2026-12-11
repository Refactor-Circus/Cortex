<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;

/**
 * @extends Factory<VirtualServerVersionModel>
 */
final class VirtualServerVersionFactory extends Factory
{
    protected $model = VirtualServerVersionModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'virtual_server_id' => VirtualServerModel::factory(),
            'version' => 1,
            'content' => fake()->paragraph(),
        ];
    }
}
