<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('benchmark_runs', function (Blueprint $table) {
            $table->id();
            $table->string('workspace');
            $table->string('model_key');
            $table->string('model_name');
            $table->string('model_id');
            $table->string('provider');
            $table->string('task');
            $table->string('status')->default('queued');
            $table->unsignedInteger('passed')->default(0);
            $table->unsignedInteger('checks')->default(0);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->decimal('cost_usd', 14, 8)->nullable();
            $table->text('solution')->nullable();
            $table->json('results')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index(['workspace', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('benchmark_runs');
    }
};
