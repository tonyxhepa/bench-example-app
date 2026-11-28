<?php

namespace App\Actions\Benchmarks;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class EvaluateSql
{
    /** @return list<array{name: string, passed: bool, message: string}> */
    public function handle(string $query, string $reference, ?string $taskKey = null): array
    {
        $table = config('benchmarks.tasks.'.$taskKey.'.table', 'orders');
        $payload = json_encode([
            'schema' => config('benchmarks.schemas.'.$table),
            'table' => $table,
            'task' => $taskKey,
            'reference' => $reference,
            'candidate' => $query,
        ], JSON_THROW_ON_ERROR);

        $result = Process::timeout(5)->input($payload)->run([
            config('benchmarks.python'), '-I', '-B', resource_path('benchmark_sql.py'),
        ]);

        if (! $result->successful()) {
            throw new RuntimeException('The SQL sandbox is unavailable. Check the configured Python 3.11+ executable.');
        }

        return json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
    }
}
