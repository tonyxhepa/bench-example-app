<section class="bench-panel rank-panel">
    <div class="panel-title">
        <div><h2>Model leaderboard</h2><p>Ranked by test pass rate</p></div>
        @if($current === 'overview')<button class="panel-link" wire:click="navigate('leaderboard')">View all <flux:icon.arrow-up-right micro/></button>@endif
    </div>
    @if($ranking->isEmpty())
        <div class="empty-state"><flux:icon.trophy/><h3>No ranked models yet</h3><p>Complete a model evaluation to enter the leaderboard. Reference runs are excluded.</p></div>
    @else
        <div class="table-scroll"><table class="bench-table rank-table">
            <thead><tr>
                <th>Rank</th>
                @foreach([
                    'model' => 'Model',
                    ...($current === 'leaderboard' ? ['runs' => 'Runs', 'latency' => 'Avg. latency', 'cost' => 'Cost'] : []),
                    'accuracy' => 'Pass rate',
                ] as $column => $label)
                    <th @class(['align-right' => $column === 'accuracy'])>
                        <button type="button" class="sort-header" wire:click="sortLeaderboard('{{ $column }}')" aria-label="Sort by {{ $label }}">
                            {{ $label }}
                            <flux:icon :name="$sortBy === $column ? ($sortDir === 'asc' ? 'arrow-up' : 'arrow-down') : 'chevrons-up-down'" micro/>
                        </button>
                    </th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach($ranking->take($current === 'overview' ? 5 : $ranking->count()) as $entry)
                    <tr wire:key="rank-{{ $entry->model_id }}">
                        <td><span class="rank-number {{ $loop->first ? 'rank-first' : '' }}">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span></td>
                        <td><div class="model-cell"><x-bench-model-icon :model="$entry->model_key"/><div><strong>{{ $entry->model_name }}</strong><small>{{ $models[$entry->model_key]['family'] ?? $entry->provider }}</small></div></div></td>
                        @if($current === 'leaderboard')<td>{{ $entry->runs }}</td><td>{{ number_format($entry->latency / 1000, 2) }} s</td><td>{{ $entry->priced ? '$'.number_format($entry->cost, 4) : '—' }}</td>@endif
                        <td class="align-right"><span class="rate">{{ number_format($entry->accuracy, 1) }}%</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
