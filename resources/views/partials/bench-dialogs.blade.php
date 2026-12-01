<flux:modal wire:model.self="showLaunch" name="launch-benchmark" class="bench-modal md:w-[30rem]">
    <form wire:submit="launch" class="space-y-5">
        <div class="dialog-icon"><flux:icon.command-line/></div>
        <div><flux:heading size="xl">New benchmark</flux:heading><flux:text class="mt-1">Select a model and coding task to evaluate.</flux:text></div>
        <flux:select wire:model.live="model" label="Model">
            @foreach($models as $key => $item)
                <option value="{{ $key }}">{{ in_array($key, ['ollama', 'omlx', 'mtplx'], true) ? $item['provider'] : $item['name'].' · '.$item['provider'] }}</option>
            @endforeach
        </flux:select>
        @if(($models[$model]['provider'] ?? null) === 'Ollama')
            <flux:select wire:model.live="ollamaModel" label="Installed Ollama model">
                @foreach($ollamaModels as $installed)<option value="{{ $installed }}">{{ $installed }}</option>@endforeach
            </flux:select>
            <button type="button" class="bench-secondary" wire:click="refreshOllamaModels">Refresh installed models</button>
            @if($ollamaError)<p class="form-note">{{ $ollamaError }} Showing the configured model.</p>@endif
        @endif
        @if($model === 'omlx' && $canUseSelection)
            <flux:select wire:model.live="omlxModel" label="Installed oMLX chat model" :disabled="empty($omlxModels)">
                @forelse($omlxModels as $installed)
                    <option wire:key="omlx-{{ $installed }}" value="{{ $installed }}">{{ $installed }}</option>
                @empty
                    <option value="">No models available</option>
                @endforelse
            </flux:select>
            <button type="button" class="bench-secondary" wire:click="refreshOmlxModels">Refresh installed models</button>
            @if($omlxError)<p class="form-note">{{ $omlxError }}</p>@endif
        @endif
        @if($model === 'mtplx' && $canUseSelection)
            <flux:select wire:model.live="mtplxModel" label="Installed MTPLX chat model" :disabled="empty($mtplxModels)">
                @forelse($mtplxModels as $installed)
                    <option wire:key="mtplx-{{ $installed }}" value="{{ $installed }}">{{ $installed }}</option>
                @empty
                    <option value="">No models available</option>
                @endforelse
            </flux:select>
            <button type="button" class="bench-secondary" wire:click="refreshMtplxModels">Refresh installed models</button>
            @if($mtplxError)<p class="form-note">{{ $mtplxError }}</p>@endif
        @endif
        @if($model === 'reference')<p class="form-note">The built-in reference runs a known solution through the sandbox. No provider credentials are needed.</p>
        @elseif(! $canUseSelection)<p class="form-note"><a class="text-link" href="{{ route('login') }}">Sign in</a> with a verified account to evaluate provider models.</p>@endif
        <flux:select wire:model.live="task" label="Programming task">
            @foreach($tasks as $key => $item)
                <option value="{{ $key }}">{{ $item['name'] }} · {{ $item['level'] }}</option>
            @endforeach
        </flux:select>
        <p class="form-note">{{ $tasks[$task]['prompt'] ?? '' }}</p>
        <div class="dialog-footer"><button type="button" class="bench-secondary" wire:click="$set('showLaunch', false)">Cancel</button><button class="bench-primary" type="submit" @disabled(($model === 'omlx' && empty($omlxModels)) || ($model === 'mtplx' && empty($mtplxModels))) wire:loading.attr="disabled" wire:target="launch"><flux:icon.play micro/><span wire:loading.remove wire:target="launch">Run benchmark</span><span wire:loading wire:target="launch">Starting…</span></button></div>
    </form>
</flux:modal>
<flux:modal wire:model.self="showDetail" name="run-details" class="bench-modal md:w-[36rem]">
    @if($detail)
        <div class="space-y-5">
            <div class="flex items-center gap-2"><span class="status status-{{ $detail->status }}">{{ ucfirst($detail->status) }}</span>@if($sample)<span class="neutral-pill">Sample data</span>@endif</div>
            <div><flux:heading size="xl">Run #{{ str_pad((string)$detail->id, 4, '0', STR_PAD_LEFT) }}</flux:heading><flux:text>{{ $detail->model_name }} · {{ $tasks[$detail->task]['name'] }}</flux:text></div>
            @if($detail->status === 'failed')<p class="error-note">{{ $detail->error }}</p>
            @elseif(in_array($detail->status, ['queued', 'running']))<p class="form-note">{{ $detail->status === 'queued' ? 'Waiting for a queue worker.' : 'Generating a solution and evaluating test cases…' }}</p>@endif
            <dl class="detail-grid">
                @foreach(['Passed' => $detail->passed.'/'.$detail->checks, 'Latency' => is_null($detail->latency_ms) ? '—' : number_format($detail->latency_ms / 1000, 2).' s', 'Cost (USD)' => is_null($detail->cost_usd) ? '—' : '$'.number_format($detail->cost_usd, 5), 'Input / output tokens' => ($detail->input_tokens ?? '—').' / '.($detail->output_tokens ?? '—')] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
            @if($detail->results)<div><h3 class="detail-title">Test results</h3>@foreach($detail->results as $result)<div class="case-result"><flux:icon :name="$result['passed'] ? 'check-circle' : 'x-circle'" :class="$result['passed'] ? 'size-4 text-emerald-600 dark:text-emerald-400' : 'size-4 text-red-600 dark:text-red-400'"/><div><strong>{{ $result['name'] }}</strong><small>{{ $result['message'] }}</small></div></div>@endforeach</div>@endif
            @if($detail->solution)<div><h3 class="detail-title">Evaluated {{ match ($tasks[$detail->task]['language'] ?? 'sql') { 'python' => 'Python', 'swe' => 'patch', default => 'SQL' } }}</h3><pre class="code-sample">{{ $detail->solution }}</pre></div>@endif
            @if($sample)<p class="form-note">This illustrative run contains summary metrics. Run a benchmark to inspect its code and individual test results.</p>@endif
        </div>
    @endif
</flux:modal>
