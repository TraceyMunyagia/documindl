<?php

declare(strict_types=1);

namespace App\Insights;

final readonly class InterpreterResult
{
    public function __construct(
        public Interpretation $interpretation,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $latencyMs,
    ) {}
}
