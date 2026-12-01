<?php

use App\Actions\Benchmarks\EvaluateSql;
use App\Jobs\EvaluateBenchmark;
use App\Models\BenchmarkRun;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

test('a guest can evaluate a reference solution and inspect the individual fixtures', function (string $task) {
    $component = Livewire::test('pages::benchmarks')
        ->call('newBenchmark', $task)
        ->assertSet('showLaunch', true)
        ->call('launch')
        ->assertHasNoErrors()
        ->assertSet('source', 'personal')
        ->assertSet('showDetail', true)
        ->assertSee('Matched expected rows');

    $run = BenchmarkRun::sole();
    expect($run->status)->toBe('completed')
        ->and($run->passed)->toBe(4)
        ->and($run->checks)->toBe(4)
        ->and($run->cost_usd)->toBe(0.0);

    $component->set('showDetail', false)->call('navigate', 'leaderboard')->assertSee('No ranked models yet');
})->with(['revenue', 'repeat', 'latest', 'ranking', 'coverage', 'streak', 'prerequisites', 'occupancy', 'critical_paths', 'median', 'sessions', 'booking_gaps']);

test('the evaluator scores incorrect results and rejects writes to fixtures', function (string $query, int $passed) {
    $results = app(EvaluateSql::class)->handle($query, config('benchmarks.tasks.revenue.solution'));
    expect(collect($results)->where('passed', true))->toHaveCount($passed);
})->with([
    'missing paid filter' => ['SELECT region, SUM(amount) FROM orders GROUP BY region ORDER BY SUM(amount) DESC, region', 2],
    'attempted write' => ['DELETE FROM orders', 0],
    'wrong number of columns on empty output' => ['SELECT region FROM orders WHERE 0', 0],
]);

test('advanced fixtures distinguish incomplete solutions from correct results', function (string $task, string $candidate, int $passed) {
    $results = app(EvaluateSql::class)->handle($candidate, config('benchmarks.tasks.'.$task.'.solution'), $task);
    expect(collect($results)->where('passed', true))->toHaveCount($passed);
    expect(collect($results)->pluck('message')->unique()->all())->each->toBeIn(['Result differs from expected rows', 'Matched expected rows']);
})->with([
    'one interval per room loses gaps' => [
        'coverage', 'SELECT room, MIN(starts), MAX(ends), COUNT(*) FROM bookings GROUP BY room ORDER BY room', 1,
    ],
    'direct edges miss indirect prerequisites' => [
        'prerequisites', 'SELECT dependent, prerequisite, 1 FROM dependencies ORDER BY dependent, prerequisite', 0,
    ],
    'rolling mean agrees with the median only on the sparse fixture' => [
        'median', <<<'SQL'
            WITH daily AS (SELECT customer, day, SUM(amount) AS total FROM purchases GROUP BY customer, day)
            SELECT customer, day, AVG(total) OVER (
                PARTITION BY customer ORDER BY day RANGE BETWEEN 6 PRECEDING AND CURRENT ROW
            ) FROM daily ORDER BY customer, day
            SQL,
        1,
    ],
]);

test('completed cloud evaluations record measured usage, pricing and pass rate', function (string $task, string $table) {
    config(['benchmarks.openrouter_key' => 'test-key']);
    Http::preventStrayRequests();
    Http::fake(['https://openrouter.ai/api/v1/chat/completions' => Http::response([
        'choices' => [['message' => ['content' => "```sql\n".config('benchmarks.tasks.'.$task.'.solution')."\n```"]]],
        'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
    ])]);
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::benchmarks')
        ->set('task', $task)->set('model', 'claude')->call('launch')->assertHasNoErrors()
        ->assertSee('Matched expected rows')->set('showDetail', false)
        ->call('navigate', 'leaderboard')->assertSee('100.0%');

    $run = BenchmarkRun::sole();
    expect($run->input_tokens)->toBe(100)->and($run->output_tokens)->toBe(50)
        ->and($run->cost_usd)->toBe(0.00105)->and($run->workspace)->toBe('user-'.$user->id);
    app()->call([new EvaluateBenchmark($run->id), 'handle']);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][1]['content'], 'CREATE TABLE '.$table.' ('));
})->with([['revenue', 'orders'], ['critical_paths', 'dependencies']]);

