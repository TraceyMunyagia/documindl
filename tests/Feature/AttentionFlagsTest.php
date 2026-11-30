<?php

use App\Attention\AttentionFlags;
use App\Enums\ApprovalStatus;
use App\Enums\DocumentStatus;
use App\Models\Business;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Task;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 09:00'));
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
});

function flagCounts(Business $business): array
{
    return collect(app(AttentionFlags::class)->for($business))
        ->mapWithKeys(fn ($flag) => [$flag->key => $flag->count])
        ->all();
}

test('all clear when nothing needs attention', function () {
    expect(flagCounts($this->business))->toBe([]);

    $this->get(route('dashboard'))->assertSee('All clear');
});

test('each kind of problem is counted, most urgent first', function () {
    Invoice::factory()->for($this->business)->create(['issue_date' => '2026-10-10', 'due_date' => '2026-11-10']);
    Invoice::factory()->for($this->business)->create(['approval_status' => ApprovalStatus::Submitted, 'submitted_at' => now()->subDays(4)]);
    Document::factory()->for($this->business)->create(['status' => DocumentStatus::Failed]);
    Document::factory()->for($this->business)->create(['status' => DocumentStatus::Processing, 'updated_at' => now()->subHour()]);
    Document::factory()->for($this->business)->reviewRequired()->create(['updated_at' => now()->subDays(3)]);
    Document::factory()->for($this->business)->create(['status' => DocumentStatus::Completed, 'category_id' => null]);
    Task::factory()->for($this->business)->create(['due_date' => '2026-11-12']);

    expect(flagCounts($this->business))->toBe([
        'overdue_invoices' => 1,
        'failed_documents' => 1,
        'stuck_processing' => 1,
        'waiting_approval' => 1,
        'stuck_review' => 1,
        'overdue_tasks' => 1,
        'uncategorised' => 1,
    ]);
});

test('recent items are not flagged yet', function () {
    Invoice::factory()->for($this->business)->create(['approval_status' => ApprovalStatus::Submitted, 'submitted_at' => now()->subDay()]);
    Document::factory()->for($this->business)->create(['status' => DocumentStatus::Processing, 'updated_at' => now()->subMinutes(5)]);
    Document::factory()->for($this->business)->reviewRequired()->create(['updated_at' => now()->subDay()]);

    expect(flagCounts($this->business))->toBe([]);
});

test('other businesses are not counted', function () {
    Document::factory()->for(Business::factory())->create(['status' => DocumentStatus::Failed]);

    expect(flagCounts($this->business))->toBe([]);
});

test('the dashboard shows each flag as a link to the filtered list', function () {
    Invoice::factory()->for($this->business)->create(['issue_date' => '2026-10-10', 'due_date' => '2026-11-10']);

    $this->get(route('dashboard'))
        ->assertSee('Needs attention')
        ->assertSee('Overdue invoices')
        ->assertSee('/invoices?show=overdue', false);
});
