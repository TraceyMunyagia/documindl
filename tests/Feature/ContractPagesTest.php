<?php

use App\Enums\BusinessRole;
use App\Enums\ContractStatus;
use App\Enums\DocumentType;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Contract;
use App\Models\Document;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-30 09:00'));
    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->actingAs($this->owner);
});

test('a manager can record a contract from a document', function () {
    $document = Document::factory()->for($this->business)->create(['original_name' => 'shop-lease.pdf']);

    Livewire::withQueryParams(['document' => $document->id])
        ->test('pages::contracts.create')
        ->assertSet('form.title', 'shop-lease')
        ->set('form.title', 'Shop lease')
        ->set('form.counterparty', 'Kilimani Properties Ltd')
        ->set('form.start_date', '2026-04-01')
        ->set('form.end_date', '2027-03-31')
        ->set('form.auto_renews', true)
        ->set('form.renewal_months', '12')
        ->set('form.notice_days', '90')
        ->set('form.value', '85,000')
        ->set('form.billing_period', 'monthly')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $contract = Contract::sole();

    expect($contract)
        ->document_id->toBe($document->id)
        ->value_cents->toBe(8_500_000)
        ->and($contract->noticeDeadline()->toDateString())->toBe('2026-12-31')
        ->and($contract->status(now()))->toBe(ContractStatus::Active)
        ->and($document->fresh()->type)->toBe(DocumentType::Contract)
        ->and(AuditLog::where('action', 'contract.created')->exists())->toBeTrue();
});

test('the AI fills in suggestions, and nothing it says is trusted', function () {
    enableInsightsAi();
    $document = Document::factory()->for($this->business)->create(['extracted_text' => 'LEASE AGREEMENT between Kilimani Properties Ltd and …']);
    Http::fake(['*' => insightReply([
        'title' => 'Shop lease', 'counterparty' => 'Kilimani Properties Ltd', 'start_date' => '2026-04-01',
        'end_date' => '2027-02-30', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 90,
        'value' => '85,000.00', 'currency' => 'kes', 'billing_period' => 'weekly',
    ])]);

    Livewire::withQueryParams(['document' => $document->id])
        ->test('pages::contracts.create')
        ->call('fillWithAi')
        ->assertSet('form.counterparty', 'Kilimani Properties Ltd')
        ->assertSet('form.notice_days', '90')
        ->assertSet('form.auto_renews', true)
        ->assertSet('form.value', '85000.00')
        ->assertSet('form.currency', 'KES')
        ->assertSet('form.end_date', '')        // 30 February dropped
        ->assertSet('form.billing_period', '')  // "weekly" dropped
        ->assertSee('Check every field');

    Http::assertSent(fn ($request): bool => str_contains($request->body(), 'LEASE AGREEMENT'));
    expect(Contract::count())->toBe(0); // nothing saved until a person saves
});

test('with the AI off, filling in explains itself', function () {
    $document = Document::factory()->for($this->business)->create(['extracted_text' => 'Some text']);
    Http::fake();

    Livewire::withQueryParams(['document' => $document->id])
        ->test('pages::contracts.create')
        ->call('fillWithAi')
        ->assertHasErrors('ai');

    Http::assertNothingSent();
});

test('contract dates are validated', function () {
    Livewire::test('pages::contracts.create')
        ->set('form.title', 'Lease')
        ->set('form.counterparty', 'Landlord')
        ->set('form.start_date', '2026-05-01')
        ->set('form.end_date', '2026-04-01')
        ->set('form.auto_renews', true)
        ->set('form.value', 'lots')
        ->call('save')
        ->assertHasErrors(['form.end_date', 'form.auto_renews', 'form.value']);
});

test('employees can view contracts but not change them', function () {
    $contract = Contract::factory()->for($this->business)->create();
    $employee = memberOf($this->business, BusinessRole::Employee);
    $this->actingAs($employee);

    $this->get(route('contracts.index'))->assertOk()->assertSee($contract->title)->assertDontSee('New contract');
    $this->get(route('contracts.show', $contract))->assertOk()->assertDontSee('Mark cancelled');
    $this->get(route('contracts.create'))->assertForbidden();

    Livewire::test('pages::contracts.show', ['contract' => $contract])->call('edit')->assertForbidden();
});

test('another business’s contract is not found', function () {
    $theirs = Contract::factory()->for(Business::factory()->create())->create();

    $this->get(route('contracts.show', $theirs))->assertNotFound();
});

test('the list filters by status and search', function () {
    Contract::factory()->for($this->business)->renewing(noticeDays: 90)->create(['title' => 'Shop lease', 'start_date' => '2026-03-11', 'end_date' => '2027-03-10']);
    Contract::factory()->for($this->business)->create(['title' => 'Cleaning services', 'start_date' => '2026-01-01', 'end_date' => '2026-12-20']);
    Contract::factory()->for($this->business)->create(['title' => 'Van hire', 'start_date' => '2025-01-01', 'end_date' => '2026-10-31']);

    Livewire::test('pages::contracts.index')
        ->assertSee('Shop lease')->assertSee('Cleaning services')->assertDontSee('Van hire')
        ->set('show', 'notice')->assertSee('Shop lease')->assertDontSee('Cleaning services')
        ->set('show', 'expired')->assertSee('Van hire')->assertDontSee('Shop lease')
        ->set('show', 'all')->set('q', 'clean')->assertSee('Cleaning services')->assertDontSee('Van hire');
});

test('a manager can edit and cancel a contract', function () {
    $contract = Contract::factory()->for($this->business)->create(['title' => 'Old title']);

    Livewire::test('pages::contracts.show', ['contract' => $contract])
        ->call('edit')
        ->set('form.title', 'New title')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('New title')
        ->call('cancelContract')
        ->assertSee('Cancelled');

    expect($contract->fresh())
        ->title->toBe('New title')
        ->cancelled_by->toBe($this->owner->id)
        ->and(AuditLog::whereIn('action', ['contract.updated', 'contract.cancelled'])->count())->toBe(2);
});
