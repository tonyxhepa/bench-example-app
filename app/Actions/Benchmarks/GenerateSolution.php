<?php

namespace App\Actions\Benchmarks;

use App\Models\BenchmarkRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GenerateSolution
{
    public function __construct(private GenerateOpenCodeSolution $openCode, private OmlxClient $omlx) {}

    /** @return array{solution: string, input_tokens: ?int, output_tokens: ?int, cost_usd: ?float} */
    public function handle(BenchmarkRun $run): array
    {
        $task = config('benchmarks.tasks.'.$run->task);
        if ($run->provider === 'Built-in') {
            return ['solution' => $task['solution'], 'input_tokens' => 0, 'output_tokens' => 0, 'cost_usd' => 0];
        }

        $prompt = config('benchmarks.schemas.'.($task['table'] ?? 'orders'))."\n".$task['prompt'];
        if ($run->provider === 'OpenCode') {
            $response = $this->openCode->handle($run->model_id, $prompt);
            $response['solution'] = $this->extractQuery($response['solution']);

            return $response;
        }

        $ollama = $run->provider === 'Ollama';
        $messages = [
            ['role' => 'system', 'content' => 'Return only one SQLite SELECT query. Do not include explanations or Markdown.'],
            ['role' => 'user', 'content' => $prompt],
        ];
        $client = Http::asJson()->acceptJson()->connectTimeout(4)->withoutRedirecting();
        try {
            if ($run->provider === 'oMLX') {
                $response = $this->omlx->chat($run->model_id, $messages);
            } elseif ($ollama) {
                $url = rtrim(config('benchmarks.ollama_url'), '/').'/api/chat';
                $response = $client->timeout((int) config('benchmarks.ollama_timeout'))->post($url, [
                    'model' => $run->model_id, 'messages' => $messages, 'stream' => false, 'think' => false,
                    'options' => ['temperature' => 0, 'num_ctx' => 4096, 'num_predict' => (int) config('benchmarks.ollama_max_tokens')],
                ]);
            } else {
                $response = $client->timeout(55)->withToken(config('benchmarks.openrouter_key'))
                    ->post('https://openrouter.ai/api/v1/chat/completions', [
                        'model' => $run->model_id, 'messages' => $messages, 'temperature' => 0, 'max_tokens' => 1400,
                    ]);
            }
        } catch (ConnectionException) {
            throw new RuntimeException("Could not reach {$run->provider}. Check the provider connection and try again.");
        }

        if (! $response->successful() || $response->json('error')) {
            throw new RuntimeException("{$run->provider} declined the request (HTTP {$response->status()}). Check the model, credentials, and provider quota.");
        }

        $content = $response->json($ollama ? 'message.content' : 'choices.0.message.content');
        $input = $response->json($ollama ? 'prompt_eval_count' : 'usage.prompt_tokens');
        $output = $response->json($ollama ? 'eval_count' : 'usage.completion_tokens');
        $model = config('benchmarks.models.'.$run->model_key);
        $cost = $response->json('usage.cost');
        if (! is_numeric($cost) && is_numeric($input) && is_numeric($output)) {
            $cost = ($input * $model['input'] + $output * $model['output']) / 1_000_000;
        }

        return [
            'solution' => $this->extractQuery($content), 'input_tokens' => $input, 'output_tokens' => $output,
            'cost_usd' => $run->provider !== 'OpenRouter' ? 0 : (is_numeric($cost) ? (float) $cost : null),
        ];
    }

    private function extractQuery(mixed $content): string
    {
        if (! is_string($content) || trim($content) === '' || strlen($content) > 32768) {
            throw new RuntimeException('The provider returned an empty or oversized response.');
        }

        $query = trim($content);
        // Some providers omit the opening tag and put the closing tag on its own line.
        if (preg_match('~(?:\A<think>.*?</think>|^\h*</think>\h*\r?$)(.*)\z~ims', $query, $matches)) {
            $query = trim($matches[1]);
        }

        if (preg_match('/^\x60{3}(?:sql|sqlite)?\s*(.*?)\s*\x60{3}$/is', $query, $matches)) {
            $query = trim($matches[1]);
        }

        if ($query === '' || str_starts_with(strtolower($query), '<think>')) {
            throw new RuntimeException('The provider returned no final SQL query.');
        }

        return $query;
    }
}
