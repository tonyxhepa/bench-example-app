<?php

namespace App\Models;

use Database\Factories\BenchmarkRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['workspace', 'model_key', 'model_name', 'model_id', 'provider', 'task', 'status', 'passed', 'checks', 'latency_ms', 'input_tokens', 'output_tokens', 'cost_usd', 'solution', 'results', 'error'])]
class BenchmarkRun extends Model
{
    /** @use HasFactory<BenchmarkRunFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['results' => 'array', 'cost_usd' => 'float'];
    }
}
