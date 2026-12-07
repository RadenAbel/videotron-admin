<?php

namespace Database\Factories;

use App\Models\VideoProcessor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VideoProcessor>
 */
class VideoProcessorFactory extends Factory
{
    public function definition(): array
    {
        // 1..65279 -> 10.101.0.1 s/d 10.101.254.255 (tidak pernah network/broadcast)
        $n = fake()->unique()->numberBetween(1, 65279);

        return [
            'name' => 'Videotron '.fake()->streetName(),
            'location' => fake()->address(),
            'ip_address' => '10.101.'.intdiv($n, 256).'.'.($n % 256),
            'port' => fake()->optional()->numberBetween(1024, 65535),
            'brand' => fake()->randomElement(array_keys(config('videotron.brands'))),
            'notes' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}