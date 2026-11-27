<?php

use App\Ai\Extraction\FieldExtractionService;
use App\Enums\DocumentType;
use App\Exceptions\AiExtractionException;
use App\Models\Business;
use App\Models\Document;
use App\Models\DocumentExtraction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    config(['documind.ai.enabled' => true]);

    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
    $this->document = Document::factory()->for($this->business)->create(['extracted_text' => sampleInvoiceText()]);
});

test('long documents are cut to the configured length before being sent', function () {
    config(['documind.ai.max_input_chars' => 60]);
    Http::fake(['*' => geminiReply(geminiPayload())]);

    app(FieldExtractionService::class)->run($this->document, DocumentType::Invoice, mayRetry: false);

    Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], '[…text truncated…]')
        && ! str_contains($request['contents'][0]['parts'][0]['text'], 'Total: KES 13,660.16'));
});

test('temporary AI problems are thrown when the queue can retry', function () {
    Http::fake(['*' => Http::response(['error' => ['message' => 'slow down']], 429)]);

    expect(fn () => app(FieldExtractionService::class)->run($this->document, DocumentType::Invoice, mayRetry: true))
        ->toThrow(AiExtractionException::class);

    expect(DocumentExtraction::count())->toBe(0);
});

test('permanent AI problems fall back to rules even when a retry is allowed', function () {
    Http::fake(['*' => Http::response(['error' => ['message' => 'bad key']], 403)]);

    $extraction = app(FieldExtractionService::class)->run($this->document, DocumentType::Invoice, mayRetry: true);

    expect($extraction->provider)->toBe('rules')
        ->and($extraction->warnings[0])->toContain('rejected our credentials');
});

test('with AI off, the rules result is saved without a fallback warning', function () {
    config(['documind.ai.enabled' => false]);
    Http::fake();

    $extraction = app(FieldExtractionService::class)->run($this->document, DocumentType::Invoice, mayRetry: false);

    expect($extraction->provider)->toBe('rules')
        ->and($extraction->warnings)->toBe([])
        ->and($extraction->field('document_number'))->toBe('INV-2026-0142');

    Http::assertNothingSent();
});