test('the rolling median run scores only the final Ollama query', function (string $draft, string $answer, int $passed) {
    $sql = $answer === 'reference' ? config('benchmarks.tasks.median.solution') : $answer;
    Http::preventStrayRequests();
    Http::fake(['*/api/chat' => Http::response(['message' => ['content' => $draft."\n```sql\n".$sql."\n```"]])]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('task', 'median')->set('model', 'ollama')->call('launch')->assertHasNoErrors();

    $run = BenchmarkRun::sole();
    expect($run->solution)->toBe($sql)
        ->and($run->checks)->toBe(4)
        ->and($run->passed)->toBe($passed);
})->with([
    'draft before a standalone closing tag' => ["SELECT 1;\n</think>", 'reference', 4],
    'incorrect final answer after a complete thinking block' => ['<think>Use the daily totals.</think>', "SELECT '</think>'", 0],
]);

test('Ollama reasoning without a final answer leaves an inspectable failure', function (string $content) {
    Http::preventStrayRequests();
    Http::fake(['*/api/chat' => Http::response(['message' => ['content' => $content]])]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('model', 'ollama')->call('launch')->assertSee('The provider returned no final SQL query.');

    $this->assertDatabaseHas('benchmark_runs', ['status' => 'failed', 'checks' => 0, 'solution' => null]);
})->with(['<think>Partial draft', "SELECT 1;\n</think>"]);

test('an unavailable local provider leaves an inspectable failure', function () {
    $user = User::factory()->create();
    config(['benchmarks.ollama_url' => 'http://localhost:11434']);
    Http::preventStrayRequests();
    Http::fake(['http://localhost:11434/api/chat' => Http::response(['error' => 'unknown model'], 404)]);

    Livewire::actingAs($user)->test('pages::benchmarks')->set('model', 'ollama')->call('launch')
        ->assertSee('Ollama declined the request')->assertSee('Failed');
    $this->assertDatabaseHas('benchmark_runs', ['status' => 'failed', 'checks' => 0, 'cost_usd' => null]);
});

test('a cloud run requires a verified account and configured credentials', function () {
    Queue::fake();
    config(['benchmarks.openrouter_key' => null]);
    Livewire::test('pages::benchmarks')->set('model', 'gpt')->call('launch')->assertHasErrors('model')
        ->assertSee('Sign in with a verified account');
    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('model', 'gpt')->call('launch')->assertHasErrors('model')->assertSee('Set BENCH_OPENROUTER_KEY');
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('benchmark_runs', 0);
});

test('invalid model and task choices cannot queue an evaluation', function () {
    Livewire::test('pages::benchmarks')->set('model', 'unknown')->set('task', 'unknown')->call('launch')
        ->assertHasErrors(['model', 'task']);
    $this->assertDatabaseCount('benchmark_runs', 0);
});

test('one workspace cannot inspect another workspace run', function () {
    $private = BenchmarkRun::factory()->create(['workspace' => 'private-workspace']);
    Livewire::test('pages::benchmarks')->set('source', 'personal')->call('inspect', $private->id)->assertNotFound();
});

test('rankings honor workspace, task and period filters and weight individual checks', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $model = BenchmarkRun::factory()->state([
        'workspace' => 'user-'.$user->id, 'model_key' => 'gpt', 'model_name' => 'GPT-4.1', 'model_id' => 'openai/gpt-4.1',
        'provider' => 'OpenRouter', 'status' => 'completed', 'passed' => 2, 'checks' => 4,
    ]);
    $model->create();
    $model->create(['passed' => 1, 'checks' => 1]);
    $model->create(['created_at' => now()->subDays(10), 'passed' => 0]);
    $model->create(['task' => 'repeat', 'passed' => 4]);
    $model->create(['workspace' => 'sample', 'passed' => 0]);

    Livewire::actingAs($user)->test('pages::benchmarks')->call('navigate', 'leaderboard')
        ->set('taskFilter', 'revenue')->assertSee('60.0%')
        ->set('days', 14)->assertSee('33.3%')
        ->set('source', 'sample')->assertSee('0.0%')->assertDontSee('33.3%');
});

test('leaderboard column headers reorder models and toggle direction', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $factory = BenchmarkRun::factory()->state([
        'workspace' => 'user-'.$user->id, 'provider' => 'OpenRouter', 'status' => 'completed', 'checks' => 4,
    ]);
    $factory->create(['model_key' => 'gpt', 'model_name' => 'GPT-4.1', 'model_id' => 'openai/gpt-4.1', 'passed' => 1, 'latency_ms' => 5000]);
    $factory->create(['model_key' => 'claude', 'model_name' => 'Claude Sonnet 4', 'model_id' => 'anthropic/claude-sonnet-4', 'passed' => 4, 'latency_ms' => 1000]);

    Livewire::actingAs($user)->test('pages::benchmarks')->call('navigate', 'leaderboard')
        ->assertSeeInOrder(['Claude Sonnet 4', 'GPT-4.1'])
        ->call('sortLeaderboard', 'latency')->assertSet('sortBy', 'latency')->assertSet('sortDir', 'asc')
        ->assertSeeInOrder(['Claude Sonnet 4', 'GPT-4.1'])
        ->call('sortLeaderboard', 'latency')->assertSet('sortDir', 'desc')
        ->assertSeeInOrder(['GPT-4.1', 'Claude Sonnet 4'])
        ->call('sortLeaderboard', 'model')->assertSet('sortBy', 'model')->assertSet('sortDir', 'asc')
        ->assertSeeInOrder(['Claude Sonnet 4', 'GPT-4.1']);
});

