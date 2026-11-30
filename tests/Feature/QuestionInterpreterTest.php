<?php

use App\Enums\InsightIntent;
use App\Exceptions\InsightUnavailableException;
use App\Insights\InterpreterResult;
use App\Insights\QuestionInterpreter;
use App\Models\Business;
use App\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
    enableInsightsAi();
});

function interpretQuestion(string $question, Business $business): InterpreterResult
{
    return app(QuestionInterpreter::class)->interpret($question, $business, CarbonImmutable::parse('2026-11-30'));
}

it('sends the question with a schema and returns a checked interpretation', function () {
    Category::factory()->for($this->business)->create(['name' => 'Rent']);
    Http::fake(['*' => insightReply(['intent' => 'spending_total', 'from' => '2026-11-01', 'to' => '2026-11-30', 'category' => 'rent'])]);

    $result = interpretQuestion('How much did we spend on rent this month?', $this->business);

    expect($result->interpretation->intent)->toBe(InsightIntent::SpendingTotal)
        ->and($result->interpretation->categoryName)->toBe('Rent')
        ->and($result->model)->toBe('gemini-test-model')
        ->and([$result->inputTokens, $result->outputTokens])->toBe([900, 40]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'models/gemini-test-model:generateContent')
        && $request->hasHeader('x-goog-api-key', 'test-key')
        && $request['contents'][0]['parts'][0]['text'] === 'How much did we spend on rent this month?'
        && $request['generationConfig']['responseMimeType'] === 'application/json'
        && in_array('overdue_invoices', $request['generationConfig']['responseJsonSchema']['properties']['intent']['enum'], true)
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'Today is Monday 30 November 2026'));
});

it('tells Gemini about this business only, and never sends amounts', function () {
    Category::factory()->for($this->business)->create(['name' => 'Rent']);
    Category::factory()->for(Business::factory()->create())->create(['name' => 'Secret Category']);
    insightInvoice($this->business, '2026-11-05', 4242400, ['supplier_name' => 'Private Supplier Ltd']);
    Http::fake(['*' => insightReply(['intent' => 'outstanding_total'])]);

    interpretQuestion('How much do we owe?', $this->business);

    Http::assertSent(function (Request $request): bool {
        $body = $request->body();

        return str_contains($body, 'Rent')
            && ! str_contains($body, 'Secret Category')
            && ! str_contains($body, 'Private Supplier')
            && ! str_contains($body, '42,424')
            && ! str_contains($body, '4242400');
    });
});

it('does not call Gemini when the AI is off', function () {
    config(['documind.ai.enabled' => false]);
    Http::fake();

    expect(fn () => interpretQuestion('How much do we owe?', $this->business))
        ->toThrow(InsightUnavailableException::class, 'switched off');

    Http::assertNothingSent();
});

it('fails politely when Gemini errors or replies with nonsense', function ($reply) {
    Http::fake(['*' => $reply]);

    expect(fn () => interpretQuestion('How much do we owe?', $this->business))
        ->toThrow(InsightUnavailableException::class, "couldn't reach the AI");
})->with([
    'server error' => fn () => Http::response(['error' => ['message' => 'boom']], 500),
    'not json' => fn () => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Sure! Here you go']]]]]]),
    'blocked' => fn () => Http::response(['candidates' => [['finishReason' => 'SAFETY']]]),
]);
