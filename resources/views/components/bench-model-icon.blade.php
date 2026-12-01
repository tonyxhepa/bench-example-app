@props(['model'])
<span class="model-mark mark-{{ $model }}" aria-hidden="true">
    @switch($model)
        @case('claude')
            <svg viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">@for($ray = 0; $ray < 13; $ray++)<path d="M14 13.8 13 3.8" transform="rotate({{ $ray * 27.7 }} 14 14)"/>@endfor</svg>
            @break
        @case('gpt')
            <svg viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round">@for($loop = 0; $loop < 6; $loop++)<path d="M14 5.5c3.6-3.5 9.3.6 7.5 4.8l-1.4 2.8-6-3.5-5 2.8" transform="rotate({{ $loop * 60 }} 14 14)"/>@endfor</svg>
            @break
        @case('gemini')
            <svg viewBox="0 0 28 28"><path d="M14 1.5C15.3 8.7 19.8 12.8 26 14c-6.8 1.4-10.9 5.6-12 12.5C12.4 19.4 8.1 15.3 2 14c6.7-1.4 10.8-5.9 12-12.5Z" fill="currentColor"/></svg>
            @break
        @case('deepseek') <svg viewBox="0 0 28 28" fill="currentColor"><path d="M2 10c3.7-2 5.7-.8 8.3 1.4 2.8 2.4 6.1 3 10 1.7l-1.8-3.5c2.8 1.1 5.1.4 7.2-1.6.2 4.8-1.6 7.7-5 9.2-2.7 5.3-10 5.7-14.2 1.8-2.3-2-4-5.4-4.5-9Z"/></svg> @break
        @case('mtplx')
        @case('omlx')
        @case('ollama') <flux:icon.cpu-chip variant="outline"/> @break
        @default <flux:icon.code-bracket variant="outline"/>
    @endswitch
</span>
