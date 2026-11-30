<?php

declare(strict_types=1);

namespace App\Insights;

use App\Analytics\DashboardFilters;
use App\Enums\InsightIntent;
use App\Enums\InvoiceStatus;
use App\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** A question, as DocuMind understood it, after every value has been checked. */
final readonly class Interpretation
{
    /** @param list<string> $notes things the user should know, e.g. an unknown category was ignored */
    public function __construct(
        public InsightIntent $intent,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?string $supplier = null,
        public ?string $category = null,      // a category ID, "none", or null for all
        public ?string $categoryName = null,
        public ?InvoiceStatus $status = null,
        public int $days = 7,
        public int $limit = 5,
        public ?string $reason = null,
        public array $notes = [],
    ) {}

    /**
     * Builds an Interpretation from the AI's JSON (or a suggestion). Nothing in $raw is trusted.
     *
     * @param  array<string, mixed>  $raw
     * @param  Collection<int, Category>  $categories  this business's categories
     */
    public static function fromModel(array $raw, CarbonImmutable $today, Collection $categories): self
    {
        $today = $today->startOfDay();
        $notes = [];

        $from = self::date($raw['from'] ?? null);
        $to = self::date($raw['to'] ?? null);

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        if ($to === null || $to > $today) {
            $to = $today; // spending can't be in the future
        }

        $from ??= $to->startOfMonth();

        if ($from > $to) {
            $from = $to->startOfMonth();
        }

        [$category, $categoryName] = [null, null];
        $wanted = self::text($raw['category'] ?? null, 60);

        if ($wanted !== null) {
            $lower = mb_strtolower($wanted);
            $match = $categories->first(fn (Category $option): bool => mb_strtolower($option->name) === $lower);

            if (in_array($lower, ['uncategorised', 'uncategorized', 'none'], true)) {
                [$category, $categoryName] = ['none', 'Uncategorised'];
            } elseif ($match !== null) {
                [$category, $categoryName] = [(string) $match->id, $match->name];
            } else {
                $notes[] = "There's no category called “{$wanted}”, so this covers every category.";
            }
        }

        return new self(
            intent: InsightIntent::tryFrom((string) ($raw['intent'] ?? '')) ?? InsightIntent::Unsupported,
            from: $from,
            to: $to,
            supplier: self::text($raw['supplier'] ?? null, 100),
            category: $category,
            categoryName: $categoryName,
            status: InvoiceStatus::tryFrom((string) ($raw['status'] ?? '')),
            days: self::number($raw['days'] ?? null, default: 7, min: 1, max: 60),
            limit: self::number($raw['limit'] ?? null, default: 5, min: 1, max: 20),
            reason: self::text($raw['reason'] ?? null, 200),
            notes: $notes,
        );
    }

    /** @param array<string, mixed> $data from toArray(), already checked when it was saved */
    public static function fromStored(array $data): self
    {
        return new self(
            intent: InsightIntent::tryFrom((string) ($data['intent'] ?? '')) ?? InsightIntent::Unsupported,
            from: CarbonImmutable::parse($data['from'] ?? 'today')->startOfDay(),
            to: CarbonImmutable::parse($data['to'] ?? 'today')->startOfDay(),
            supplier: $data['supplier'] ?? null,
            category: $data['category'] ?? null,
            categoryName: $data['category_name'] ?? null,
            status: InvoiceStatus::tryFrom((string) ($data['status'] ?? '')),
            days: (int) ($data['days'] ?? 7),
            limit: (int) ($data['limit'] ?? 5),
            reason: $data['reason'] ?? null,
            notes: $data['notes'] ?? [],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'intent' => $this->intent->value,
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'supplier' => $this->supplier,
            'category' => $this->category,
            'category_name' => $this->categoryName,
            'status' => $this->status?->value,
            'days' => $this->days,
            'limit' => $this->limit,
            'reason' => $this->reason,
            'notes' => $this->notes,
        ];
    }

    /** Short labels showing how the question was read, e.g. ["Total spending", "1 Nov – 30 Nov 2026", "Rent"]. @return list<string> */
    public function describe(): array
    {
        $parts = [$this->intent->label()];

        if ($this->intent->usesPeriod()) {
            $parts[] = (new DashboardFilters('custom', $this->from, $this->to, null, null))->label();
        }

        if ($this->intent === InsightIntent::UpcomingInvoices) {
            $parts[] = "Next {$this->days} days";
        }

        if ($this->intent === InsightIntent::TopSuppliers) {
            $parts[] = "Top {$this->limit}";
        }

        if ($this->supplier !== null && $this->intent === InsightIntent::SupplierSpending) {
            $parts[] = "Supplier: {$this->supplier}";
        }

        if ($this->categoryName !== null && $this->intent->usesPeriod()) {
            $parts[] = $this->categoryName;
        }

        if ($this->status !== null && $this->intent->usesPeriod()) {
            $parts[] = $this->status->label().' only';
        }

        return $parts;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function number(mixed $value, int $default, int $min, int $max): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }
}
