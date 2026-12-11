<?php

namespace Database\Factories;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'code' => fake()->unique()->bothify('???##'),
            'name' => 'Cabang '.fake()->city(),
        ];
    }
}
