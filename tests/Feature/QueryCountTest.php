<?php

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Category;
use App\Models\Document;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->actingAs($this->owner);

    $this->categories = Category::factory()->count(3)->for($this->business)->create();
    $this->uploaders = collect([$this->owner, memberOf($this->business, BusinessRole::Employee), memberOf($this->business, BusinessRole::Manager)]);
});

function addDocuments(Business $business, int $count, $categories, $uploaders, array $state = []): void
{
    for ($i = 0; $i < $count; $i++) {
        Document::factory()->for($business)->create(array_merge([
            'category_id' => $categories->random()->id,
            'uploaded_by' => $uploaders->random()->id,
        ], $state));
    }
}

test('the documents list does not run more queries for more rows', function () {
    addDocuments($this->business, 3, $this->categories, $this->uploaders);
    $few = countQueries(fn () => $this->get(route('documents.index'))->assertOk());

    addDocuments($this->business, 20, $this->categories, $this->uploaders);
    $many = countQueries(fn () => $this->get(route('documents.index'))->assertOk());

    expect($many)->toBe($few);
});

test('the review queue does not run more queries for more rows', function () {
    $create = function (int $count): void {
        for ($i = 0; $i < $count; $i++) {
            $document = Document::factory()->for($this->business)->reviewRequired()->create(['uploaded_by' => $this->owner->id]);
            aiExtraction($document);
        }
    };

    $create(2);
    $few = countQueries(fn () => $this->get(route('review.index'))->assertOk());

    $create(12);
    $many = countQueries(fn () => $this->get(route('review.index'))->assertOk());

    expect($many)->toBe($few);
});

test('the dashboard does not run more queries for more documents', function () {
    addDocuments($this->business, 2, $this->categories, $this->uploaders);
    $few = countQueries(fn () => $this->get(route('dashboard'))->assertOk());

    addDocuments($this->business, 15, $this->categories, $this->uploaders);
    $many = countQueries(fn () => $this->get(route('dashboard'))->assertOk());

    expect($many)->toBe($few);
});

test('the team page does not run more queries for more members', function () {
    $few = countQueries(fn () => $this->get(route('team.index'))->assertOk());

    foreach (range(1, 8) as $ignored) {
        memberOf($this->business, BusinessRole::Employee);
    }

    $many = countQueries(fn () => $this->get(route('team.index'))->assertOk());

    expect($many)->toBe($few);
});
