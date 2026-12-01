<?php

namespace Database\Factories;

use App\Enums\AdminScreen;
use App\Models\AdminRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminRole>
 */
class AdminRoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word().'担当',
            'screens' => [AdminScreen::Orders->value, AdminScreen::Shipments->value],
        ];
    }

    /**
     * @param  list<AdminScreen>  $screens
     */
    public function screens(array $screens): static
    {
        return $this->state(fn (array $attributes) => ['screens' => array_map(fn (AdminScreen $screen): string => $screen->value, $screens)]);
    }
}
