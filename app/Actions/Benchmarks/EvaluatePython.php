<?php

namespace App\Actions\Benchmarks;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

class EvaluatePython
{
    /** @return list<array{name: string, passed: bool, message: string}> */
    public function handle(string $script, string $taskKey): array
    {
        $fixtures = json_decode(File::get(resource_path('benchmark_python_fixtures.json')), false, flags: JSON_THROW_ON_ERROR);
        $native = config('benchmarks.python_sandbox') === 'native';
        if ($native && PHP_OS_FAMILY !== 'Darwin') {
            throw new RuntimeException('The native Python sandbox requires macOS.');
        }
        $results = [];
        foreach ($fixtures->{$taskKey} as $case) {
            $name = 'bench-python-'.Str::uuid();
            try {
                $result = Process::timeout(8)->input(json_encode([
                    'candidate' => $script, 'input' => $case->input,
                ], JSON_THROW_ON_ERROR))->run($native ? [
                    config('benchmarks.python'), '-I', '-B', resource_path('benchmark_python.py'), '--native',
                ] : [
                    config('benchmarks.docker'), 'run', '--rm', '--pull=never', '-i', '--name', $name,
                    '--network=none', '--read-only', '--cap-drop=ALL', '--security-opt=no-new-privileges',
                    '--pids-limit=16', '--memory=128m', '--memory-swap=128m', '--cpus=1',
                    '--user=65534:65534', '--tmpfs=/tmp:rw,noexec,nosuid,size=8m',
                    config('benchmarks.python_image'), 'python', '-I', '-B', '-c',
                    File::get(resource_path('benchmark_python.py')),
                ]);
            } catch (ProcessTimedOutException) {
                $results[] = ['name' => $case->name, 'passed' => false, 'message' => 'Python sandbox exceeded the time limit'];

                continue;
            } finally {
                // A killed Docker client does not necessarily stop its container.
                if (! $native) {
                    Process::timeout(3)->run([config('benchmarks.docker'), 'rm', '-f', $name]);
                }
            }

            if (! $result->successful()) {
                throw new RuntimeException($native
                    ? 'Python sandbox unavailable. Check BENCH_PYTHON and macOS sandbox-exec.'
                    : 'Python sandbox unavailable. Start Docker and pull the configured BENCH_PYTHON_IMAGE (default: python:3.12-alpine).');
            }
            $response = json_decode($result->output());
            if (! $response instanceof \stdClass || (! property_exists($response, 'output') && ! isset($response->error))) {
                throw new RuntimeException('Python sandbox returned an invalid response.');
            }
            $passed = ! isset($response->error) && $this->matches($response->output, $case->expected);
            $results[] = [
                'name' => $case->name, 'passed' => $passed,
                'message' => $response->error ?? ($passed ? 'Matched expected output' : 'Output differs from expected result'),
            ];
        }

        return $results;
    }

    private function matches(mixed $actual, mixed $expected): bool
    {
        if (is_object($actual) && is_object($expected)) {
            $actual = (array) $actual;
            $expected = (array) $expected;
            ksort($actual);
            ksort($expected);
        } elseif (is_object($actual) || is_object($expected)) {
            return false;
        }
        if (! is_array($actual) || ! is_array($expected)) {
            return $actual === $expected;
        }
        if (count($actual) !== count($expected) || array_is_list($actual) !== array_is_list($expected)) {
            return false;
        }
        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $actual) || ! $this->matches($actual[$key], $value)) {
                return false;
            }
        }

        return true;
    }
}
