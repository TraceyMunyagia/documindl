<?php

declare(strict_types=1);

namespace App\Insights;

/** What the user sees. Saved as JSON with the question, so history shows the answer as it was. */
final readonly class Answer
{
    /**
     * @param  list<string>  $columns
     * @param  list<array{cells: list<string>, url: string|null}>  $rows  the first cell links to the record
     * @param  list<array{label: string, start: string, cents: int}>  $chart
     * @param  array{label: string, url: string}|null  $link
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $sentence,
        public array $columns = [],
        public array $rows = [],
        public array $chart = [],
        public ?string $chartCaption = null,
        public ?string $currency = null,
        public ?array $link = null,
        public array $notes = [],
        public bool $answered = true,
    ) {}

    public static function unsupported(?string $reason): self
    {
        return new self(
            sentence: "I can't answer that yet.",
            notes: [$reason ?? 'I can answer questions about spending, categories, suppliers and invoices. Try one of the suggestions.'],
            answered: false,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            sentence: (string) ($data['sentence'] ?? ''),
            columns: $data['columns'] ?? [],
            rows: $data['rows'] ?? [],
            chart: $data['chart'] ?? [],
            chartCaption: $data['chartCaption'] ?? null,
            currency: $data['currency'] ?? null,
            link: $data['link'] ?? null,
            notes: $data['notes'] ?? [],
            answered: (bool) ($data['answered'] ?? true),
        );
    }
}
