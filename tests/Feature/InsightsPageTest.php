<?php

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\InsightQuestion;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->actingAs($this->owner);
});

test('the page loads for members', function () {
    $this->get(route('insights.index'))
        ->assertOk()
        ->assertSee('Ask a question')
        ->assertSee('Which invoices are overdue?');
});

test('suggested questions work without the AI', function () {
    Http::fake();

    Livewire::test('pages::insights.index')
        ->call('suggest', 'overdue')
        ->assertSee('No invoices are overdue right now.')
        ->assertSee('Understood as');

    expect(InsightQuestion::sole())
        ->used_ai->toBeFalse()
        ->status->toBe(InsightQuestion::ANSWERED);

    Http::assertNothingSent();
});

test('typed questions explain when the AI is off', function () {
    Livewire::test('pages::insights.index')
        ->assertSee('The AI is switched off')
        ->set('question', 'How much do we owe?')
        ->call('ask')
        ->assertHasErrors('question');

    expect(InsightQuestion::count())->toBe(0);
});

test('a typed question is interpreted, answered and saved', function () {
    enableInsightsAi();
    Http::fake(['*' => insightReply(['intent' => 'outstanding_total'])]);

    $page = Livewire::test('pages::insights.index')
        ->set('question', 'How much do we owe?')
        ->call('ask')
        ->assertHasNoErrors()
        ->assertSet('question', '')
        ->assertSee("You don't owe anything right now.");

    $saved = InsightQuestion::sole();

    expect($saved)
        ->question->toBe('How much do we owe?')
        ->used_ai->toBeTrue()
        ->model->toBe('gemini-test-model')
        ->input_tokens->toBe(900);

    $page->assertSet('showing', $saved->id);
});

test('unsupported questions are honest and offer suggestions', function () {
    enableInsightsAi();
    Http::fake(['*' => insightReply(['intent' => 'unsupported', 'reason' => 'I can only answer questions about spending and invoices.'])]);

    Livewire::test('pages::insights.index')
        ->set('question', 'Write me a poem about rent')
        ->call('ask')
        ->assertSee("I can't answer that yet.")
        ->assertSee('I can only answer questions about spending and invoices.')
        ->assertSee('You could ask');

    expect(InsightQuestion::sole()->status)->toBe(InsightQuestion::UNSUPPORTED);
});

test('questions are validated', function (string $question) {
    enableInsightsAi();
    Http::fake();

    Livewire::test('pages::insights.index')
        ->set('question', $question)
        ->call('ask')
        ->assertHasErrors('question');

    Http::assertNothingSent();
})->with([
    'empty' => '',
    'too short' => 'hi',
    'too long' => str_repeat('a', 301),
]);

test('the daily limit stops typed questions', function () {
    enableInsightsAi();
    config(['documind.insights.daily_ai_questions' => 1]);
    Http::fake(['*' => insightReply(['intent' => 'outstanding_total'])]);

    Livewire::test('pages::insights.index')
        ->set('question', 'How much do we owe?')
        ->call('ask')
        ->assertHasNoErrors()
        ->set('question', 'And what is overdue?')
        ->call('ask')
        ->assertHasErrors('question')
        ->call('suggest', 'overdue')
        ->assertSee('No invoices are overdue right now.');

    Http::assertSentCount(1);
});

test('refreshing re-runs the question without the AI', function () {
    enableInsightsAi();
    Http::fake(['*' => insightReply(['intent' => 'outstanding_total'])]);

    $page = Livewire::test('pages::insights.index')->set('question', 'How much do we owe?')->call('ask');
    $first = InsightQuestion::sole();

    $page->call('refresh', $first->id);

    expect(InsightQuestion::count())->toBe(2)
        ->and(InsightQuestion::latest('id')->first()->used_ai)->toBeFalse();

    Http::assertSentCount(1);
});

test('you only ever see your own questions', function () {
    $manager = memberOf($this->business, BusinessRole::Manager);

    Livewire::actingAs($manager)->test('pages::insights.index')->call('suggest', 'owed');
    $theirs = InsightQuestion::sole();

    $page = Livewire::actingAs($this->owner)
        ->withQueryParams(['answer' => $theirs->id])
        ->test('pages::insights.index');

    expect($page->instance()->current)->toBeNull()
        ->and($page->instance()->history)->toBeEmpty();

    $page->call('refresh', $theirs->id)->assertNotFound();

    expect(InsightQuestion::count())->toBe(1);
});

test('clearing history removes only your questions', function () {
    $manager = memberOf($this->business, BusinessRole::Manager);
    Livewire::actingAs($manager)->test('pages::insights.index')->call('suggest', 'owed');

    Livewire::actingAs($this->owner)
        ->test('pages::insights.index')
        ->call('suggest', 'overdue')
        ->call('clearHistory')
        ->assertSee('Questions you ask will be saved here.');

    expect(InsightQuestion::withoutGlobalScopes()->pluck('user_id')->all())->toBe([$manager->id]);
});

test('old questions are pruned', function () {
    Livewire::test('pages::insights.index')->call('suggest', 'owed')->call('suggest', 'overdue');
    InsightQuestion::query()->oldest('id')->first()->forceFill(['created_at' => now()->subDays(200)])->save();

    $this->artisan('model:prune', ['--model' => [InsightQuestion::class]])->assertSuccessful();

    expect(InsightQuestion::count())->toBe(1);
});