test('an unknown leaderboard sort column is rejected', function () {
    Livewire::test('pages::benchmarks')->call('sortLeaderboard', 'unknown')->assertNotFound();
});

test('a loopback guest can queue an installed model in local development', function () {
    app()->detectEnvironment(fn (): string => 'local');
    Queue::fake([EvaluateBenchmark::class]);
    Livewire::test('pages::benchmarks')->set('model', 'ollama')->call('launch')
        ->assertHasNoErrors()->assertSee('Waiting for a queue worker');

    $run = BenchmarkRun::sole();
    expect($run->provider)->toBe('Ollama')->and($run->status)->toBe('queued');
    Queue::assertPushed(EvaluateBenchmark::class, fn (EvaluateBenchmark $job): bool => $job->runId === $run->id);
});

test('OpenCode free models produce scored SQL with token usage and zero cost', function () {
    config(['benchmarks.opencode_binary' => 'bench-opencode-test']);
    Http::preventStrayRequests();
    $sql = config('benchmarks.tasks.revenue.solution');
    $events = [
        ['type' => 'reasoning', 'part' => ['text' => 'internal reasoning']],
        ['type' => 'text', 'part' => ['text' => "```sql\n".$sql."\n```"]],
        ['type' => 'step_finish', 'part' => ['tokens' => ['input' => 43, 'output' => 20, 'reasoning' => 5, 'cache' => ['read' => 2, 'write' => 1]]]],
    ];
    Process::fake(['*bench-opencode-test*' => Process::result(implode("\n", array_map('json_encode', $events)))]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('model', 'oc-mimo')->call('launch')->assertHasNoErrors()->assertSee('Matched expected rows');

    $run = BenchmarkRun::sole();
    expect($run->provider)->toBe('OpenCode')->and($run->model_id)->toBe('opencode/mimo-v2.6-flash-free')
        ->and($run->passed)->toBe(4)->and($run->input_tokens)->toBe(46)->and($run->output_tokens)->toBe(25)
        ->and($run->cost_usd)->toBe(0.0)->and($run->solution)->toBe($sql);
    Process::assertRan(fn ($process): bool => in_array('opencode/mimo-v2.6-flash-free', $process->command, true)
        && str_contains(end($process->command), 'CREATE TABLE orders'));
});

test('an OpenCode quota refusal fails the run without a scored result or paid fallback', function () {
    config(['benchmarks.opencode_binary' => 'bench-opencode-test']);
    Http::preventStrayRequests();
    Process::fake(['*bench-opencode-test*' => Process::result(
        output: '{"type":"error","error":{"status":429,"type":"provider.free-limit"}}',
        exitCode: 1,
    )]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('model', 'oc-deepseek')->call('launch')->assertSee('OpenCode free quota is exhausted');
    $this->assertDatabaseHas('benchmark_runs', ['status' => 'failed', 'provider' => 'OpenCode', 'checks' => 0, 'cost_usd' => null]);
    Http::assertNothingSent();
});

test('the launch dialog lists downloaded Ollama models and runs the selected one', function () {
    Http::preventStrayRequests();
    Http::fake([
        'http://127.0.0.1:11434/api/tags' => Http::response(['models' => [
            ['name' => 'qwen3.8:27b-mlx'],
            ['name' => 'inkling-2-mini:26b-a5b-nvfp4'],
            ['name' => 'inkling-2-mini:26b-a5b-nvfp4'],
        ]]),
        'http://127.0.0.1:11434/api/chat' => Http::response([
            'message' => ['content' => config('benchmarks.tasks.revenue.solution')],
            'prompt_eval_count' => 12, 'eval_count' => 7,
        ]),
    ]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->call('newBenchmark')->set('model', 'ollama')
        ->assertSet('ollamaModels', ['inkling-2-mini:26b-a5b-nvfp4', 'qwen3.8:27b-mlx'])
        ->assertSee('inkling-2-mini:26b-a5b-nvfp4')
        ->set('ollamaModel', 'inkling-2-mini:26b-a5b-nvfp4')
        ->call('launch')->assertHasNoErrors()->assertSee('Matched expected rows');

    $run = BenchmarkRun::sole();
    expect($run->provider)->toBe('Ollama')
        ->and($run->model_id)->toBe('inkling-2-mini:26b-a5b-nvfp4')
        ->and($run->model_name)->toBe('inkling-2-mini:26b-a5b-nvfp4');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/chat')
        && $request['model'] === 'inkling-2-mini:26b-a5b-nvfp4');
});

test('Ollama expert runs request enough output tokens and keep the worker alive', function () {
    Http::preventStrayRequests();
    Http::fake(['*/api/chat' => Http::response([
        'message' => ['content' => config('benchmarks.tasks.occupancy.solution')],
    ])]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->set('task', 'occupancy')->set('model', 'ollama')->call('launch')->assertHasNoErrors();

    $run = BenchmarkRun::sole();
    expect($run->passed)->toBe(4)
        ->and((new EvaluateBenchmark($run->id))->timeout)->toBeGreaterThan((int) config('benchmarks.ollama_timeout'));
    Http::assertSent(fn (Request $request): bool => $request['options']['num_predict'] === (int) config('benchmarks.ollama_max_tokens'));
});

test('a failed model listing keeps the configured Ollama model available', function () {
    config(['benchmarks.models.ollama.id' => 'configured:7b', 'benchmarks.models.ollama.name' => 'configured:7b']);
    Http::preventStrayRequests();
    Http::fake(['http://127.0.0.1:11434/api/tags' => Http::response([], 500)]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->call('newBenchmark')->set('model', 'ollama')
        ->assertSee('Ollama returned HTTP 500')
        ->assertSet('ollamaModel', 'configured:7b')
        ->assertSee('configured:7b');
});

test('an Ollama model outside the installed list cannot be queued', function () {
    Http::preventStrayRequests();
    Http::fake(['http://127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'installed:7b']]])]);

    Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->call('newBenchmark')->set('model', 'ollama')
        ->set('ollamaModel', 'not-installed:7b')
        ->call('launch')->assertHasErrors('ollamaModel');

    $this->assertDatabaseCount('benchmark_runs', 0);
});

test('refreshing the installed model list picks up newly downloaded models', function () {
    Http::preventStrayRequests();
    $sequence = Http::sequence()
        ->push(['models' => [['name' => 'before:7b']]])
        ->push(['models' => [['name' => 'after:7b']]]);
    Http::fake(['http://127.0.0.1:11434/api/tags' => $sequence]);

    $component = Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->call('newBenchmark')->set('model', 'ollama')
        ->assertSee('before:7b')->assertDontSee('after:7b');

    $component->call('refreshOllamaModels')
        ->assertSee('after:7b')->assertDontSee('before:7b');
});

test('a local guest can score an installed oMLX chat model and inspect usage', function () {
    app()->detectEnvironment(fn (): string => 'local');
    config(['benchmarks.omlx_url' => 'http://localhost:8800/v1/', 'benchmarks.omlx_key' => 'local-test-key']);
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

    Livewire::test('pages::benchmarks')->call('newBenchmark', 'occupancy')->set('model', 'omlx')
        ->assertSee('Installed oMLX chat model')->assertSet('omlxModels', ['first', 'local/qwen'])
        ->set('omlxModel', 'local/qwen')->call('launch')->assertHasNoErrors()->assertSee('Matched expected rows');

    $run = BenchmarkRun::sole();
    expect($run->provider)->toBe('oMLX')->and($run->model_name)->toBe('local/qwen')
        ->and($run->model_id)->toBe('local/qwen')->and($run->passed)->toBe(4)->and($run->checks)->toBe(4)
        ->and($run->input_tokens)->toBe(85)->and($run->output_tokens)->toBe(120)->and($run->cost_usd)->toBe(0.0);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer local-test-key'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['model'] === 'local/qwen'
        && $request->hasHeader('Authorization', 'Bearer local-test-key') && str_contains($request['messages'][1]['content'], 'CREATE TABLE bookings'));
});

test('an unavailable oMLX catalog blocks launch until refresh succeeds', function (mixed $payload, int $status, string $message) {
    config(['benchmarks.omlx_url' => 'http://localhost:8800', 'benchmarks.omlx_key' => null]);
    Http::preventStrayRequests();
    Http::fake([
        'http://localhost:8800/v1/models' => Http::sequence()->push($payload, $status)->push(['data' => [['id' => 'new-model']]]),
        'http://localhost:8800/v1/chat/completions' => Http::failedConnection(),
    ]);
    $component = Livewire::actingAs(User::factory()->create())->test('pages::benchmarks')
        ->call('newBenchmark')->set('model', 'omlx')->assertSee($message)
        ->call('launch')->assertHasErrors('omlxModel');
    $this->assertDatabaseCount('benchmark_runs', 0);

    $component->call('refreshOmlxModels')->assertSet('omlxModel', 'new-model')->assertDontSee($message)
        ->set('omlxModel', 'unknown')->call('launch')->assertHasErrors('omlxModel');
    $this->assertDatabaseCount('benchmark_runs', 0);
    $component->set('omlxModel', 'new-model')->call('launch')->assertSee('Could not reach oMLX');
    $this->assertDatabaseHas('benchmark_runs', ['status' => 'failed', 'checks' => 0]);
    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization'));
})->with([
    'empty catalog' => [['data' => []], 200, 'No chat models found'],
    'key required' => [[], 401, 'Check BENCH_OMLX_KEY'],
    'wrong port returns HTML' => ['<html><body>Not Found</body></html>', 404, 'returned a non-JSON response'],
]);

test('a guest outside local development cannot discover or run oMLX models', function () {
    Http::preventStrayRequests();
    Livewire::test('pages::benchmarks')->call('newBenchmark')->set('model', 'omlx')
        ->call('launch')->assertHasErrors('model')->call('refreshOmlxModels')->assertForbidden();
    Http::assertNothingSent();
    $this->assertDatabaseCount('benchmark_runs', 0);
});

test('new SQL challenges reject plausible incomplete algorithms', function (string $task, string $candidate) {
    $results = app(EvaluateSql::class)->handle($candidate, config('benchmarks.tasks.'.$task.'.solution'), $task);
    expect(collect($results)->where('passed', false)->count())->toBeGreaterThan(0);
})->with([
    'one session per customer ignores gaps' => ['sessions', 'SELECT customer, MIN(day), MAX(day), COUNT(DISTINCT day), SUM(amount) FROM purchases GROUP BY customer ORDER BY customer'],
    'previous end ignores nested bookings' => ['booking_gaps', 'WITH gaps AS (SELECT room, starts, LAG(ends) OVER (PARTITION BY room ORDER BY starts, id) AS prior_end FROM bookings) SELECT room, prior_end, starts, starts-prior_end FROM gaps WHERE starts > prior_end ORDER BY room, prior_end'],
]);

test('the task library and launch picker present tasks from easy to expert', function () {
    $names = collect(['Easy', 'Medium', 'Hard', 'Expert'])
        ->flatMap(fn (string $level) => collect(config('benchmarks.tasks'))
            ->where('level', $level)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->pluck('name'))
        ->all();

    Livewire::test('pages::benchmarks')
        ->call('navigate', 'tasks')->assertSeeInOrder($names)
        ->call('newBenchmark')->assertSeeInOrder($names);
});
