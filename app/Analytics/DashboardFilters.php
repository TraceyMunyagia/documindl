<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Enums\InvoiceStatus;
use Carbon\CarbonImmutable;

/**
 * The dashboard's period, category and status, cleaned up from untrusted URL values.
 * Dates are plain calendar dates in the business's timezone.
 */
final readonly class DashboardFilters
{
    public const array RANGES = [
        'month' => 'This month',
        '30d' => 'Last 30 days',
        '90d' => 'Last 90 days',
        'year' => 'This year',
        'custom' => 'Custom dates',
    ];

    private const int MAX_DAYS = 731; // about two years

    public function __construct(
        public string $range,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?string $category,      // a category ID, "none", or null for all
        public ?InvoiceStatus $status,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromInput(array $input, CarbonImmutable $today): self
    {
        $today = $today->startOfDay();
        $range = array_key_exists((string) ($input['range'] ?? ''), self::RANGES) ? (string) $input['range'] : 'month';

        [$from, $to] = match ($range) {
            '30d' => [$today->subDays(29), $today],
            '90d' => [$today->subDays(89), $today],
            'year' => [$today->startOfYear(), $today],
            'custom' => self::custom($input, $today),
            default => [$today->startOfMonth(), $today],
        };

        $category = (string) ($input['category'] ?? '');

        return new self(
            range: $range,
            from: $from,
            to: $to,
            category: $category === 'none' || ctype_digit($category) ? $category : null,
            status: InvoiceStatus::tryFrom((string) ($input['status'] ?? '')),
        );
    }

    public function days(): int
    {
        return (int) round($this->from->diffInDays($this->to)) + 1;
    }

    /** Group a chart by day, week or month so it never has too many bars. */
    public function bucket(): string
    {
        return match (true) {
            $this->days() <= 31 => 'day',
            $this->days() <= 92 => 'week',
            default => 'month',
        };
    }

    /** The same length of time just before this period, for comparisons. @return array{CarbonImmutable, CarbonImmutable} */
    public function previous(): array
    {
        $to = $this->from->subDay();

        return [$to->subDays($this->days() - 1), $to];
    }

    public function label(): string
    {
        if ($this->from->equalTo($this->to)) {
            return $this->to->format('j M Y');
        }

        $start = $this->from->format($this->from->year === $this->to->year ? 'j M' : 'j M Y');

        return "{$start} – {$this->to->format('j M Y')}";
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private static function custom(array $input, CarbonImmutable $today): array
    {
        $from = self::date($input['from'] ?? null) ?? $today->startOfMonth();
        $to = self::date($input['to'] ?? null) ?? $today;

        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS);
        }

        return [$from, $to];
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
    }
}
