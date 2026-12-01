<?php

use App\Actions\Benchmarks\ListOllamaModels;
use App\Actions\Benchmarks\MtplxClient;
use App\Actions\Benchmarks\OmlxClient;
use App\Jobs\EvaluateBenchmark;
use App\Models\BenchmarkRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::bench')] class extends Component
{
    use WithPagination;

    private const SECTIONS = ['overview' => 'Overview', 'leaderboard' => 'Leaderboard', 'runs' => 'Benchmark runs', 'tasks' => 'Task library', 'providers' => 'Providers'];

    private const SORT_COLUMNS = [
        'model' => 'model_name', 'runs' => 'runs', 'latency' => 'latency',
        'cost' => 'cost', 'accuracy' => 'accuracy',
    ];

    private const LEVEL_ORDER = ['Easy' => 0, 'Medium' => 1, 'Hard' => 2, 'Expert' => 3];

    #[Url(as: 'view', history: true)]
    public string $section = 'overview';

    #[Url(as: 'workspace')]
    public string $source = 'auto';

    #[Url]
    public int $days = 7;

    #[Url(as: 'sort', history: true)]
    public string $sortBy = 'accuracy';

    public string $sortDir = 'desc';

    public string $search = '';

    public string $taskFilter = '';

    public string $model = 'reference';

    public string $ollamaModel = '';

    /** @var list<string> */
    public array $ollamaModels = [];

    public bool $ollamaLoaded = false;

    public ?string $ollamaError = null;

    public string $omlxModel = '';

    /** @var list<string> */
    #[Locked]
    public array $omlxModels = [];

    #[Locked]
    public ?string $omlxError = null;

    public string $mtplxModel = '';

    /** @var list<string> */
    #[Locked]
    public array $mtplxModels = [];

    #[Locked]
    public ?string $mtplxError = null;

    public string $task = 'revenue';

    public bool $showLaunch = false;

    public bool $showDetail = false;

    public ?int $detailId = null;

    private function personalWorkspace(): string
    {
        if (auth()->check()) {
            return 'user-'.auth()->id();
        }

        return 'guest-'.session()->remember('bench_guest', fn (): string => (string) Str::uuid());
    }

    private function workspace(): string
    {
        if ($this->source === 'sample' || ($this->source === 'auto' && ! BenchmarkRun::where('workspace', $this->personalWorkspace())->exists())) {
            return 'sample';
        }

        return $this->personalWorkspace();
    }

    public function navigate(string $section): void
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);
        $this->section = $section;
        $this->reset('search', 'taskFilter');
        $this->resetPage();
    }

    public function sortLeaderboard(string $column): void
    {
        abort_unless(isset(self::SORT_COLUMNS[$column]), 404);

        $this->sortDir = $this->sortBy === $column && $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;
    }

    public function updated(string $property): void
    {
        if ($property === 'model' && $this->showLaunch && $this->model === 'omlx' && $this->canUseProvider('oMLX')) {
            $this->refreshOmlxModels();
        }
        if ($property === 'model' && $this->showLaunch && $this->model === 'mtplx' && $this->canUseProvider('MTPLX')) {
            $this->refreshMtplxModels();
        }
        if (in_array($property, ['search', 'taskFilter', 'source', 'days'], true)) {
            $this->resetPage();
        }
    }

    public function newBenchmark(?string $task = null): void
    {
        $this->resetValidation();
        if ($task !== null && array_key_exists($task, config('benchmarks.tasks'))) {
            $this->task = $task;
        }
        $this->showLaunch = true;
        if ($this->model === 'omlx' && $this->canUseProvider('oMLX')) {
            $this->refreshOmlxModels();
        }
        if ($this->model === 'mtplx' && $this->canUseProvider('MTPLX')) {
            $this->refreshMtplxModels();
        }
    }

    private function syncOllamaSelection(): void
    {
        if ($this->ollamaModel === '') {
            $this->ollamaModel = (string) config('benchmarks.models.ollama.id');
        }
    }

    private function ensureOllamaModels(bool $force = false): void
    {
        $this->syncOllamaSelection();
        if ($this->ollamaLoaded && ! $force) {
            return;
        }

        $this->ollamaLoaded = true;
        $this->ollamaError = null;

        try {
            $models = $force
                ? app(ListOllamaModels::class)->refresh()
                : app(ListOllamaModels::class)->handle();
            $this->ollamaModels = $models;
            if (! in_array($this->ollamaModel, $models, true)) {
                $this->ollamaModel = $models[0];
            }
        } catch (RuntimeException $failure) {
            $this->ollamaModels = [$this->ollamaModel];
            $this->ollamaError = $failure->getMessage();
        }
    }

    public function refreshOllamaModels(): void
    {
        $this->ensureOllamaModels(force: true);
    }

    public function refreshOmlxModels(): void
    {
        abort_unless($this->canUseProvider('oMLX'), 403);
        $this->resetValidation('omlxModel');
        $this->omlxError = null;
        try {
            $this->omlxModels = app(OmlxClient::class)->models();
            if (! in_array($this->omlxModel, $this->omlxModels, true)) {
                $this->omlxModel = $this->omlxModels[0];
            }
        } catch (RuntimeException $failure) {
            $this->omlxModels = [];
            $this->omlxModel = '';
            $this->omlxError = $failure->getMessage();
        }
    }

    public function refreshMtplxModels(): void
    {
        abort_unless($this->canUseProvider('MTPLX'), 403);
        $this->resetValidation('mtplxModel');
        $this->mtplxError = null;
        try {
            $this->mtplxModels = app(MtplxClient::class)->models();
            if (! in_array($this->mtplxModel, $this->mtplxModels, true)) {
                $this->mtplxModel = $this->mtplxModels[0];
            }
        } catch (RuntimeException $failure) {
            $this->mtplxModels = [];
            $this->mtplxModel = '';
            $this->mtplxError = $failure->getMessage();
        }
    }

    private function canUseProvider(string $provider): bool
    {
        if ($provider === 'Built-in' || auth()->user()?->hasVerifiedEmail()) {
            return true;
        }

        return in_array($provider, ['Ollama', 'oMLX', 'MTPLX', 'OpenCode'], true) && app()->environment('local') && in_array(request()->ip(), ['127.0.0.1', '::1'], true);
    }

    public function launch(): void
    {
        $this->validate([
            'model' => ['required', Rule::in(array_keys(config('benchmarks.models')))],
            'task' => ['required', Rule::in(array_keys(config('benchmarks.tasks')))],
        ]);
        $model = config('benchmarks.models.'.$this->model);
        if ($model['provider'] === 'Ollama') {
            $this->syncOllamaSelection();
            if ($this->ollamaModels !== [] && ! in_array($this->ollamaModel, $this->ollamaModels, true)) {
                $this->addError('ollamaModel', 'Select one of the installed Ollama models.');

                return;
            }
            $model['id'] = $this->ollamaModel;
            $model['name'] = $this->ollamaModel;
        }
        if (! $this->canUseProvider($model['provider'])) {
            $this->addError('model', 'Sign in with a verified account to run a local or cloud model.');

            return;
        }
        if ($model['provider'] === 'oMLX') {
            if (! in_array($this->omlxModel, $this->omlxModels, true)) {
                $this->addError('omlxModel', 'Select an available oMLX chat model.');

                return;
            }
            $model['id'] = $this->omlxModel;
            $model['name'] = $this->omlxModel;
        }
        if ($model['provider'] === 'MTPLX') {
            if (! in_array($this->mtplxModel, $this->mtplxModels, true)) {
                $this->addError('mtplxModel', 'Select an available MTPLX chat model.');

                return;
            }
            $model['id'] = $this->mtplxModel;
            $model['name'] = $this->mtplxModel;
        }
        if ($model['provider'] === 'OpenRouter' && blank(config('benchmarks.openrouter_key'))) {
            $this->addError('model', 'Set BENCH_OPENROUTER_KEY on the server to enable cloud evaluations.');

            return;
        }
        $limitKey = 'bench-launch:'.(auth()->id() ?? request()->ip());
        if (! RateLimiter::attempt($limitKey, 8, fn (): bool => true, 60)) {
            $this->addError('model', 'Run limit reached. Try again in a minute.');

            return;
        }

        $run = BenchmarkRun::create([
            'workspace' => $this->personalWorkspace(), 'model_key' => $this->model, 'model_name' => $model['name'],
            'model_id' => $model['id'], 'provider' => $model['provider'], 'task' => $this->task,
        ]);
        if ($model['provider'] === 'Built-in') {
            EvaluateBenchmark::dispatchSync($run->id);
        } else {
            try {
                EvaluateBenchmark::dispatch($run->id);
            } catch (Throwable $exception) {
                report($exception);
                $run->update(['status' => 'failed', 'error' => 'The run could not be sent to the queue.']);
            }
        }
        $this->source = 'personal';
        $this->showLaunch = false;
        $this->navigate('runs');
        $this->inspect($run->id);
    }

    public function inspect(int $id): void
    {
        BenchmarkRun::where('workspace', $this->workspace())->findOrFail($id);
        $this->detailId = $id;
        $this->showDetail = true;
    }

    /** @return array<string, mixed> */
    public function with(): array
    {
        if ($this->showLaunch && $this->model === 'ollama') {
            $this->ensureOllamaModels();
        }

        $workspace = $this->workspace();
        $query = BenchmarkRun::query()->where('workspace', $workspace);
        $anchor = $workspace === 'sample' ? Carbon::parse((clone $query)->max('created_at') ?? now()) : now();
        $days = in_array($this->days, [7, 14, 30], true) ? $this->days : 7;
        $start = $anchor->copy()->startOfDay()->subDays($days - 1);
        $period = (clone $query)->where('created_at', '>=', $start);
        if (array_key_exists($this->taskFilter, config('benchmarks.tasks'))) {
            $period->where('task', $this->taskFilter);
        }
        $daily = (clone $period)->selectRaw('DATE(created_at) as day, COUNT(*) as runs, SUM(passed) as passed, SUM(checks) as checks, AVG(latency_ms) as latency, SUM(cost_usd) as cost')
            ->groupByRaw('DATE(created_at)')->get()->keyBy('day');
        $series = [];
        for ($day = 0; $day < $days; $day++) {
            $date = $start->copy()->addDays($day);
            $row = $daily->get($date->toDateString());
            $series[] = ['label' => $date->format('M j'), 'runs' => (int) ($row->runs ?? 0), 'accuracy' => ($row?->checks > 0 ? $row->passed / $row->checks * 100 : 0), 'latency' => (float) ($row->latency ?? 0), 'cost' => (float) ($row->cost ?? 0)];
        }
        $totals = (clone $period)->selectRaw('COUNT(*) as runs, SUM(passed) as passed, SUM(checks) as checks, AVG(latency_ms) as latency, SUM(cost_usd) as cost, COUNT(cost_usd) as priced, COUNT(DISTINCT model_id) as models')->first();
        $sortColumn = self::SORT_COLUMNS[$this->sortBy] ?? self::SORT_COLUMNS['accuracy'];
        $sortDirection = in_array($this->sortDir, ['asc', 'desc'], true) ? $this->sortDir : 'desc';
        $ranking = (clone $period)->where('status', 'completed')->where('provider', '!=', 'Built-in')
            ->select('model_key', 'model_id', 'model_name', 'provider')
            ->selectRaw('COUNT(*) as runs, 100.0 * SUM(passed) / SUM(checks) as accuracy, AVG(latency_ms) as latency, SUM(cost_usd) as cost, COUNT(cost_usd) as priced')
            ->groupBy('model_key', 'model_id', 'model_name', 'provider')
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('accuracy', 'desc')->orderBy('latency')->orderBy('model_name')->get();
        $runs = (clone $period)->when($this->search !== '', function ($builder): void {
            $builder->whereLike('model_name', '%'.$this->search.'%');
        })->latest()->latest('id');
        $section = array_key_exists($this->section, self::SECTIONS) ? $this->section : 'overview';
        $tasks = collect(config('benchmarks.tasks'))
            ->sortBy(fn (array $task): array => [
                self::LEVEL_ORDER[$task['level'] ?? 'Medium'] ?? 4,
                strtolower($task['name']),
            ])
            ->all();

        return [
            'current' => $section, 'sectionName' => self::SECTIONS[$section], 'sample' => $workspace === 'sample',
            'canUseSelection' => $this->canUseProvider(config('benchmarks.models.'.$this->model.'.provider', '')),
            'models' => config('benchmarks.models'), 'tasks' => $tasks,
            'ollamaModels' => $this->ollamaModels, 'ollamaError' => $this->ollamaError,
            'sortBy' => $this->sortBy, 'sortDir' => $this->sortDir,
            'series' => $series, 'ranking' => $ranking, 'totals' => $totals,
            'runs' => $section === 'runs' ? $runs->paginate(12) : $runs->limit(5)->get(),
            'detail' => $this->showDetail && $this->detailId ? (clone $query)->find($this->detailId) : null,
            'pending' => $workspace !== 'sample' && (clone $query)->whereIn('status', ['queued', 'running'])->exists(),
        ];
    }
};
