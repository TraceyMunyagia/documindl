<?php

namespace Database\Seeders;

use App\Actions\Documents\UploadDocument;
use App\Actions\Invoices\SubmitInvoiceForApproval;
use App\Enums\ApprovalStatus;
use App\Enums\BusinessRole;
use App\Enums\ContractBilling;
use App\Enums\DocumentType;
use App\Enums\InvoiceStatus;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Two businesses, so you can see isolation and switching.
     * Every account's password is "password".
     *
     * Kilimani Bakery: owner@ (Owner), manager@ (Manager), employee@ (Employee)
     * Savannah Logistics: hassan@ (Owner), owner@ (Employee)
     */
    public function run(): void
    {
        $owner = User::factory()->create(['name' => 'Demo Owner', 'email' => 'owner@documind.test']);
        $manager = User::factory()->create(['name' => 'Grace Wanjiku', 'email' => 'manager@documind.test']);
        $employee = User::factory()->create(['name' => 'Brian Otieno', 'email' => 'employee@documind.test']);
        $hassan = User::factory()->create(['name' => 'Hassan Ali', 'email' => 'hassan@documind.test']);

        $bakery = Business::factory()->for($owner, 'owner')->create(['name' => 'Kilimani Bakery Ltd']);
        $bakery->members()->attach([
            $manager->id => ['role' => BusinessRole::Manager->value],
            $employee->id => ['role' => BusinessRole::Employee->value],
        ]);
        $manager->switchBusiness($bakery);
        $employee->switchBusiness($bakery);

        $logistics = Business::factory()->for($hassan, 'owner')->create(['name' => 'Savannah Logistics Ltd']);
        $logistics->members()->attach($owner->id, ['role' => BusinessRole::Employee->value]);

        $this->seedRecords($bakery, uploader: $manager, assignee: $employee);
        $this->seedRecords($logistics, uploader: $hassan, assignee: $owner);

        BusinessInvitation::create([
            'business_id' => $bakery->id,
            'invited_by' => $owner->id,
            'email' => 'accountant@documind.test',
            'role' => BusinessRole::Employee,
            'token' => Str::random(64),
            'expires_at' => now()->addDays(7),
        ]);

        // Two real files so processing (and, from Week 7, extraction) has something to work on.
        // The upload queues ProcessDocument; the running queue worker picks them up.
        $upload = app(UploadDocument::class);

        foreach (['invoice-001.pdf', 'receipt-scan.jpg'] as $sample) {
            $path = base_path("tests/Fixtures/samples/{$sample}");

            if (is_file($path)) {
                $upload->handle(new UploadedFile($path, $sample, null, null, true), $manager, $bakery);
            }
        }
    }

    private function seedRecords(Business $business, User $uploader, User $assignee): void
    {
        $categories = collect([
            'Supplies' => 'amber',
            'Utilities' => 'sky',
            'Rent' => 'rose',
            'Transport' => 'emerald',
        ])->map(fn (string $color, string $name): Category => Category::factory()->for($business)->create([
            'name' => $name,
            'color' => $color,
        ]));

        $invoiceFactories = [
            Invoice::factory(),
            Invoice::factory(),
            Invoice::factory()->overdue(),
            Invoice::factory()->approved(),
            Invoice::factory()->paid(),
            Invoice::factory()->paid(),
        ];

        foreach ($invoiceFactories as $invoiceFactory) {
            $invoice = $invoiceFactory->for($business)->create();

            $document = Document::factory()->for($business)->create([
                'type' => DocumentType::Invoice,
                'category_id' => $categories->random()->id,
                'uploaded_by' => $uploader->id,
                'original_name' => Str::slug($invoice->supplier_name).'-'.Str::lower($invoice->invoice_number).'.pdf',
            ]);

            $invoice->document()->associate($document)->save();
        }

        Document::factory()->count(2)->for($business)->create([
            'type' => DocumentType::Receipt,
            'category_id' => $categories['Transport']->id,
            'uploaded_by' => $uploader->id,
        ]);
        Document::factory()->reviewRequired()->for($business)->create(['uploaded_by' => $uploader->id]);
        Document::factory()->pending()->for($business)->create(['uploaded_by' => $uploader->id]);

        $uploaderIds = $business->members()->pluck('users.id')->all();

        Document::factory()
            ->count(25)
            ->for($business)
            ->sequence(fn (Sequence $sequence): array => [
                'original_name' => fake()->randomElement(['fuel', 'airtime', 'stationery', 'lunch-meeting', 'parking', 'courier', 'printing'])
                    .'-receipt-'.fake()->numerify('####').'.pdf',
                'type' => DocumentType::Receipt,
                'category_id' => $categories->random()->id,
                'uploaded_by' => fake()->randomElement($uploaderIds),
                'created_at' => now()->subDays($sequence->index * 4)->subHours(fake()->numberBetween(0, 20)),
            ])
            ->create();

        $overdue = $business->invoices()->overdue()->first();

        Task::factory()->for($business)->for($overdue, 'taskable')->create([
            'title' => "Pay overdue invoice {$overdue->invoice_number}",
            'created_by' => $uploader->id,
            'assigned_to' => $assignee->id,
            'due_date' => now()->addDays(2),
        ]);
        Task::factory()->for($business)->create([
            'title' => 'Review documents flagged for review',
            'created_by' => $uploader->id,
            'assigned_to' => $assignee->id,
        ]);
        Task::factory()->done()->for($business)->create(['assigned_to' => $assignee->id]);

        // A year of paid history, so the spending trend and comparisons have something to show.
        foreach (range(1, 11) as $monthsAgo) {
            $month = now()->subMonthsNoOverflow($monthsAgo)->startOfMonth();

            foreach (range(1, fake()->numberBetween(3, 6)) as $ignored) {
                $issued = $month->copy()->addDays(fake()->numberBetween(0, 27));

                $historyDocument = Document::factory()->for($business)->create([
                    'type' => DocumentType::Invoice,
                    'category_id' => $categories->random()->id,
                    'uploaded_by' => $uploader->id,
                    'created_at' => $issued,
                    'processed_at' => $issued,
                ]);

                Invoice::factory()->for($business)->for($historyDocument)->create([
                    'issue_date' => $issued,
                    'due_date' => $issued->copy()->addDays(30),
                    'status' => InvoiceStatus::Paid,
                    'approval_status' => ApprovalStatus::Approved,
                    'approved_at' => $issued->copy()->addDays(2),
                    'paid_at' => $issued->copy()->addDays(20),
                ]);
            }
        }

        // Contracts in every state, so the Contracts page and reminders have something to show.
        $today = now(config('documind.display_timezone'))->startOfDay();

        Contract::factory()->for($business)->renewing(noticeDays: 90, months: 12)->create([
            'title' => 'Shop lease', 'counterparty' => 'Kilimani Properties Ltd', 'owner_id' => $uploader->id,
            'start_date' => $today->copy()->subDays(265), 'end_date' => $today->copy()->addDays(100), // notice due in 10 days
            'value_cents' => 8_500_000, 'billing_period' => ContractBilling::Monthly,
        ]);
        Contract::factory()->for($business)->renewing(noticeDays: 30, months: 12)->create([
            'title' => 'Internet service', 'counterparty' => 'Safiri Fibre Ltd',
            'start_date' => $today->copy()->subDays(200), 'end_date' => $today->copy()->addDays(165),
            'value_cents' => 450_000,
        ]);
        Contract::factory()->for($business)->create([
            'title' => 'Cleaning services', 'counterparty' => 'Usafi Bora Services',
            'start_date' => $today->copy()->subDays(345), 'end_date' => $today->copy()->addDays(20), // ending soon
            'value_cents' => 1_200_000,
        ]);
        Contract::factory()->for($business)->create([
            'title' => 'Delivery van hire', 'counterparty' => 'Rift Valley Motors',
            'start_date' => $today->copy()->subDays(395), 'end_date' => $today->copy()->subDays(30), // expired
        ]);
        Contract::factory()->for($business)->cancelled()->create([
            'title' => 'Security services', 'counterparty' => 'Linda Guards Ltd',
            'start_date' => $today->copy()->subDays(100), 'end_date' => $today->copy()->addDays(265),
        ]);

        // One invoice already sent for approval by a non-approver, so the workflow has something to show.
        $toApprove = $business->invoices()->where('status', InvoiceStatus::Pending->value)->first();
        app(SubmitInvoiceForApproval::class)->handle($toApprove, $assignee, 'Delivery checked against the delivery note.');
        AuditLog::create([
            'business_id' => $business->id,
            'user_id' => $business->owner_id,
            'action' => 'business.created',
            'auditable_type' => $business->getMorphClass(),
            'auditable_id' => $business->id,
        ]);
    }
}
