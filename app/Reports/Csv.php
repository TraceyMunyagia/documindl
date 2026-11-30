<?php

declare(strict_types=1);

namespace App\Reports;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class Csv
{
    /**
     * Streams rows as they're produced, so a 50,000-row export uses as little memory as a 5-row one.
     *
     * @param  list<string>  $header
     * @param  iterable<list<mixed>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // byte-order mark: Excel then reads UTF-8 correctly

            fputcsv($out, $header, escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row), escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Spreadsheets run cells starting with = + - @ as formulas, so those get a leading apostrophe. */
    public static function safe(mixed $value): string
    {
        $value = match (true) {
            $value === null => '',
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'Yes' : 'No',
            default => (string) $value,
        };

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'{$value}" : $value;
    }

    public static function amount(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    }
}
