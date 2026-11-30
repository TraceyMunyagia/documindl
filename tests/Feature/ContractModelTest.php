<?php

use App\Enums\ContractStatus;
use App\Models\Business;
use App\Models\Contract;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
    $this->today = CarbonImmutable::parse('2026-11-30');
});

function contractWith(Business $business, array $attributes): Contract
{
    return Contract::factory()->for($business)->create(['start_date' => '2025-12-01', ...$attributes]);
}

it('works out the notice deadline', function () {
    $contract = contractWith($this->business, ['end_date' => '2027-03-31', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 90]);

    expect($contract->noticeDeadline()->toDateString())->toBe('2026-12-31')
        ->and(Contract::daysUntil($contract->noticeDeadline(), $this->today))->toBe(31);
});

it('works out the status from the dates', function (array $attributes, ContractStatus $expected) {
    expect(contractWith($this->business, $attributes)->status($this->today))->toBe($expected);
})->with([
    'open-ended' => [['end_date' => null], ContractStatus::Active],
    'far away' => [['end_date' => '2027-06-30'], ContractStatus::Active],
    'ending in 20 days' => [['end_date' => '2026-12-20'], ContractStatus::EndingSoon],
    'ends today' => [['end_date' => '2026-11-30'], ContractStatus::EndingSoon],
    'notice due in 10 days' => [['end_date' => '2027-03-10', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 90], ContractStatus::NoticeDue],
    'notice passed, renews soon' => [['end_date' => '2026-12-20', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 30], ContractStatus::EndingSoon],
    'ended yesterday' => [['end_date' => '2026-11-29'], ContractStatus::Expired],
    'cancelled' => [['end_date' => '2027-06-30', 'cancelled_at' => '2026-11-01 10:00'], ContractStatus::Cancelled],
]);

it('says renews soon rather than ending soon for auto-renewing contracts', function () {
    $contract = contractWith($this->business, ['end_date' => '2026-12-20', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 30]);

    expect($contract->statusLabel($this->today))->toBe('Renews soon');
});

it('has scopes that agree with status()', function () {
    $contracts = collect([
        contractWith($this->business, ['title' => 'Open', 'end_date' => null]),
        contractWith($this->business, ['title' => 'Far', 'end_date' => '2027-06-30']),
        contractWith($this->business, ['title' => 'Ending', 'end_date' => '2026-12-20']),
        contractWith($this->business, ['title' => 'Notice', 'end_date' => '2027-03-10', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 90]),
        contractWith($this->business, ['title' => 'Expired', 'end_date' => '2026-11-29']),
        contractWith($this->business, ['title' => 'Cancelled', 'end_date' => '2027-06-30', 'cancelled_at' => '2026-11-01 10:00']),
    ]);
    $titles = fn ($query) => $query->orderBy('title')->pluck('title')->all();

    expect($titles(Contract::query()->noticeDueWithin($this->today)))->toBe(['Notice'])
        ->and($titles(Contract::query()->endingWithin($this->today)))->toBe(['Ending'])
        ->and($titles(Contract::query()->expired($this->today)))->toBe(['Expired'])
        ->and($titles(Contract::query()->cancelled()))->toBe(['Cancelled'])
        ->and($titles(Contract::query()->current($this->today)))->toBe(['Ending', 'Far', 'Notice', 'Open']);

    foreach ($contracts as $contract) {
        $inNotice = Contract::query()->noticeDueWithin($this->today)->whereKey($contract->id)->exists();
        expect($inNotice)->toBe($contract->status($this->today) === ContractStatus::NoticeDue);
    }
});

it('keeps each business to its own contracts', function () {
    contractWith(Business::factory()->create(), ['title' => 'Someone else’s lease', 'end_date' => '2027-01-01']);

    expect(Contract::count())->toBe(0);
});
