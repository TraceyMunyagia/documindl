<?php

declare(strict_types=1);

namespace App\Actions\Insights;

use App\Exceptions\InsightUnavailableException;
use App\Insights\InsightAnswerer;
use App\Insights\Interpretation;
use App\Insights\InterpreterResult;
use App\Insights\QuestionInterpreter;
use App\Insights\Suggestions;
use App\Models\InsightQuestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;

final class AskQuestion
{
    public function __construct(
        private QuestionInterpreter $interpreter,
        private InsightAnswerer $answerer,
    ) {}

    /** A typed question: Gemini works out what it means, the database answers it. */
    public function handle(User $user, string $question): InsightQuestion
    {
        $this->guardLimits($user);

        $result = $this->interpreter->interpret($question, $user->currentBusiness, $this->today());

        return $this->record($user, $question, $result->interpretation, $result);
    }

    /** A suggested question: already mapped to an intent, so no AI and no limits. */
    public function suggestion(User $user, string $key): InsightQuestion
    {
        $suggestion = Suggestions::all($this->today())[$key] ?? throw InsightUnavailableException::unknownSuggestion();

        return $this->record($user, $suggestion['label'], Interpretation::fromModel($suggestion, $this->today(), collect()), null);
    }

    /** Re-run a saved question for fresh numbers (same dates), without asking the AI again. */
    public function again(User $user, InsightQuestion $previous): InsightQuestion
    {
        return $this->record($user, $previous->question, $previous->reading(), null);
    }

    private function guardLimits(User $user): void
    {
        $key = "insights:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, (int) config('documind.insights.per_minute'))) {
            throw InsightUnavailableException::tooFast();
        }

        RateLimiter::hit($key, 60);

        $limit = (int) config('documind.insights.daily_ai_questions');
        $usedToday = InsightQuestion::query()
            ->where('user_id', $user->id)
            ->where('used_ai', true)
            ->where('created_at', '>=', now(config('documind.display_timezone'))->startOfDay()->utc())
            ->count();

        if ($usedToday >= $limit) {
            throw InsightUnavailableException::dailyLimit($limit);
        }
    }

    private function record(User $user, string $question, Interpretation $reading, ?InterpreterResult $ai): InsightQuestion
    {
        $answer = $this->answerer->answer($reading, $user->currentBusiness, $this->today());

        return InsightQuestion::create([
            'business_id' => $user->current_business_id,
            'user_id' => $user->id,
            'question' => $question,
            'intent' => $reading->intent,
            'interpretation' => $reading->toArray(),
            'answer' => $answer->toArray(),
            'status' => $answer->answered ? InsightQuestion::ANSWERED : InsightQuestion::UNSUPPORTED,
            'used_ai' => $ai !== null,
            'model' => $ai?->model,
            'input_tokens' => $ai?->inputTokens,
            'output_tokens' => $ai?->outputTokens,
            'latency_ms' => $ai?->latencyMs,
        ]);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());
    }
}
