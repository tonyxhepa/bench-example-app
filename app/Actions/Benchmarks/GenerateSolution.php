<?php

namespace App\Actions\Benchmarks;

use App\Models\BenchmarkRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GenerateSolution
{
    public function __construct(private GenerateOpenCodeSolution $openCode, private OmlxClient $omlx, private MtplxClient $mtplx) {}

    /** @return array{solution: string, input_tokens: ?int, output_tokens: ?int, cost_usd: ?float} */
    public function handle(BenchmarkRun $run): array
    {
        $task = config('benchmarks.tasks.'.$run->task);
        if ($run->provider === 'Built-in') {
            return ['solution' => $task['solution'], 'input_tokens' => 0, 'output_tokens' => 0, 'cost_usd' => 0];
        }

        $language = $task['language'] ?? 'sql';
        $python = $language === 'python';
        $swe = $language === 'swe';
        if ($swe) {
            $instruction = 'Return only a unified diff patch that fixes the issue. Use --- a/path and +++ b/path headers followed by @@ hunks, and change only files from the repository. No Markdown, explanations, or shell commands.';
            $files = [];
            foreach ($task['repo'] as $path => $source) {
                $files[] = "### {$path}\n{$source}";
            }
            $prompt = "Issue:\n{$task['prompt']}\n\nRepository:\n".implode("\n\n", $files);
        } else {
            $instruction = $python
                ? 'Return only a complete Python 3 script using the standard library. Read JSON from stdin and print only the requested JSON to stdout. No Markdown or explanations.'
                : 'Return only one SQLite SELECT query. Do not include explanations or Markdown.';
            $prompt = ($python ? '' : config('benchmarks.schemas.'.($task['table'] ?? 'orders'))."\n").$task['prompt'];
        }
        if ($run->provider === 'OpenCode') {
            $response = $this->openCode->handle($run->model_id, $prompt, $instruction);
            $response['solution'] = $this->extractQuery($response['solution'], $python);

            return $response;
        }

        $ollama = $run->provider === 'Ollama';
        $messages = [
            ['role' => 'system', 'content' => $instruction],
            ['role' => 'user', 'content' => $prompt],
        ];
        $client = Http::asJson()->acceptJson()->connectTimeout(4)->withoutRedirecting();
        try {
            if ($run->provider === 'oMLX') {
                $response = $this->omlx->chat($run->model_id, $messages);
            } elseif ($run->provider === 'MTPLX') {
                $response = $this->mtplx->chat($run->model_id, $messages);
            } elseif ($ollama) {
                $url = rtrim(config('benchmarks.ollama_url'), '/').'/api/chat';
                $response = $client->timeout((int) config('benchmarks.ollama_timeout'))->post($url, [
                    'model' => $run->model_id, 'messages' => $messages, 'stream' => false, 'think' => false,
                    'options' => ['temperature' => 0, 'num_ctx' => 4096, 'num_predict' => (int) config('benchmarks.ollama_max_tokens')],
                ]);
            } else {
                $response = $client->timeout(55)->withToken(config('benchmarks.openrouter_key'))
                    ->post('https://openrouter.ai/api/v1/chat/completions', [
                        'model' => $run->model_id, 'messages' => $messages, 'temperature' => 0,
                        'max_tokens' => $swe ? 4096 : 1400,
                    ]);
            }
        } catch (ConnectionException) {
            throw new RuntimeException("Could not reach {$run->provider}. Check the provider connection and try again.");
        }

        if (! $response->successful() || $response->json('error')) {
            $detail = $response->json('error.message');
            throw new RuntimeException("{$run->provider} declined the request (HTTP {$response->status()}). "
                .(is_string($detail) && $detail !== '' ? mb_substr($detail, 0, 200) : 'Check the model, credentials, and provider quota.'));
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
            'solution' => $this->extractQuery($content, $python), 'input_tokens' => $input, 'output_tokens' => $output,
            'cost_usd' => $run->provider !== 'OpenRouter' ? 0 : (is_numeric($cost) ? (float) $cost : null),
        ];
    }

    private function extractQuery(mixed $content, bool $python = false): string
    {
        if (! is_string($content) || trim($content) === '' || strlen($content) > 32768) {
            throw new RuntimeException('The provider returned an empty or oversized response.');
        }

        $query = trim($content);
        // Some providers omit the opening tag and put the closing tag on its own line.
        if (preg_match('~(?:\A<think>.*?</think>|^\h*</think>\h*\r?$)(.*)\z~ims', $query, $matches)) {
            $query = trim($matches[1]);
        }

        if (preg_match('/^\x60{3}(?:sql|sqlite|python|py|diff|patch)?\s*(.*?)\s*\x60{3}$/is', $query, $matches)) {
            $query = trim($matches[1]);
        }

        if ($query === '' || str_starts_with(strtolower($query), '<think>')) {
            throw new RuntimeException($python ? 'The provider returned no final Python script.' : 'The provider returned no final SQL query.');
        }

        return $query;
    }
}
