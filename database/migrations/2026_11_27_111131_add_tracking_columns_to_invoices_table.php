<?php

use App\Invoices\InvoiceKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('kind', 20)->default('invoice');
            $table->string('supplier_key')->default('');
            $table->string('number_key', 100)->default('');
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['business_id', 'number_key']);
            $table->index(['business_id', 'supplier_key', 'total_cents']);
            $table->index(['business_id', 'kind']);
        });

        Schema::table('documents', function (Blueprint $table) {
            // Set when a reviewer says "this document is a copy of an invoice we already have".
            $table->foreignId('duplicate_of_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
        });

        // Fill the new columns for invoices saved in Weeks 3–9.
        DB::table('invoices')->orderBy('id')->chunkById(200, function ($invoices): void {
            foreach ($invoices as $invoice) {
                DB::table('invoices')->where('id', $invoice->id)->update([
                    'supplier_key' => InvoiceKeys::supplier($invoice->supplier_name),
                    'number_key' => InvoiceKeys::number($invoice->invoice_number),
                    // Week 8 saved receipts as paid, with no due date and no approval.
                    'kind' => $invoice->due_date === null && $invoice->approved_at === null && $invoice->paid_at !== null
                        ? 'receipt'
                        : 'invoice',
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_invoice_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'kind']);
            $table->dropIndex(['business_id', 'supplier_key', 'total_cents']);
            $table->dropIndex(['business_id', 'number_key']);
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn(['kind', 'supplier_key', 'number_key', 'payment_method', 'payment_reference']);
        });
    }
};
