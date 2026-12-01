<?php

use App\Actions\Benchmarks\EvaluateSwe;
use App\Models\BenchmarkRun;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    config(['benchmarks.python_sandbox' => 'docker']);
});

function fakeSweSandbox(string $task, bool $passed = true, ?string $error = null): void
{
    $results = [];
    for ($case = 1; $case <= config('benchmarks.tasks.'.$task.'.cases'); $case++) {
        $results[] = [
            'name' => 'Case '.$case,
            'passed' => $passed,
            'message' => $passed ? 'Passed' : 'AssertionError: expected equal values',
        ];
    }

    Process::fake([
        '*docker*run*' => Process::result(json_encode($error ? ['error' => $error] : ['results' => $results])),
        '*docker*rm*' => Process::result(),
    ]);
}

test('SWE reference patches are applied and hidden tests are scored', function (string $task) {
    fakeSweSandbox($task);

    Livewire::test('pages::benchmarks')->call('newBenchmark', $task)->call('launch')
        ->assertHasNoErrors()->assertSee('Evaluated patch')->assertSee('Passed');

    $cases = config('benchmarks.tasks.'.$task.'.cases');
    $run = BenchmarkRun::sole();
    expect($run->status)->toBe('completed')->and($run->passed)->toBe($cases)
        ->and($run->checks)->toBe($cases);

    Process::assertRan(fn ($process): bool => in_array('--network=none', $process->command, true)
        && in_array('--read-only', $process->command, true)
        && in_array('--memory=128m', $process->command, true)
        && in_array('--cap-drop=ALL', $process->command, true)
        && str_contains(json_decode($process->input, true)['patch'], '--- a/')
        && str_contains(json_decode($process->input, true)['tests'], 'TestCase'));
})->with(['swe_retry', 'swe_cart']);

test('SWE model prompts describe the issue and repository without leaking hidden tests', function () {
    fakeSweSandbox('swe_cart');
    Http::preventStrayRequests();
    $patch = config('benchmarks.tasks.swe_cart.solution');
    Http::fake(['*/api/chat' => Http::response(['message' => ['content' => "```diff\n".$patch."\n```"]])]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('model', 'ollama')->set('task', 'swe_cart')->call('launch')->assertHasNoErrors();

    expect(BenchmarkRun::sole()->solution)->toBe(trim($patch));
    Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][0]['content'], 'unified diff patch')
        && str_contains($request['messages'][1]['content'], 'Issue:')
        && str_contains($request['messages'][1]['content'], '### cart.py')
        && str_contains($request['messages'][1]['content'], 'class Item:')
        && ! str_contains($request['messages'][1]['content'], 'CartTests'));
});

test('failing hidden tests are recorded as checks instead of a failed run', function () {
    fakeSweSandbox('swe_cart', false);

    Livewire::test('pages::benchmarks')->set('task', 'swe_cart')->call('launch')
        ->assertSee('AssertionError: expected equal values');

    $run = BenchmarkRun::sole();
    expect($run->status)->toBe('completed')->and($run->passed)->toBe(0)->and($run->checks)->toBe(4);
});

test('an unusable patch leaves an inspectable failure without a score', function () {
    fakeSweSandbox('swe_cart', true, 'Patch context does not match the repository');

    Livewire::test('pages::benchmarks')->set('task', 'swe_cart')->call('launch')
        ->assertSee('Patch context does not match the repository');

    $run = BenchmarkRun::sole();
    expect($run->status)->toBe('failed')->and($run->checks)->toBe(0);
});

test('missing patch sandboxes fail clearly', function () {
    Process::fake([
        '*docker*run*' => Process::result(exitCode: 125),
        '*docker*rm*' => Process::result(),
    ]);

    Livewire::test('pages::benchmarks')->set('task', 'swe_retry')->call('launch')
        ->assertSee('SWE sandbox unavailable');
    expect(BenchmarkRun::sole()->status)->toBe('failed')->and(BenchmarkRun::sole()->checks)->toBe(0);
});

test('invalid runner responses cannot be recorded as passing', function (string $output, string $message) {
    Process::fake([
        '*docker*run*' => Process::result($output),
        '*docker*rm*' => Process::result(),
    ]);

    expect(fn () => app(EvaluateSwe::class)->handle('patch', 'swe_cart'))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'not JSON' => ['not json', 'SWE sandbox returned an invalid response.'],
    'no results' => ['{}', 'SWE sandbox returned no test results.'],
    'empty results' => ['{"results":[]}', 'The task defines no hidden tests.'],
]);

test('an unknown patch task is rejected', function () {
    expect(fn () => app(EvaluateSwe::class)->handle('patch', 'revenue'))
        ->toThrow(RuntimeException::class, 'Unknown patch task.');
});

test('the native macOS sandbox evaluates every reference patch', function (string $task) {
    config(['benchmarks.python_sandbox' => 'native']);
    $results = app(EvaluateSwe::class)->handle(config('benchmarks.tasks.'.$task.'.solution'), $task);

    expect(array_column($results, 'passed'))->toBe(array_fill(0, config('benchmarks.tasks.'.$task.'.cases'), true));
})->with(['swe_retry', 'swe_cart'])->skip(PHP_OS_FAMILY !== 'Darwin', 'macOS sandbox-exec is required');
