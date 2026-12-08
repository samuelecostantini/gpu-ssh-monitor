<?php

namespace Database\Factories;

use App\Models\Host;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Host>
 */
class HostFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Host>
     */
    protected $model = Host::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'host' => fake()->ipv4(),
            'port' => 22,
            'user' => fake()->userName(),
            'password' => fake()->password(16),
            'use_sudo' => false,
        ];
    }
}
