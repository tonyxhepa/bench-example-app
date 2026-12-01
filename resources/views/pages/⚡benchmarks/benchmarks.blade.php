<div class="bench-shell" x-data="{ menu: false }" @keydown.escape.window="menu = false" @if($pending) wire:poll.3s @elseif(! $sample && in_array($current, ['overview', 'leaderboard', 'runs'])) wire:poll.15s.visible @endif>
    <button x-cloak x-show="menu" class="mobile-scrim" @click="menu = false" aria-label="Close navigation"></button>
    <aside class="bench-sidebar" :class="{ 'is-open': menu }">
        <a class="brand" href="{{ route('home') }}"><img src="{{ asset('benchlab.svg') }}" alt="" width="34" height="34"><span>BenchLab</span></a>
        <div class="sidebar-content">
            @foreach(['Workspace' => ['overview' => ['Overview', 'squares-2x2'], 'runs' => ['Benchmark runs', 'command-line'], 'leaderboard' => ['Leaderboard', 'trophy']], 'Library' => ['tasks' => ['Task library', 'rectangle-stack'], 'providers' => ['Model providers', 'cpu-chip']]] as $group => $items)
                <div class="nav-group"><h2>{{ $group }}</h2>
                    @foreach($items as $key => [$label, $icon])
                        <a href="{{ route('home', ['view' => $key, 'workspace' => $source]) }}" wire:click.prevent="navigate('{{ $key }}')" @click="menu = false" @class(['nav-item', 'selected' => $current === $key]) @if($current === $key) aria-current="page" @endif><flux:icon :name="$icon" variant="outline"/><span>{{ $label }}</span>@if($current === $key)<i></i>@endif</a>
                    @endforeach
                </div>
            @endforeach
        </div>
        <div class="sidebar-bottom">
            <div class="runtime"><span class="runtime-icon"><flux:icon.command-line variant="outline"/></span><div><strong>Execution sandbox</strong><small><i></i> SQLite + Python + patches</small></div></div>
            <a class="account-link" href="{{ auth()->check() ? route('profile.edit') : route('login') }}"><span class="avatar">{{ auth()->user()?->initials() ?? 'G' }}</span><div><strong>{{ auth()->user()?->name ?? 'Guest workspace' }}</strong><small>{{ auth()->check() ? 'Account settings' : 'Sign in to your account' }}</small></div><flux:icon.chevron-right micro/></a>
        </div>
    </aside>

    <div class="bench-work">
        <header class="bench-topbar">
            <button class="mobile-toggle icon-button" @click="menu = true" aria-label="Open navigation"><flux:icon.bars-3/></button>
            <div class="crumb"><flux:icon.square-3-stack-3d variant="outline"/><span>Workspace</span><b>/</b><strong>{{ $sectionName }}</strong></div>
            <div class="source-control" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                <button class="source-trigger" @click="open = !open" :aria-expanded="open"><i class="{{ $sample ? 'sample-dot' : 'personal-dot' }}"></i>{{ $sample ? 'Sample workspace' : 'My workspace' }}<flux:icon.chevron-down micro/></button>
                <div class="source-menu" x-cloak x-show="open">
                    <button wire:click="$set('source', 'personal')" @click="open = false"><flux:icon.user-circle micro/> My workspace</button>
                    <button wire:click="$set('source', 'sample')" @click="open = false"><flux:icon.beaker micro/> Sample workspace</button>
                </div>
            </div>
            <flux:dropdown x-data align="end" class="ms-2">
                <flux:button size="sm" variant="subtle" square aria-label="Appearance" title="Appearance">
                    <flux:icon.sun class="dark:hidden" variant="mini" />
                    <flux:icon.moon class="hidden dark:block" variant="mini" />
                </flux:button>

                <flux:menu>
                    <flux:menu.radio.group x-model="$flux.appearance" aria-label="Appearance">
                        <flux:menu.radio value="light" icon:trailing="sun">Light</flux:menu.radio>
                        <flux:menu.radio value="dark" icon:trailing="moon">Dark</flux:menu.radio>
                        <flux:menu.radio value="system" icon:trailing="computer-desktop">System</flux:menu.radio>
                    </flux:menu.radio.group>
                </flux:menu>
            </flux:dropdown>
        </header>

        <main class="bench-main">
            @if($current === 'overview')
                <section class="bench-hero">
                    <div class="hero-art" aria-hidden="true"></div>
                    <div class="hero-content">
                        <div class="hero-context"><span></span> SQL + Python + patch evaluation suite</div>
                        <h1>Benchmark overview</h1>
                        <p>Measure and compare coding models across real programming tasks.</p>
                        <div class="hero-actions"><button class="bench-primary" wire:click="newBenchmark"><flux:icon.plus micro/>New benchmark</button><button class="hero-link" wire:click="navigate('tasks')">Explore tasks <flux:icon.arrow-up-right micro/></button></div>
                    </div>
                </section>
            @else
                <div class="page-heading"><div><h1>{{ $current === 'providers' ? 'Model providers' : $sectionName }}</h1><p>{{ match($current) { 'runs' => 'Review executions, generated code, and individual test results.', 'leaderboard' => 'Compare model accuracy, response time, and evaluation cost.', 'tasks' => 'Explore the programming tasks available for evaluation.', default => 'Local and cloud connections available to this workspace.' } }}</p></div><button class="bench-primary" wire:click="newBenchmark"><flux:icon.plus micro/>New benchmark</button></div>
            @endif

            @if(in_array($current, ['overview', 'runs', 'leaderboard']))
                <div class="section-bar"><h2>{{ $current === 'overview' ? 'Workspace metrics' : 'Evaluation filters' }}</h2>
                    <div class="filters">
                        @if($current !== 'overview')<select aria-label="Filter by task" wire:model.live="taskFilter"><option value="">All tasks</option>@foreach($tasks as $key => $item)<option value="{{ $key }}">{{ $item['name'] }}</option>@endforeach</select>@endif
                        <label class="period-select"><flux:icon.calendar-days micro/><select aria-label="Time range" wire:model.live="days"><option value="7">Last 7 days</option><option value="14">Last 14 days</option><option value="30">Last 30 days</option></select><flux:icon.chevron-down micro/></label>
                    </div>
                </div>
            @endif

            @if($current === 'overview')
                @php
                    $metrics = [
                        ['Total runs', number_format($totals->runs), $totals->models.' models evaluated', 'command-line', 'runs'],
                        ['Test pass rate', $totals->checks ? number_format(100*$totals->passed/$totals->checks, 1).'%' : '—', number_format($totals->passed).' passed checks', 'check-badge', 'accuracy'],
                        ['Avg. latency', $totals->latency !== null ? number_format($totals->latency/1000, 2).'s' : '—', 'Per completed run', 'bolt', 'latency'],
                        ['Total cost', $totals->priced || !$totals->runs ? '$'.number_format($totals->cost ?? 0, 2) : '—', $totals->priced.' priced runs · USD', 'wallet', 'cost'],
                    ];
                @endphp
                <div class="metrics-grid">
                    @foreach($metrics as [$label, $value, $note, $icon, $seriesKey])
                        <article class="metric-card metric-{{ $seriesKey }}" wire:key="metric-{{ $seriesKey }}">
                            <div class="metric-label">
                                <span><flux:icon :name="$icon" variant="outline" /></span>{{ $label }}
                            </div>
                            <div class="metric-value">
                                <strong>{{ $value }}</strong>
                                <x-bench-sparkline :values="array_column($series, $seriesKey)" />
                            </div>
                            <small>{{ $note }}</small>
                        </article>
                    @endforeach
                </div>

                <div class="analysis-grid">
                    <section class="bench-panel chart-panel">
                        <div class="panel-title"><div><h2>Run activity</h2><p>Benchmark executions over time</p></div><span class="chart-legend"><i></i> Runs</span></div>
                        @php
                            $ceiling = max(4, (int) ceil(max(array_column($series, 'runs')) / 4) * 4);
                            $points = [];
                            $path = '';
                            foreach($series as $i => $day) {
                                $x = round(5 + $i * 490 / (count($series) - 1), 2);
                                $y = round(119 - $day['runs'] * 114 / $ceiling, 2);
                                if ($i === 0) { $path = "M $x $y"; }
                                else { [$px, $py] = $points[$i-1]; $mid = round(($px+$x)/2, 2); $path .= " C $mid $py $mid $y $x $y"; }
                                $points[] = [$x, $y];
                            }
                        @endphp
                        <div class="chart-wrap">
                            <div class="y-axis">@for($i = 4; $i >= 0; $i--)<span>{{ (int)($ceiling*$i/4) }}</span>@endfor</div>
                            <div class="plot"><svg viewBox="0 0 500 124" role="img" aria-label="Daily benchmark run counts" preserveAspectRatio="none">
                                <defs><linearGradient id="activity-fill" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#ff8650" stop-opacity=".26"/><stop offset="1" stop-color="#ff8650" stop-opacity=".015"/></linearGradient></defs>
                                @for($i = 0; $i < 5; $i++)<line x1="0" x2="500" y1="{{ 5+$i*28.5 }}" y2="{{ 5+$i*28.5 }}" stroke="var(--line)" stroke-dasharray="3 4" vector-effect="non-scaling-stroke"/>@endfor
                                <path d="{{ $path }} L 495 119 L 5 119 Z" fill="url(#activity-fill)"/>
                                <path d="{{ $path }}" fill="none" stroke="#f27b42" stroke-width="2.8" vector-effect="non-scaling-stroke"/>
                                @foreach($points as $i => [$x,$y])<circle cx="{{ $x }}" cy="{{ $y }}" r="3" stroke="#ec783e" stroke-width="1.7" fill="var(--surface)" vector-effect="non-scaling-stroke"><title>{{ $series[$i]['label'] }} · {{ $series[$i]['runs'] }} runs</title></circle>@endforeach
                            </svg><div class="x-axis">@foreach($series as $i => $day)@if($i === count($series)-1 || ($i % (int)ceil(count($series)/7) === 0 && $i < count($series)-2))<span>{{ $day['label'] }}</span>@endif @endforeach</div></div>
                        </div>
                        <div class="chart-summary"><span><i></i>Daily average</span><strong>{{ number_format($totals->runs / count($series), 1) }} <small>runs</small></strong></div>
                    </section>
                    @include('partials.bench-ranking')
                </div>
                @include('partials.bench-runs')
            @elseif($current === 'leaderboard')
                @include('partials.bench-ranking')
            @elseif($current === 'runs')
                @include('partials.bench-runs')
            @elseif($current === 'tasks')
                <div class="library-grid">@foreach($tasks as $key => $item)
                    <article class="bench-panel library-card" wire:key="task-{{ $key }}"><div class="library-icons"><span class="dialog-icon"><flux:icon.code-bracket/></span><span class="neutral-pill">{{ $item['level'] }}</span></div><small class="category">{{ $item['category'] }}</small><h2>{{ $item['name'] }}</h2><p>{{ $item['prompt'] }}</p><div class="library-footer"><span>{{ match ($item['language'] ?? 'sql') { 'python' => 'Python', 'swe' => 'Patch', default => 'SQLite' } }} · {{ $item['cases'] ?? 4 }} test cases</span><button class="panel-link" wire:click="newBenchmark('{{ $key }}')">Run task <flux:icon.arrow-right micro/></button></div></article>
                @endforeach</div>
            @else
                <div class="library-grid">
                    @foreach(['OpenRouter' => ['cloud', 'Cloud', filled(config('benchmarks.openrouter_key')) ? 'Key configured' : 'Key required', 'Routes evaluations to Claude, GPT, Gemini, and DeepSeek. Set BENCH_OPENROUTER_KEY in the server environment.'], 'OpenCode' => ['command-line', 'Cloud', 'Free tier', 'Runs free models through the official OpenCode CLI. Shared provider limits apply. Configure the CLI path with BENCH_OPENCODE_BINARY.'], 'Ollama' => ['cpu-chip', 'Local', 'Local endpoint', 'Runs a downloaded model on your own hardware. Start Ollama and choose any installed model in the new benchmark dialog.'], 'oMLX' => ['cpu-chip', 'Local', 'Local endpoint', 'Choose a chat model served by oMLX on your Mac. Set BENCH_OMLX_URL to its API address and BENCH_OMLX_KEY if it requires a key.'], 'MTPLX' => ['cpu-chip', 'Local', 'Local endpoint', 'Choose a chat model served by MTPLX on your Mac. Set BENCH_MTPLX_URL to its API address and BENCH_MTPLX_KEY if it requires a key.'], 'Built-in' => ['code-bracket', 'Reference', 'Available', 'Executes a known solution against the same four fixtures. Use it to verify the evaluation pipeline.']] as $provider => [$icon,$kind,$status,$description])
                        <article class="bench-panel library-card" wire:key="provider-{{ $provider }}"><div class="library-icons"><span class="dialog-icon"><flux:icon :name="$icon"/></span><span class="neutral-pill">{{ $status }}</span></div><small class="category">{{ $kind }}</small><h2>{{ $provider }}</h2><p>{{ $description }}</p><div class="provider-models">@foreach($models as $modelItem)@if($modelItem['provider'] === $provider)<span>{{ $modelItem['name'] }}</span>@endif @endforeach</div></article>
                    @endforeach
                </div>
            @endif
        </main>
    </div>
    @include('partials.bench-dialogs')
</div>
