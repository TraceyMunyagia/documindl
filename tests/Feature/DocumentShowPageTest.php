<?php

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Business;
use App\Models\Document;
use App\Models\Invoice;
use Livewire\Livewire;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->actingAs($this->owner);
});

function showPage(Document $document)
{
    return Livewire::test('pages::documents.show', ['document' => $document]);
}

test('a processing document shows the live banner and polls', function () {
    $document = Document::factory()->for($this->business)->create(['status' => DocumentStatus::Processing]);

    showPage($document)
        ->assertSee('Reading the document')
        ->assertSeeHtml('wire:poll.3s="refreshStatus"');
});

test('polling picks up the finished status and stops', function () {
    $document = Document::factory()->for($this->business)->create(['status' => DocumentStatus::Processing]);
    $page = showPage($document);

    $document->forceFill(['status' => DocumentStatus::ReviewRequired])->save();

    $page->call('refreshStatus')
        ->assertDontSee('Reading the document')
        ->assertDontSeeHtml('wire:poll.3s')
        ->assertSee('Review &amp; verify', false);
});

test('a failed document shows the reason and a retry button', function () {
    $document = Document::factory()->for($this->business)->create([
        'status' => DocumentStatus::Failed,
        'failure_reason' => 'The server is missing pdftotext.',
    ]);

    showPage($document)
        ->assertSee('Processing failed')
        ->assertSee('missing pdftotext')
        ->assertSee('Try again');
});

test('a processing note is shown as needing attention', function () {
    $document = Document::factory()->for($this->business)->create([
        'status' => DocumentStatus::ReviewRequired,
        'processing_note' => 'No readable text was found.',
    ]);

    showPage($document)->assertSee('Needs attention')->assertSee('No readable text');
});

test('AI extractions show values with readable confidence', function () {
    $document = Document::factory()->for($this->business)->reviewRequired()->create();
    aiExtraction($document); // tax confidence is 0.5

    showPage($document)
        ->assertSee('Savannah Office Supplies Ltd')
        ->assertSee('KES 13,660.16')
        ->assertSee('High confidence')
        ->assertSee('Low confidence')
        ->assertSee('Not yet verified');
});

test('rules and manual extractions say where the values came from', function (string $provider, string $text) {
    $document = Document::factory()->for($this->business)->reviewRequired()->create();
    aiExtraction($document, overrides: ['provider' => $provider]);

    showPage($document)->assertSee($text)->assertDontSee('High confidence');
})->with([
    'rules' => ['rules', 'Read with simple rules'],
    'manual' => ['manual', 'Entered by hand'],
]);

test('a verified document shows the saved record', function () {
    $document = Document::factory()->for($this->business)->create([
        'status' => DocumentStatus::Completed,
        'type' => DocumentType::Invoice, // the factory picks a random type; a receipt would read "Saved as a paid receipt"
    ]);
    Invoice::factory()->for($this->business)->for($document)->create(['supplier_name' => 'Nyali Packaging Ltd']);

    showPage($document)->assertSee('Saved as an invoice')->assertSee('Nyali Packaging Ltd');
});
