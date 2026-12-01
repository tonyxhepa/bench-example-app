<?php

use App\Jobs\EvaluateBenchmark;
use App\Models\BenchmarkRun;
use Illuminate\Queue\MaxAttemptsExceededException;

test('queue reservations outlast benchmark workers even for slower model settings', function (int $timeout) {
    config(['benchmarks.worker_timeout' => $timeout]);
    $queue = require config_path('queue.php');
    $job = new EvaluateBenchmark(1);
    foreach (['database', 'redis', 'beanstalkd'] as $connection) {
        expect($queue['connections'][$connection]['retry_after'])->toBeGreaterThan($job->timeout);
    }
})->with([260, 680]);

test('a second worker cannot reclaim a benchmark after the former ninety second limit', function () {
    $queueConfig = require config_path('queue.php');
    config(['queue.connections.database' => $queueConfig['connections']['database']]);
    $queue = app('queue')->connection('database');
    $queue->push(new EvaluateBenchmark(1));
    $first = $queue->pop();
    expect($first)->not->toBeNull();
    $this->travel(91)->seconds();
    expect($queue->pop())->toBeNull();
    $first->delete();
});

test('reservation failures explain the cause and do not overwrite completed runs', function () {
    $run = BenchmarkRun::factory()->create(['status' => 'running']);
    $job = new EvaluateBenchmark($run->id);
    $job->failed(new MaxAttemptsExceededException);
    expect($run->fresh()->error)->toContain('queue reservation expired');
    $run->update(['status' => 'completed', 'error' => null]);
    $job->failed(new MaxAttemptsExceededException);
    expect($run->fresh()->status)->toBe('completed')->and($run->fresh()->error)->toBeNull();
});
