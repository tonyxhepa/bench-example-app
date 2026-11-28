<?php

namespace App\Actions\Benchmarks;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class OmlxClient
{
    private function request(): PendingRequest
    {
        $baseUrl = Str::finish(rtrim(config('benchmarks.omlx_url'), '/'), '/v1');
        $client = Http::baseUrl($baseUrl)->asJson()->acceptJson()->withoutRedirecting()->connectTimeout(4);
        if (filled($key = config('benchmarks.omlx_key'))) {
            $client->withToken($key);
        }

        return $client;
    }

    /** @return list<string> */
    public function models(): array
    {
        try {
            $response = $this->request()->timeout(6)->get('models');
        } catch (ConnectionException) {
            throw new RuntimeException('Could not reach oMLX. Start its server, check BENCH_OMLX_URL, and refresh.');
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw new RuntimeException('oMLX denied access. Check BENCH_OMLX_KEY and refresh.');
        }
        if (! $response->successful() || ! is_array($models = $response->json('data'))) {
            throw new RuntimeException("Could not list oMLX models (HTTP {$response->status()}). Check BENCH_OMLX_URL and refresh.");
        }

        $ids = collect($models)
            ->filter(fn (mixed $model): bool => is_array($model) && in_array($model['model_type'] ?? null, [null, 'llm', 'vlm'], true))
            ->pluck('id')
            ->filter(fn (mixed $id): bool => is_string($id) && filled($id) && mb_strlen($id) <= 255)
            ->uniqueStrict()->sort()->all();
        if ($ids === []) {
            throw new RuntimeException('No chat models found. Add a chat model in oMLX and refresh.');
        }

        return array_values($ids);
    }

    /** @param list<array{role: string, content: string}> $messages */
    public function chat(string $model, array $messages): Response
    {
        return $this->request()->timeout((int) config('benchmarks.omlx_timeout'))->post('chat/completions', [
            'model' => $model, 'messages' => $messages, 'temperature' => 0, 'stream' => false,
            'max_tokens' => (int) config('benchmarks.omlx_max_tokens'),
        ]);
    }
}
