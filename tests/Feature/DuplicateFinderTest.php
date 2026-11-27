<?php

use App\Enums\DuplicateLevel;
use App\Invoices\DuplicateCriteria;
use App\Invoices\DuplicateFinder;
use App\Models\Business;
use App\Models\Invoice;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);

    $this->original = Invoice::factory()->for($this->business)->create([
        'supplier_name' => 'Savannah Office Supplies Ltd',
        'invoice_number' => 'INV-2026-0142',
        'issue_date' => '2026-10-01',
        'currency' => 'KES',
        'total_cents' => 1366016,
    ]);
});

function dupCriteria(array $overrides = []): DuplicateCriteria
{
    return new DuplicateCriteria(...array_merge([
        'supplier' => 'Savannah Office Supplies Ltd',
        'number' => 'INV-2026-0142',
        'totalCents' => 1366016,
        'currency' => 'KES',
        'issueDate' => new DateTimeImmutable('2026-10-01'),
    ], $overrides));
}

function findDuplicates(Business $business, DuplicateCriteria $criteria, ?int $ignore = null)
{
    return app(DuplicateFinder::class)->find($business->id, $criteria, $ignore);
}

test('the same invoice written differently is an exact duplicate', function () {
    $matches = findDuplicates($this->business, dupCriteria([
        'supplier' => 'SAVANNAH OFFICE SUPPLIES LIMITED',
        'number' => 'inv 2026/0142',
    ]));

    expect($matches)->toHaveCount(1)
        ->and($matches->first()->level)->toBe(DuplicateLevel::Exact)
        ->and($matches->first()->invoice->is($this->original))->toBeTrue()
        ->and($matches->first()->reasons)->toBe(['Same supplier', 'Same invoice number', 'Same total', 'Same date']);
});

test('same supplier and number with a different total is very likely the same', function () {
    $match = findDuplicates($this->business, dupCriteria(['totalCents' => 1400000]))->sole();

    expect($match->level)->toBe(DuplicateLevel::Likely)
        ->and($match->level->isBlocking())->toBeTrue();
});

test('same number and total under a different supplier name is very likely the same', function () {
    $match = findDuplicates($this->business, dupCriteria(['supplier' => 'Nyali Packaging Ltd']))->sole();

    expect($match->level)->toBe(DuplicateLevel::Likely);
});

test('a small OCR typo in the supplier still counts as the same supplier', function () {
    $match = findDuplicates($this->business, dupCriteria(['supplier' => 'Savanah Ofice Supplies Ltd']))->sole();

    expect($match->level)->toBe(DuplicateLevel::Exact);
});

test('same supplier and total a few days apart is a possible duplicate', function () {
    $match = findDuplicates($this->business, dupCriteria([
        'number' => 'INV-2026-0150',
        'issueDate' => new DateTimeImmutable('2026-10-04'),
    ]))->sole();

    expect($match->level)->toBe(DuplicateLevel::Possible)
        ->and($match->level->isBlocking())->toBeFalse()
        ->and($match->reasons)->toContain('Dated 3 days apart');
});

test('a monthly bill for the same amount is not flagged', function () {
    expect(findDuplicates($this->business, dupCriteria([
        'number' => 'INV-2026-0199',
        'issueDate' => new DateTimeImmutable('2026-11-01'),
    ])))->toBeEmpty();
});

test('the same number from a different supplier with a different total is not flagged', function () {
    expect(findDuplicates($this->business, dupCriteria([
        'supplier' => 'Mlimani Electricals',
        'totalCents' => 500000,
    ])))->toBeEmpty();
});

test('an invoice is not reported as a duplicate of itself', function () {
    expect(findDuplicates($this->business, dupCriteria(), $this->original->id))->toBeEmpty();
});

test('other businesses are never searched', function () {
    expect(findDuplicates(Business::factory()->create(), dupCriteria()))->toBeEmpty();
});

test('nothing is searched without a number, or a supplier and total', function () {
    $matches = null;

    $queries = countQueries(function () use (&$matches) {
        $matches = findDuplicates($this->business, dupCriteria(['number' => null, 'totalCents' => null]));
    });

    expect($queries)->toBe(0)
        ->and($matches)->toBeEmpty();
});
