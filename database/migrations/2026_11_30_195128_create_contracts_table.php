<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete(); // who's responsible
            $table->string('title', 150);
            $table->string('counterparty', 150);
            $table->string('reference', 100)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();                    // null = open-ended
            $table->boolean('auto_renews')->default(false);
            $table->unsignedSmallInteger('renewal_months')->nullable();
            $table->unsignedSmallInteger('notice_days')->nullable();
            $table->bigInteger('value_cents')->nullable();           // per billing period
            $table->char('currency', 3);
            $table->string('billing_period', 20)->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('reminders_sent')->default('[]');          // e.g. "notice:2026-12-31:30"
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};
