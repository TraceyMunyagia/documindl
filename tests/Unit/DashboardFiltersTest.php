<?php

use App\Analytics\DashboardFilters;
use App\Enums\InvoiceStatus;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->today = CarbonImmutable::parse('2026-11-30'); // a Monday
});

function filterDates(DashboardFilters $filters): array
{
    return [$filters->from->toDateString(), $filters->to->toDateString()];
}

it('defaults to this month so far', function () {
    $filters = DashboardFilters::fromInput([], $this->today);

    expect($filters->range)->toBe('month')
        ->and(filterDates($filters))->toBe(['2026-11-01', '2026-11-30'])
        ->and($filters->days())->toBe(30)
        ->and($filters->bucket())->toBe('day')
        ->and($filters->label())->toBe('1 Nov – 30 Nov 2026');
});

it('understands the preset ranges', function (string $preset, array $expected, string $bucket) {
    $filters = DashboardFilters::fromInput(['range' => $preset], $this->today);

    expect(filterDates($filters))->toBe($expected)
        ->and($filters->bucket())->toBe($bucket);
})->with([
    'last 30 days' => ['30d', ['2026-11-01', '2026-11-30'], 'day'],
    'last 90 days' => ['90d', ['2026-09-02', '2026-11-30'], 'week'],
    'this year' => ['year', ['2026-01-01', '2026-11-30'], 'month'],
]);

it('cleans up custom dates', function (array $input, array $expected) {
    expect(filterDates(DashboardFilters::fromInput(['range' => 'custom', ...$input], $this->today)))->toBe($expected);
})->with([
    'normal' => [['from' => '2026-11-10', 'to' => '2026-11-20'], ['2026-11-10', '2026-11-20']],
    'back to front' => [['from' => '2026-11-20', 'to' => '2026-11-10'], ['2026-11-10', '2026-11-20']],
    'impossible date' => [['from' => '2026-02-31', 'to' => '2026-11-20'], ['2026-11-01', '2026-11-20']],
    'not a date' => [['from' => 'yesterday', 'to' => 'nonsense'], ['2026-11-01', '2026-11-30']],
    'too long' => [['from' => '2015-01-01', 'to' => '2026-11-30'], ['2024-11-29', '2026-11-30']],
]);

it('ignores values it does not recognise', function () {
    $filters = DashboardFilters::fromInput(['range' => 'forever', 'category' => '1 OR 1=1', 'status' => 'hacked'], $this->today);

    expect($filters->range)->toBe('month')
        ->and($filters->category)->toBeNull()
        ->and($filters->status)->toBeNull();
});

it('keeps valid category and status values', function () {
    $filters = DashboardFilters::fromInput(['category' => '12', 'status' => 'paid'], $this->today);

    expect($filters->category)->toBe('12')
        ->and($filters->status)->toBe(InvoiceStatus::Paid);
});

it('compares with the same length of time just before', function () {
    [$from, $to] = DashboardFilters::fromInput([], $this->today)->previous();

    expect([$from->toDateString(), $to->toDateString()])->toBe(['2026-10-02', '2026-10-31']);
});
