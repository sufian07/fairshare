<?php

namespace Database\Factories;

use App\Models\Technician;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Technician> */
class TechnicianFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->firstName(),
            'email' => fake()->unique()->userName().'@example.test',
            'daily_limit' => 3,
            'active' => true,
        ];
    }

    public function covering(string $area, string $skill): static
    {
        return $this->afterCreating(fn (Technician $technician) => $technician->coverages()->create(['area' => $area, 'skill' => $skill]));
    }
}
