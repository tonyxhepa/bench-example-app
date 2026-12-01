<?php

namespace App\Actions\Benchmarks;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

class GenerateOpenCodeSolution
{
    /** @return array{solution: string, input_tokens: ?int, output_tokens: ?int, cost_usd: float} */
    public function handle(string $model, string $prompt, string $instruction = 'Return only one SQLite SELECT query. Do not include explanations or Markdown.'): array
    {
        if (! str_starts_with($model, 'opencode/') || ! str_ends_with($model, '-free')) {
            throw new RuntimeException('Select an OpenCode free-tier model.');
        }

        $workspace = sys_get_temp_dir().'/benchlab-'.Str::uuid();
        File::makeDirectory($workspace, 0700);

        try {
            $settings = json_decode(File::get(resource_path('benchmark_opencode.json')), true, flags: JSON_THROW_ON_ERROR);
            $settings['agents']['benchmark']['system'] = $instruction;
            if (File::put($workspace.'/opencode.json', json_encode($settings, JSON_THROW_ON_ERROR)) === false) {
                throw new RuntimeException('OpenCode benchmark configuration could not be loaded.');
            }

            $result = Process::path($workspace)->env($this->environment())->timeout(55)->run([
                config('benchmarks.opencode_binary'), 'run', '--standalone', '--archived',
                '--title', 'BenchLab evaluation', '--agent', 'benchmark', '--format', 'json', '--model', $model, $prompt,
            ]);
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('OpenCode did not finish within the benchmark time limit.');
        } finally {
            File::deleteDirectory($workspace);
        }

        $text = [];
        $inputTokens = null;
        $outputTokens = null;
        foreach (explode("\n", $result->output()) as $line) {
            $event = json_decode($line, true);
            switch ($event['type'] ?? null) {
                case 'error':
                    throw new RuntimeException(match ($event['error']['status'] ?? null) {
                        429 => 'OpenCode free quota is exhausted or rate-limited. Try again after the provider resets the limit.',
                        401, 403 => 'OpenCode denied access to this free model.',
                        default => 'OpenCode could not generate a response. Check free model availability.',
                    });
                case 'text':
                    $text[] = $event['part']['text'] ?? '';
                    break;
                case 'step_finish':
                    $tokens = $event['part']['tokens'] ?? [];
                    if (is_int($tokens['input'] ?? null)) {
                        $inputTokens += $tokens['input'] + (int) ($tokens['cache']['read'] ?? 0) + (int) ($tokens['cache']['write'] ?? 0);
                    }
                    if (is_int($tokens['output'] ?? null)) {
                        $outputTokens += $tokens['output'] + (int) ($tokens['reasoning'] ?? 0);
                    }
                    break;
            }
        }

        if (! $result->successful()) {
            throw new RuntimeException('OpenCode could not run the selected model. Check BENCH_OPENCODE_BINARY and the installed CLI version.');
        }

        return ['solution' => implode("\n", $text), 'input_tokens' => $inputTokens, 'output_tokens' => $outputTokens, 'cost_usd' => 0.0];
    }

    /** @return array<string, string|false> */
    private function environment(): array
    {
        $keep = ['PATH', 'HOME', 'USER', 'LANG', 'TMPDIR', 'SystemRoot', 'TEMP', 'TMP'];
        $unset = array_diff(array_keys($_SERVER + $_ENV + getenv()), $keep);
        $state = storage_path('app/private/opencode');

        return [
            ...array_fill_keys($unset, false),
            'OPENCODE_DISABLE_CLAUDE_CODE' => '1',
            'XDG_CONFIG_HOME' => $state.'/config',
            'XDG_DATA_HOME' => $state.'/data',
            'XDG_STATE_HOME' => $state.'/state',
            'XDG_CACHE_HOME' => $state.'/cache',
        ];
    }
}
