<section class="bench-panel">
    <div class="panel-title">
        <div><h2>{{ $current === 'overview' ? 'Recent runs' : 'Run history' }}</h2><p>Inspect individual evaluations and test results</p></div>
        @if($current === 'overview')<button class="panel-link" wire:click="navigate('runs')">View all <flux:icon.arrow-up-right micro/></button>
        @else <label class="bench-search"><flux:icon.magnifying-glass micro/><input aria-label="Filter runs by model" wire:model.live.debounce.300ms="search" placeholder="Filter by model"></label>@endif
    </div>
    @if(count($runs))
        <div class="table-scroll"><table class="bench-table runs-table">
        <thead><tr><th>Run</th><th>Model</th><th>Task</th><th>Status</th><th>Tests</th><th>Created</th><th></th></tr></thead>
        <tbody>@foreach($runs as $run)
            <tr wire:key="run-{{ $run->id }}">
                <td><button class="run-link" wire:click="inspect({{ $run->id }})">#{{ str_pad((string) $run->id, 4, '0', STR_PAD_LEFT) }}</button></td>
                <td><div class="model-cell"><x-bench-model-icon :model="$run->model_key"/><strong>{{ $run->model_name }}</strong></div></td>
                <td>{{ $tasks[$run->task]['name'] ?? $run->task }}</td>
                <td><span class="status status-{{ $run->status }}">{{ ucfirst($run->status) }}</span></td>
                <td class="mono">{{ $run->checks ? $run->passed.'/'.$run->checks : '—' }}</td>
                <td>{{ $run->created_at->format('M j, H:i') }}</td>
                <td><button class="icon-button" aria-label="Inspect run {{ $run->id }}" wire:click="inspect({{ $run->id }})"><flux:icon.chevron-right micro/></button></td>
            </tr>
        @endforeach</tbody>
        </table></div>
        @if($current === 'runs' && $runs->hasPages())<div class="pagination-wrap">{{ $runs->links() }}</div>@endif
    @else
        <div class="empty-state"><flux:icon.command-line/><h3>No runs in this view</h3><p>Choose another filter or start a benchmark.</p></div>
    @endif
</section>
