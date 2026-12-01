<?php

namespace App\Actions\Benchmarks;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

class EvaluateSwe
{
    /** @return list<array{name: string, passed: bool, message: string}> */
    public function handle(string $patch, string $taskKey): array
    {
        $task = config('benchmarks.tasks.'.$taskKey);
        if (! is_array($task) || ($task['language'] ?? null) !== 'swe') {
            throw new RuntimeException('Unknown patch task.');
        }

        $native = config('benchmarks.python_sandbox') === 'native';
        if ($native && PHP_OS_FAMILY !== 'Darwin') {
            throw new RuntimeException('The native SWE sandbox requires macOS.');
        }

        $name = 'bench-swe-'.Str::uuid();
        $payload = json_encode([
            'patch' => $patch, 'repo' => $task['repo'], 'tests' => $task['tests'],
        ], JSON_THROW_ON_ERROR);

        try {
            $result = Process::timeout((int) config('benchmarks.swe_timeout', 60))->input($payload)->run($native ? [
                config('benchmarks.python'), '-I', '-B', resource_path('benchmark_swe.py'), '--native',
            ] : [
                config('benchmarks.docker'), 'run', '--rm', '--pull=never', '-i', '--name', $name,
                '--network=none', '--read-only', '--cap-drop=ALL', '--security-opt=no-new-privileges',
                '--pids-limit=16', '--memory=128m', '--memory-swap=128m', '--cpus=1',
                '--user=65534:65534', '--tmpfs=/tmp:rw,noexec,nosuid,size=8m',
                config('benchmarks.python_image'), 'python', '-I', '-B', '-c',
                File::get(resource_path('benchmark_swe.py')),
            ]);
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('The SWE sandbox exceeded the time limit.');
        } finally {
            // A killed Docker client does not necessarily stop its container.
            if (! $native) {
                Process::timeout(3)->run([config('benchmarks.docker'), 'rm', '-f', $name]);
            }
        }

        if (! $result->successful()) {
            throw new RuntimeException($native
                ? 'SWE sandbox unavailable. Check BENCH_PYTHON and macOS sandbox-exec.'
                : 'SWE sandbox unavailable. Start Docker and pull the configured BENCH_PYTHON_IMAGE (default: python:3.12-alpine).');
        }

        $response = json_decode($result->output());
        if (! $response instanceof stdClass) {
            throw new RuntimeException('SWE sandbox returned an invalid response.');
        }
        if (isset($response->error)) {
            throw new RuntimeException(is_string($response->error) && $response->error !== ''
                ? mb_substr($response->error, 0, 250)
                : 'The patch could not be applied.');
        }
        if (! is_array($response->results ?? null)) {
            throw new RuntimeException('SWE sandbox returned no test results.');
        }

        $results = [];
        foreach ($response->results as $case) {
            if (! is_object($case) || ! is_string($case->name ?? null) || ! is_bool($case->passed ?? null)) {
                throw new RuntimeException('SWE sandbox returned an invalid test result.');
            }
            $results[] = [
                'name' => mb_substr($case->name, 0, 200),
                'passed' => $case->passed,
                'message' => is_string($case->message ?? null) ? mb_substr($case->message, 0, 250) : 'No result message',
            ];
        }

        if ($results === []) {
            throw new RuntimeException('The task defines no hidden tests.');
        }

        return $results;
    }
}
