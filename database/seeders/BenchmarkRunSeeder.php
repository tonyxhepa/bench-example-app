<?php

namespace Database\Seeders;

use App\Models\BenchmarkRun;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

class BenchmarkRunSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            if (BenchmarkRun::where('workspace', 'sample')->exists()) {
                return;
            }

            $random = new Randomizer(new Mt19937(103));
            $models = config('benchmarks.models');
            $tasks = array_keys(config('benchmarks.tasks'));
            $qualities = ['claude' => 96, 'gpt' => 92, 'gemini' => 88, 'deepseek' => 83, 'ollama' => 76];
            $today = now();
            for ($day = 29; $day >= 0; $day--) {
                $volume = $random->getInt(3, 14) + intdiv(29 - $day, 3);
                $rows = [];
                for ($i = 0; $i < $volume; $i++) {
                    $key = $random->pickArrayKeys($qualities, 1)[0];
                    $model = $models[$key];
                    $passed = 0;
                    for ($j = 0; $j < 4; $j++) {
                        $passed += (int) ($random->getInt(1, 100) <= $qualities[$key]);
                    }
                    $date = $today->copy()->subDays($day)->startOfDay()->addSeconds($random->getInt(0, $day === 0 ? (int) floor($today->secondsSinceMidnight()) : 86399));
                    $input = $random->getInt(250, 650);
                    $output = $random->getInt(100, 1200);
                    $rows[] = [
                        'workspace' => 'sample', 'model_key' => $key, 'model_name' => $model['name'], 'model_id' => $model['id'],
                        'provider' => $model['provider'], 'task' => $tasks[$random->getInt(0, count($tasks) - 1)],
                        'status' => 'completed', 'checks' => 4, 'passed' => $passed, 'latency_ms' => $random->getInt(620, 4300),
                        'cost_usd' => ($model['input'] * $input + $model['output'] * $output) / 1_000_000,
                        'input_tokens' => $input, 'output_tokens' => $output, 'created_at' => $date, 'updated_at' => $date,
                    ];
                }
                BenchmarkRun::insert($rows);
            }
        });
    }
}
