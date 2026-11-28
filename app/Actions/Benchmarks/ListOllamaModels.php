<?php

namespace App\Actions\Benchmarks;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ListOllamaModels
{
    private const CACHE_KEY = 'bench.ollama.models';

    /** @return list<string> */
    public function handle(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinute(), fn (): array => $this->fetchInstalledModels());
    }

    /** @return list<string> */
    public function refresh(): array
    {
        Cache::forget(self::CACHE_KEY);

        return $this->handle();
    }

    /** @return list<string> */
    private function fetchInstalledModels(): array
    {
        try {
            $response = Http::asJson()->acceptJson()->connectTimeout(3)->timeout(6)
                ->get(rtrim((string) config('benchmarks.ollama_url'), '/').'/api/tags');
        } catch (ConnectionException) {
            throw new RuntimeException('Ollama could not be reached. Start Ollama and refresh the model list.');
        }

        if (! $response->successful()) {
            throw new RuntimeException("Ollama returned HTTP {$response->status()} while listing models.");
        }

        $models = $response->json('models');
        if (! is_array($models)) {
            throw new RuntimeException('Ollama returned an unexpected model list.');
        }

        $installed = collect($models)
            ->pluck('name')
            ->map(fn (mixed $name): ?string => is_string($name) && trim($name) !== '' ? trim($name) : null)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($installed === []) {
            throw new RuntimeException('Ollama has no downloaded models.');
        }

        return array_values($installed);
    }
}
