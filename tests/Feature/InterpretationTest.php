<?php

use App\Enums\InsightIntent;
use App\Enums\InvoiceStatus;
use App\Insights\Interpretation;
use App\Models\Business;
use App\Models\Category;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
    $this->rent = Category::factory()->for($this->business)->create(['name' => 'Rent']);
});

function readQuestion(array $raw): Interpretation
{
    return Interpretation::fromModel($raw, CarbonImmutable::parse('2026-11-30'), Category::query()->get());
}

function readDates(Interpretation $reading): array
{
    return [$reading->from->toDateString(), $reading->to->toDateString()];
}

it('turns anything unknown into unsupported', function (mixed $intent) {
    expect(readQuestion(['intent' => $intent])->intent)->toBe(InsightIntent::Unsupported);
})->with(['drop_tables', '', null, 42]);

it('checks and fixes dates', function (array $raw, array $expected) {
    expect(readDates(readQuestion(['intent' => 'spending_total', ...$raw])))->toBe($expected);
})->with([
    'none given' => [[], ['2026-11-01', '2026-11-30']],
    'back to front' => [['from' => '2026-11-20', 'to' => '2026-11-10'], ['2026-11-10', '2026-11-20']],
    'future end' => [['from' => '2026-11-10', 'to' => '2026-12-31'], ['2026-11-10', '2026-11-30']],
    'future start' => [['from' => '2027-01-01'], ['2026-11-01', '2026-11-30']],
    'impossible date' => [['from' => '2026-02-31', 'to' => '2026-03-15'], ['2026-03-01', '2026-03-15']],
    'not a date' => [['from' => 'last tuesday', 'to' => 'soon'], ['2026-11-01', '2026-11-30']],
]);

it('matches categories in this business only', function () {
    $other = Category::factory()->for(Business::factory()->create())->create(['name' => 'Secret']);

    $rent = readQuestion(['intent' => 'spending_total', 'category' => 'RENT']);
    $none = readQuestion(['intent' => 'spending_total', 'category' => 'uncategorized']);
    $secret = readQuestion(['intent' => 'spending_total', 'category' => 'Secret']);

    expect([$rent->category, $rent->categoryName])->toBe([(string) $this->rent->id, 'Rent'])
        ->and($none->category)->toBe('none')
        ->and($secret->category)->toBeNull()
        ->and($secret->category)->not->toBe((string) $other->id)
        ->and($secret->notes)->toBe(["There's no category called “Secret”, so this covers every category."]);
});

it('clamps numbers and tidies text', function () {
    $reading = readQuestion([
        'intent' => 'top_suppliers',
        'limit' => 5000,
        'days' => -3,
        'status' => 'hacked',
        'supplier' => "  Savannah \n Office  ",
    ]);

    expect($reading->limit)->toBe(20)
        ->and($reading->days)->toBe(1)
        ->and($reading->status)->toBeNull()
        ->and($reading->supplier)->toBe('Savannah Office');
});

it('survives being saved and loaded', function () {
    $reading = readQuestion([
        'intent' => 'spending_total', 'from' => '2026-10-01', 'to' => '2026-10-31', 'category' => 'Rent', 'status' => 'paid',
    ]);

    $loaded = Interpretation::fromStored(json_decode(json_encode($reading->toArray()), true));

    expect($loaded->toArray())->toBe($reading->toArray())
        ->and($loaded->status)->toBe(InvoiceStatus::Paid)
        ->and($loaded->describe())->toBe(['Total spending', '1 Oct – 31 Oct 2026', 'Rent', 'Paid only']);
});
