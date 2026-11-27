<?php

use App\Enums\DocumentType;
use App\Models\Business;
use App\Models\Document;
use Livewire\Livewire;

beforeEach(function () {
    $this->business = Business::factory()->create(['currency' => 'UGX']);
    $this->actingAs($this->business->owner);
});

test('if the AI thought it was a contract, the form still starts as an invoice', function () {
    $document = Document::factory()->for($this->business)->reviewRequired()->create(['type' => DocumentType::Other]);
    aiExtraction($document, overrides: ['detected_type' => 'contract']);

    Livewire::test('pages::review.show', ['document' => $document])->assertSet('form.type', 'invoice');
});

test('a type chosen by hand wins over the AI\'s guess', function () {
    $document = Document::factory()->for($this->business)->reviewRequired()->create(['type' => DocumentType::Receipt]);
    aiExtraction($document);

    Livewire::test('pages::review.show', ['document' => $document])->assertSet('form.type', 'receipt');
});

test('with no currency found, the business currency is used', function () {
    $document = Document::factory()->for($this->business)->reviewRequired()->create();
    aiExtraction($document, ['currency' => null]);

    Livewire::test('pages::review.show', ['document' => $document])->assertSet('form.currency', 'UGX');
});

test('missing and edited fields are labelled', function () {
    $document = Document::factory()->for($this->business)->reviewRequired()->create();
    aiExtraction($document, ['document_number' => null]);

    Livewire::test('pages::review.show', ['document' => $document])
        ->assertSee('Not found – please enter')
        ->set('form.supplier', 'Different Supplier Ltd')
        ->assertSee('Edited')
        ->assertSee('AI read: Savannah Office Supplies Ltd');
});
