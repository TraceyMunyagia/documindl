<?php

use App\Invoices\InvoiceKeys;

it('treats different spellings of the same supplier as equal', function (string $a, string $b) {
    expect(InvoiceKeys::supplier($a))->toBe(InvoiceKeys::supplier($b));
})->with([
    'legal suffix' => ['Savannah Office Supplies Ltd', 'SAVANNAH OFFICE SUPPLIES LIMITED'],
    'punctuation' => ['Savannah Office Supplies Ltd.', 'Savannah Office-Supplies, Ltd'],
    'ampersand' => ['Kamau & Sons', 'Kamau and Sons Limited'],
]);

it('keeps different suppliers apart', function () {
    expect(InvoiceKeys::supplier('Nyali Packaging Ltd'))->not->toBe(InvoiceKeys::supplier('Nyali Printing Ltd'));
});

it('treats different formats of the same invoice number as equal', function (string $raw) {
    expect(InvoiceKeys::number($raw))->toBe('INV20260142');
})->with(['INV-2026-0142', 'inv 2026/0142', ' INV.2026.0142 ']);

it('returns empty keys for empty input', function () {
    expect(InvoiceKeys::supplier(null))->toBe('')
        ->and(InvoiceKeys::number('   '))->toBe('');
});
