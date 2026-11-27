<?php

use App\Actions\Documents\UploadDocument;
use App\Enums\DocumentStatus;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Document;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-15 09:00'));

    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->actingAs($this->owner);

    $this->existing = Invoice::factory()->for($this->business)->create([
        'supplier_name' => 'Savannah Office Supplies Ltd',
        'invoice_number' => 'INV-2026-0142',
        'issue_date' => '2026-10-01',
        'due_date' => '2026-10-31',
        'currency' => 'KES',
        'total_cents' => 1366016,
        'tax_cents' => 188416,
    ]);

    // The same invoice again, read with different spelling and punctuation.
    $this->document = Document::factory()->for($this->business)->reviewRequired()->create(['uploaded_by' => $this->owner->id]);
    aiExtraction($this->document, [
        'supplier_name' => 'SAVANNAH OFFICE SUPPLIES LIMITED',
        'document_number' => 'INV 2026/0142',
    ]);
});

test('the review screen warns about an exact duplicate', function () {
    Livewire::test('pages::review.show', ['document' => $this->document])
        ->assertSee('This may already be saved')
        ->assertSee('Exact duplicate')
        ->assertSee('INV-2026-0142');
});

test('saving is blocked until the reviewer confirms it is a different invoice', function () {
    $page = Livewire::test('pages::review.show', ['document' => $this->document])
        ->call('save')
        ->assertHasErrors('confirmNotDuplicate');

    expect(Invoice::count())->toBe(1)
        ->and($this->document->fresh()->status)->toBe(DocumentStatus::ReviewRequired);

    $page->set('confirmNotDuplicate', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('review.index'));

    expect(Invoice::count())->toBe(2)
        ->and(AuditLog::where('action', 'invoice.duplicate_overridden')->exists())->toBeTrue();
});

test('marking it as a duplicate completes the document without a new invoice', function () {
    Livewire::test('pages::review.show', ['document' => $this->document])
        ->call('markDuplicate', $this->existing->id)
        ->assertRedirect(route('review.index'));

    $fresh = $this->document->fresh();

    expect($fresh->status)->toBe(DocumentStatus::Completed)
        ->and($fresh->duplicate_of_invoice_id)->toBe($this->existing->id)
        ->and($fresh->latestExtraction->verified_at)->not->toBeNull()
        ->and(Invoice::count())->toBe(1);
});

test('a different number with the same supplier and total is only a warning', function () {
    Livewire::test('pages::review.show', ['document' => $this->document])
        ->set('form.documentNumber', 'INV-2026-0199')
        ->assertSee('Possibly the same invoice')
        ->assertDontSee('This may already be saved')
        ->call('save')
        ->assertHasNoErrors();

    expect(Invoice::count())->toBe(2);
});

test('another business\'s invoices are never matched, or used as the original', function () {
    $foreign = Invoice::factory()->for(Business::factory())->create();
    $this->existing->delete();

    Livewire::test('pages::review.show', ['document' => $this->document])
        ->assertDontSee('This may already be saved')
        ->call('markDuplicate', $foreign->id)
        ->assertNotFound();
});

test('uploading the same invoice twice is caught on the review screen', function () {
    $this->existing->delete();

    Storage::fake('documents');
    Process::fake(['*pdftotext*' => Process::result(sampleInvoiceText().str_repeat("Line item\n", 5))]);

    $first = app(UploadDocument::class)->handle(fakePdf('invoice.pdf'), $this->owner, $this->business);
    processNow($first);

    Livewire::test('pages::review.show', ['document' => $first->fresh()])
        ->assertDontSee('This may already be saved')
        ->call('save')
        ->assertHasNoErrors();

    // Different bytes (so the Week 4 checksum check lets it in), same invoice.
    $second = app(UploadDocument::class)->handle(fakePdf('invoice-resent.pdf', 'resent copy'), $this->owner, $this->business);
    processNow($second);

    Livewire::test('pages::review.show', ['document' => $second->fresh()])
        ->assertSee('This may already be saved')
        ->assertSee('Exact duplicate');
});
