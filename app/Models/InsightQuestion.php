<?php

namespace App\Models;

use App\Enums\InsightIntent;
use App\Insights\Answer;
use App\Insights\Interpretation;
use App\Models\Concerns\BelongsToBusiness; // use the same import line as in Invoice.php
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsightQuestion extends Model
{
    use BelongsToBusiness;
    use Prunable;

    public const string ANSWERED = 'answered';

    public const string UNSUPPORTED = 'unsupported';

    protected $fillable = [
        'business_id', 'user_id', 'question', 'intent', 'interpretation', 'answer', 'status',
        'used_ai', 'model', 'input_tokens', 'output_tokens', 'latency_ms',
    ];

    protected function casts(): array
    {
        return [
            'intent' => InsightIntent::class,
            'interpretation' => 'array',
            'answer' => 'array',
            'used_ai' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function result(): Answer
    {
        return Answer::fromArray($this->answer ?? []);
    }

    public function reading(): Interpretation
    {
        return Interpretation::fromStored($this->interpretation ?? []);
    }

    /** Old questions are deleted nightly (scheduled on Day 97). Runs in the console, so every business. */
    public function prunable(): Builder
    {
        return static::withoutGlobalScopes()
            ->where('created_at', '<', now()->subDays((int) config('documind.insights.keep_days')));
    }
}
