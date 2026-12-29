<?php

namespace Database\Factories;

use App\Models\CustomCommand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomCommand>
 */
class CustomCommandFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<CustomCommand>
     */
    protected $model = CustomCommand::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'command' => 'echo hello',
        ];
    }
}
