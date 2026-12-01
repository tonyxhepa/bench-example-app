<?php

use App\Actions\Benchmarks\EvaluatePython;
use App\Models\BenchmarkRun;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    config(['benchmarks.python_sandbox' => 'docker']);
});

function fakePythonSandbox(string $task): void
{
    $fixtures = json_decode(file_get_contents(resource_path('benchmark_python_fixtures.json')))->{$task};
    $sequence = Process::sequence();
    foreach ($fixtures as $fixture) {
        $sequence->push(json_encode(['output' => $fixture->expected]));
    }
    Process::fake(['*docker*run*' => $sequence, '*docker*rm*' => Process::result()]);
}

test('Python reference runs are scored and displayed with their language', function (string $task) {
    fakePythonSandbox($task);
    Livewire::test('pages::benchmarks')->call('newBenchmark', $task)->call('launch')
        ->assertHasNoErrors()->assertSee('Evaluated Python')->assertSee('Matched expected output');
    $run = BenchmarkRun::sole();
    expect($run->status)->toBe('completed')->and($run->passed)->toBe(6)->and($run->checks)->toBe(6);
    Process::assertRan(fn ($process): bool => in_array('--network=none', $process->command, true)
        && in_array('--read-only', $process->command, true)
        && in_array('--memory=128m', $process->command, true)
        && in_array('--cap-drop=ALL', $process->command, true));
})->with(['py_schedule', 'py_intervals', 'py_ledger']);

test('Python model prompts and fenced answers use the Python contract', function () {
    fakePythonSandbox('py_schedule');
    Http::preventStrayRequests();
    $script = config('benchmarks.tasks.py_schedule.solution');
    Http::fake(['*/api/chat' => Http::response(['message' => ['content' => "```python\n".$script."\n```"]])]);
    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('model', 'ollama')->set('task', 'py_schedule')->call('launch')->assertHasNoErrors();
    expect(BenchmarkRun::sole()->solution)->toBe(trim($script));
    Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][0]['content'], 'Python 3 script')
        && ! str_contains($request['messages'][1]['content'], 'CREATE TABLE'));
});

test('missing Python containers fail clearly without a scored run', function () {
    Process::fake(['*docker*run*' => Process::result(exitCode: 125), '*docker*rm*' => Process::result()]);
    Livewire::test('pages::benchmarks')->set('task', 'py_schedule')->call('launch')->assertSee('Python sandbox unavailable');
    expect(BenchmarkRun::sole()->status)->toBe('failed')->and(BenchmarkRun::sole()->checks)->toBe(0);
});

test('Python scoring rejects wrong types and preserves script errors', function () {
    Process::fake(['*docker*run*' => Process::sequence()
        ->push('{"output": []}')
        ->push('{"output": []}')
        ->push('{"output": {"error": "cycle"}}')
        ->push('{"output": {"error": true}}')
        ->push('{"error": "Script exceeded the 2 second time limit"}')
        ->push('{"output": {}}'), '*docker*rm*' => Process::result()]);
    $results = app(EvaluatePython::class)->handle('print([])', 'py_schedule');
    expect(array_column($results, 'passed'))->toBe([false, false, true, false, false, false]);
    expect($results[4]['message'])->toBe('Script exceeded the 2 second time limit');
});

test('Python scoring accepts reordered object keys but rejects extra fields', function () {
    Process::fake(['*docker*run*' => Process::sequence()
        ->push('{"output":{"rejected":["two"],"balances":[["A",5],["B",5]]}}')
        ->push('{"output":{"balances":[["A",5],["B",5]],"rejected":["x"],"extra":true}}')
        ->push('{"error":"Script failed or exceeded resource limits"}')
        ->push('{"error":"Script failed or exceeded resource limits"}')
        ->push('{"error":"Script failed or exceeded resource limits"}')
        ->push('{"output":{"rejected":[],"balances":[]}}'), '*docker*rm*' => Process::result()]);
    $results = app(EvaluatePython::class)->handle('print([])', 'py_ledger');
    expect(array_column($results, 'passed'))->toBe([true, false, false, false, false, true]);
    Process::assertRanTimes(fn ($process): bool => in_array('rm', $process->command, true), 6);
});

test('invalid sandbox responses fail instead of recording a passing score', function () {
    Process::fake(['*docker*run*' => Process::result('not json'), '*docker*rm*' => Process::result()]);
    expect(fn () => app(EvaluatePython::class)->handle('print([])', 'py_schedule'))
        ->toThrow(RuntimeException::class, 'Python sandbox returned an invalid response.');
});

test('the native macOS sandbox evaluates every Python reference without Docker', function (string $task) {
    config(['benchmarks.python_sandbox' => 'native']);
    $results = app(EvaluatePython::class)->handle(config('benchmarks.tasks.'.$task.'.solution'), $task);
    expect($results)->toHaveCount(6);
    expect(array_column($results, 'passed'))->toBe(array_fill(0, 6, true));
})->with(['py_schedule', 'py_intervals', 'py_ledger'])->skip(PHP_OS_FAMILY !== 'Darwin', 'macOS sandbox-exec is required');
