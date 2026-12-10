<?php

namespace Database\Factories;

use App\Models\Host;
use App\Models\NotifiedGpu;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotifiedGpu>
 */
class NotifiedGpuFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<NotifiedGpu>
     */
    protected $model = NotifiedGpu::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'host_id' => Host::factory(),
            'pci_id' => '10DE:'.strtoupper(bin2hex(random_bytes(2))),
            'gpu_name' => 'GeForce RTX 4080',
            'notification_id' => fn () => NotifiedGpu::nextNotificationId(),
        ];
    }
}
