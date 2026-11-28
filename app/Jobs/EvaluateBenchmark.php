<?php

namespace App\Jobs;

use App\Actions\Benchmarks\EvaluateSql;
use App\Actions\Benchmarks\GenerateSolution;
use App\Models\BenchmarkRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class EvaluateBenchmark implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public int $runId)
    {
        // Local reasoning models can need more than a minute to finish their answer.
        $this->timeout = max((int) config('benchmarks.ollama_timeout'), (int) config('benchmarks.omlx_timeout')) + 20;
    }

    public function handle(GenerateSolution $generator, EvaluateSql $sandbox): void
    {
        if (! BenchmarkRun::whereKey($this->runId)->where('status', 'queued')->update(['status' => 'running'])) {
            return;
        }

        $run = BenchmarkRun::findOrFail($this->runId);
        $start = hrtime(true);
        try {
            $run->update($generator->handle($run));
            $results = $sandbox->handle($run->solution ?? '', config('benchmarks.tasks.'.$run->task.'.solution'), $run->task);
            $run->update([
                'results' => $results, 'status' => 'completed', 'checks' => count($results),
                'passed' => count(array_filter($results, fn (array $case): bool => $case['passed'])),
                'latency_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
            ]);
        } catch (RuntimeException $failure) {
            $run->update(['status' => 'failed', 'error' => $failure->getMessage() === '' ? 'Evaluation failed.' : mb_substr($failure->getMessage(), 0, 250)]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        BenchmarkRun::whereKey($this->runId)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => 'The evaluation worker stopped before the run completed.']);
    }
}
