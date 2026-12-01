<?php

use App\Actions\Benchmarks\GenerateSolution;
use App\Models\BenchmarkRun;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('a local guest can score an installed MTPLX chat model and inspect usage', function () {
    app()->detectEnvironment(fn (): string => 'local');
    config(['benchmarks.mtplx_url' => 'http://localhost:8800/v1/', 'benchmarks.mtplx_key' => 'local-test-key']);
    $sql = config('benchmarks.tasks.occupancy.solution');
    Http::preventStrayRequests();
    Http::fake([
        'http://localhost:8800/v1/models' => Http::response(['data' => [
            ['id' => 'embedding', 'model_type' => 'embedding'],
            ['id' => 'first', 'model_type' => 'vlm'],
            ['id' => 'local/qwen', 'model_type' => 'llm'],
        ]]),
        'http://localhost:8800/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['reasoning_content' => 'draft', 'content' => $sql]]],
            'usage' => ['prompt_tokens' => 85, 'completion_tokens' => 120],
        ]),
    ]);

    Livewire::test('pages::benchmarks')->call('newBenchmark', 'occupancy')->set('model', 'mtplx')
        ->assertSee('Installed MTPLX chat model')->assertSet('mtplxModels', ['first', 'local/qwen'])
        ->set('mtplxModel', 'local/qwen')->call('launch')->assertHasNoErrors()->assertSee('Matched expected rows');

    $run = BenchmarkRun::sole();
    expect($run->provider)->toBe('MTPLX')->and($run->model_name)->toBe('local/qwen')
        ->and($run->model_id)->toBe('local/qwen')->and($run->passed)->toBe(4)->and($run->checks)->toBe(4)
        ->and($run->input_tokens)->toBe(85)->and($run->output_tokens)->toBe(120)->and($run->cost_usd)->toBe(0.0);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer local-test-key'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['model'] === 'local/qwen'
        && $request['stream'] === false && $request['chat_template_kwargs']['enable_thinking'] === false
        && $request['max_tokens'] === 4096 && $request->hasHeader('Authorization', 'Bearer local-test-key') && str_contains($request['messages'][1]['content'], 'CREATE TABLE bookings'));
});

test('an unavailable MTPLX catalog blocks launch until refresh succeeds', function (mixed $payload, int $status, string $message) {
    config(['benchmarks.mtplx_url' => 'http://localhost:8800', 'benchmarks.mtplx_key' => null]);
    Http::preventStrayRequests();
    Http::fake([
        'http://localhost:8800/v1/models' => Http::sequence()->push($payload, $status)->push(['data' => [['id' => 'new-model']]]),
        'http://localhost:8800/v1/chat/completions' => Http::failedConnection(),
    ]);
    $component = Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->call('newBenchmark')->set('model', 'mtplx')->assertSee($message)
        ->call('launch')->assertHasErrors('mtplxModel');
    $this->assertDatabaseCount('benchmark_runs', 0);

    $component->call('refreshMtplxModels')->assertSet('mtplxModel', 'new-model')->assertDontSee($message)
        ->set('mtplxModel', 'unknown')->call('launch')->assertHasErrors('mtplxModel');
    $this->assertDatabaseCount('benchmark_runs', 0);
    $component->set('mtplxModel', 'new-model')->call('launch')->assertSee('Could not reach MTPLX');
    $this->assertDatabaseHas('benchmark_runs', ['status' => 'failed', 'checks' => 0]);
    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization'));
})->with([
    'empty catalog' => [['data' => []], 200, 'No chat models found'],
    'key required' => [[], 401, 'Check BENCH_MTPLX_KEY'],
    'wrong port returns HTML' => ['<html><body>Not Found</body></html>', 404, 'returned a non-JSON response'],
]);

test('a guest outside local development cannot discover or run MTPLX models', function () {
    Http::preventStrayRequests();
    Livewire::test('pages::benchmarks')->call('newBenchmark')->set('model', 'mtplx')
        ->call('launch')->assertHasErrors('model')->call('refreshMtplxModels')->assertForbidden();
    Http::assertNothingSent();
    $this->assertDatabaseCount('benchmark_runs', 0);
});

test('MTPLX generates Python using the task contract', function () {
    config(['benchmarks.mtplx_url' => 'http://localhost:8800/v1']);
    $script = config('benchmarks.tasks.py_schedule.solution');
    Http::preventStrayRequests();
    Http::fake(['http://localhost:8800/v1/chat/completions' => Http::response([
        'choices' => [['message' => ['content' => $script]]],
        'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 40],
    ])]);
    $run = new BenchmarkRun(['provider' => 'MTPLX', 'model_key' => 'mtplx', 'model_id' => 'local/python', 'task' => 'py_schedule']);
    $result = app(GenerateSolution::class)->handle($run);
    expect($result['solution'])->toBe(trim($script))->and($result['cost_usd'])->toBe(0);
    Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][0]['content'], 'Python 3')
        && $request['model'] === 'local/python');
});
