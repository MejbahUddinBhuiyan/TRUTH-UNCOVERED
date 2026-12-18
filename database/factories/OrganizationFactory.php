<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        return [
            'name' => 'Fictional '.fake()->unique()->words(3, true).' Authority',
            'name_bn' => 'কাল্পনিক কর্তৃপক্ষ '.fake()->unique()->numberBetween(1, 99999),
            'type' => 'government',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'contact_email' => 'contact-'.fake()->unique()->numberBetween(1, 99999).'@example.test',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
