<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('not_submitted');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();

            $table->index(['business_id', 'approval_status']);
        });

        // One row per request for approval, plus its decision: the full back-and-forth.
        Schema::create('invoice_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->text('note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision', 20)->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'id']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->string('kind', 20)->default('general');
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['business_id', 'status', 'due_date']);
        });

        // Existing data: receipts need no approval; invoices approved in Week 10 are approved.
        DB::table('invoices')->where('kind', 'receipt')->update(['approval_status' => 'not_required']);
        DB::table('invoices')->where('kind', 'invoice')->whereNotNull('approved_at')->update(['approval_status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'status', 'due_date']);
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn('kind');
        });

        Schema::dropIfExists('invoice_approvals');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'approval_status']);
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropColumn(['approval_status', 'submitted_at']);
        });
    }
};
