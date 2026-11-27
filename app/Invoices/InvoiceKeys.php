<?php

declare(strict_types=1);

namespace App\Invoices;

final class InvoiceKeys
{
    /** Words that don't help tell one supplier from another. */
    private const array IGNORED_WORDS = [
        'the', 'limited', 'ltd', 'plc', 'inc', 'incorporated', 'llc', 'co', 'company', 'corp', 'corporation',
    ];

    /** "SAVANNAH OFFICE SUPPLIES LIMITED" and "Savannah Office Supplies Ltd." → "savannahofficesupplies" */
    public static function supplier(?string $name): string
    {
        $name = str_replace('&', ' and ', mb_strtolower(trim((string) $name)));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_diff($words, self::IGNORED_WORDS));
    }

    /** "inv 2026/0142" and "INV-2026-0142" → "INV20260142" */
    public static function number(?string $number): string
    {
        return mb_strtoupper(preg_replace('/[^\p{L}\p{N}]/u', '', (string) $number) ?? '');
    }
}
