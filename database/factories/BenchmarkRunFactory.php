<?php

namespace Database\Factories;

use App\Models\BenchmarkRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BenchmarkRun> */
class BenchmarkRunFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'workspace' => fake()->uuid(), 'model_key' => 'reference', 'model_name' => 'Reference SQL',
            'model_id' => 'reference-sql-v1', 'provider' => 'Built-in', 'task' => 'revenue', 'status' => 'queued',
        ];
    }
}
