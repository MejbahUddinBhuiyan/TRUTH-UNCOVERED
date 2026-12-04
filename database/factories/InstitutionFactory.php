<?php

namespace Database\Factories;

use App\Enums\InstitutionCategory;
use App\Models\Institution;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Institution>
 */
class InstitutionFactory extends Factory
{
    protected $model = Institution::class;

    public function definition(): array
    {
        $division = fake()->randomElement(array_keys(config('bangladesh.divisions')));
        $district = fake()->randomElement(config('bangladesh.divisions.'.$division));

        return [
            'name' => 'Fictional '.fake()->unique()->words(2, true).' Office',
            'category' => fake()->randomElement(InstitutionCategory::cases()),
            'division' => $division,
            'district' => $district,
            'description' => 'Imaginary institution used for testing.',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
